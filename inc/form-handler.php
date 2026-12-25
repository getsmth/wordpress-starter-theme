<?php
/**
 * Generic AJAX contact form handler + reusable form helpers.
 *
 * Security baseline:
 *  - Nonce-per-action (use wps_form_check_nonce in custom handlers)
 *  - Per-IP rate limit via transients, X-Forwarded-For-aware
 *  - CRLF-safe email headers
 *  - Honeypot field check (`hp`)
 *  - Optional reCAPTCHA v3 verification (no-op when keys unset)
 *  - Per-department email routing via ACF Theme Settings → Form Recipients
 *
 * Frontend contract (matches main.js):
 *   - POST to ajaxUrl with action=wps_contact, nonce=wpStarter.nonce
 *   - Fields: name (required), email (required), message (required),
 *             department (optional, must match a configured label),
 *             hp (honeypot, must be empty)
 *   - Optional: recaptcha_token (v3 score >= 0.5 to pass)
 */
defined('ABSPATH') || exit;

const WPS_CONTACT_RATE_LIMIT_MAX    = 3;
const WPS_CONTACT_RATE_LIMIT_WINDOW = 10 * MINUTE_IN_SECONDS;

add_action('wp_ajax_wps_contact',        'wps_handle_contact');
add_action('wp_ajax_nopriv_wps_contact', 'wps_handle_contact');

// ── Shared helpers ────────────────────────────────────────────────────────────

/**
 * Resolve the client IP. Honours X-Forwarded-For (leftmost non-private)
 * for projects behind a proxy / CDN — falls back to REMOTE_ADDR.
 */
function wps_client_ip(): string {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($remote, FILTER_VALIDATE_IP) ?: '0.0.0.0';
}

function wps_safe_email_header(string $email): string {
    return str_replace(["\r", "\n", "%0a", "%0d"], '', sanitize_email($email));
}

/**
 * Per-IP rate limit. Returns false when the bucket is empty.
 */
function wps_form_rate_limit_ok(string $bucket, int $max_attempts, int $window_seconds): bool {
    $key = 'wps_rl_' . md5($bucket . '|' . wps_client_ip());
    $attempts = (int) get_transient($key);
    if ($attempts >= $max_attempts) {
        return false;
    }
    set_transient($key, $attempts + 1, $window_seconds);
    return true;
}

/**
 * Scoped nonce gate. Exits with 403 on failure.
 */
function wps_form_check_nonce(string $action, string $field = 'nonce'): void {
    if (!check_ajax_referer($action, $field, false)) {
        wp_send_json_error(['message' => __('Invalid request. Please refresh and try again.', 'wp-starter')], 403);
    }
}

/**
 * Required-field gate. $required is [field_key => human_label]. Exits on first empty.
 *
 * @param array<string, string> $fields   Submitted [field_key => value].
 * @param array<string, string> $required [field_key => human_label].
 */
function wps_form_require_fields(array $fields, array $required): void {
    foreach ($required as $key => $label) {
        if (empty($fields[$key])) {
            wp_send_json_error([
                /* translators: %s is the field's human-readable label (e.g. "Email"). */
                'message' => sprintf(__('Field "%s" is required.', 'wp-starter'), $label),
            ], 422);
        }
    }
}

function wps_form_require_valid_email(string $email): void {
    if (!is_email($email)) {
        wp_send_json_error(['message' => __('Invalid email format.', 'wp-starter')], 422);
    }
}

/**
 * Optional reCAPTCHA v3 verification. No-op when secret is unset (local dev).
 * Returns true on pass / no-op, false on verified fail.
 */
function wps_verify_recaptcha(string $token, float $min_score = 0.5): bool {
    $secret = function_exists('get_field') ? (string) get_field('recaptcha_secret_key', 'option') : '';
    if ($secret === '') return true;
    if ($token === '')  return false;

    $response = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
        'body'    => ['secret' => $secret, 'response' => $token],
        'timeout' => 5,
    ]);
    if (is_wp_error($response)) return false;

    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    return !empty($data['success']) && (float) ($data['score'] ?? 0) >= $min_score;
}

/**
 * Send an admin notification with CRLF-safe headers and optional Reply-To.
 *
 * @param array<int, string> $attachments List of absolute file paths to attach.
 */
function wps_form_send_admin_mail(string $subject, string $body, array $attachments = [], string $reply_to = '', string $recipient_override = '', string $content_type = 'text/plain'): bool {
    $content_type = in_array($content_type, ['text/plain', 'text/html'], true) ? $content_type : 'text/plain';
    $headers = ['Content-Type: ' . $content_type . '; charset=UTF-8'];
    if ($reply_to !== '') {
        $headers[] = 'Reply-To: ' . wps_safe_email_header($reply_to);
    }
    $admin_email = $recipient_override !== '' ? $recipient_override : (string) get_option('admin_email');
    return wp_mail($admin_email, $subject, $body, $headers, $attachments);
}

/**
 * Resolve department-keyed recipient from Theme Settings → form_departments
 * (ACF repeater of {label, email}). Falls back to admin_email.
 */
function wps_form_route_to_department(string $department): string {
    $to = (string) get_option('admin_email');
    if ($department === '' || !function_exists('get_field')) {
        return $to;
    }
    $departments = (array) get_field('form_departments', 'option');
    foreach ($departments as $row) {
        if (($row['label'] ?? '') === $department && is_email($row['email'] ?? '')) {
            return (string) $row['email'];
        }
    }
    return $to;
}

// ── Generic contact handler ──────────────────────────────────────────────────

function wps_handle_contact(): void {
    wps_form_check_nonce('wp_starter_nonce');

    // Honeypot: soft-pass spam so the bot's metrics show "delivered".
    if (!empty($_POST['hp'])) {
        wp_send_json_success(['message' => __('Thanks!', 'wp-starter')]);
    }

    if (!wps_form_rate_limit_ok('contact', WPS_CONTACT_RATE_LIMIT_MAX, WPS_CONTACT_RATE_LIMIT_WINDOW)) {
        wp_send_json_error(['message' => __('Too many requests. Try again later.', 'wp-starter')], 429);
    }

    // Optional reCAPTCHA — no-op until secret is set.
    $token = sanitize_text_field(wp_unslash($_POST['recaptcha_token'] ?? ''));
    if (!wps_verify_recaptcha($token)) {
        wp_send_json_error(['message' => __('reCAPTCHA verification failed. Refresh and try again.', 'wp-starter')], 422);
    }

    $fields = [
        'name'       => sanitize_text_field(wp_unslash($_POST['name']       ?? '')),
        'email'      => sanitize_email(wp_unslash($_POST['email']           ?? '')),
        'message'    => sanitize_textarea_field(wp_unslash($_POST['message']    ?? '')),
        'department' => sanitize_text_field(wp_unslash($_POST['department'] ?? '')),
    ];

    wps_form_require_fields($fields, [
        'name'    => __('Name', 'wp-starter'),
        'email'   => __('Email', 'wp-starter'),
        'message' => __('Message', 'wp-starter'),
    ]);
    wps_form_require_valid_email($fields['email']);

    // CRLF injection guard on the human name (which we splice into a header).
    if (preg_match('/[\r\n]/', $fields['name'])) {
        wp_send_json_error(['message' => __('Invalid name format.', 'wp-starter')], 400);
    }

    $to        = wps_form_route_to_department($fields['department']);
    $site_name = wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    $subject   = sprintf('[%s] %s', $site_name, $fields['name']);
    $body      = sprintf(
        "Name: %s\nEmail: %s\nDepartment: %s\n\n%s",
        $fields['name'],
        $fields['email'],
        $fields['department'] !== '' ? $fields['department'] : '—',
        $fields['message']
    );

    $reply_to = sprintf('%s <%s>', $fields['name'], $fields['email']);
    $sent = wps_form_send_admin_mail($subject, $body, [], $reply_to, $to);

    if ($sent) {
        wp_send_json_success(['message' => __("Message sent. We'll be in touch.", 'wp-starter')]);
    }
    wp_send_json_error(['message' => __('Could not send right now. Please email us directly.', 'wp-starter')], 500);
}
