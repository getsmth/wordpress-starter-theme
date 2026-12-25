<?php
/**
 * Contact Form 7 anti-spam — layered, key-free, server-side defence.
 *
 * Crude bot spam (keyword blasts + keyboard-mash gibberish) tends to reach
 * inboxes when forms ship with no content filtering and (commonly) a honeypot field that
 * was never added to the form markup. Adding Google reCAPTCHA would drag a third-party
 * tracker onto a GDPR site, so this module stays purely server-side — no reCAPTCHA, no
 * Akismet, no external calls:
 *
 *   1. wpcf7_spam content filter (below) — flags submissions whose human-typed fields
 *      contain URLs/BBCode links, known spam keywords, or long keyboard-mash
 *      gibberish tokens. Flagged submissions are NOT emailed; CF7 (and Flamingo, if
 *      installed) still log them under "spam" so nothing is silently lost and tuning
 *      stays visible.
 *   2. Pairs cleanly with the bundled CF7 Honeypot plugin: an already-true verdict
 *      (e.g. a tripped honeypot) is left untouched.
 *
 * GENERIC by design — no site-specific copy or hardcoded form IDs. Everything is
 * tunable via filters (see below).
 *
 * The built-in keyword list is short and neutral on purpose. Add the terms your site
 * needs privately, outside the theme code, in any of these places:
 *   - wp-config.php: define('WPS_ANTISPAM_KEYWORDS', ['first term', 'second term']);
 *     (a comma-separated string works too)
 *   - Settings → Discussion → "Disallowed Comment Keys", one term per line
 *   - the `wps_antispam_keywords` filter, which can also remove built-in terms
 * Matching ignores case and finds a term anywhere in the text, also inside longer words,
 * so avoid very short terms.
 *
 * Field keys default to the CF7 `your-*` convention but are fully filterable, so
 * non-default forms work without editing this file:
 *   - `wps_antispam_scan_fields`     — keys whose values are concatenated and scanned
 *                                       for keywords (default: your-name/company/phone/
 *                                       email/message). Free-text only; never scan a
 *                                       [select] whose option labels may match a keyword.
 *   - `wps_antispam_nolink_fields`   — structural fields where a human never types a URL
 *                                       (default: your-name/company/phone). Any link = spam.
 *   - `wps_antispam_link_fields`     — narrative fields where one plain URL is tolerated
 *                                       but BBCode links or 2+ URLs are spam (default:
 *                                       your-message).
 *   - `wps_antispam_keywords`        — blocklist terms (built-in defaults +
 *                                       WPS_ANTISPAM_KEYWORDS + Disallowed Comment Keys).
 *   - `wps_antispam_gibberish_fields`— fields scanned for keyboard-mash tokens (default:
 *                                       your-name/your-message).
 */

defined('ABSPATH') || exit;

if (!function_exists('wps_antispam_scan_fields')) {
    /**
     * Field keys whose values are concatenated and scanned for blocklist keywords.
     * Free-text fields only — deliberately excludes [select]/[radio] inputs whose
     * option labels could legitimately match a keyword.
     *
     * @return string[]
     */
    function wps_antispam_scan_fields(): array {
        $keys = ['your-name', 'your-company', 'your-phone', 'your-email', 'your-message'];
        return array_values(array_unique(array_filter(array_map('strval', (array) apply_filters('wps_antispam_scan_fields', $keys)))));
    }
}

if (!function_exists('wps_antispam_nolink_fields')) {
    /**
     * Structural fields where a human never types a URL — any link is treated as spam.
     *
     * @return string[]
     */
    function wps_antispam_nolink_fields(): array {
        $keys = ['your-name', 'your-company', 'your-phone'];
        return array_values(array_unique(array_filter(array_map('strval', (array) apply_filters('wps_antispam_nolink_fields', $keys)))));
    }
}

if (!function_exists('wps_antispam_link_fields')) {
    /**
     * Narrative fields where one plain URL is tolerated, but BBCode links or 2+ URLs
     * are treated as spam.
     *
     * @return string[]
     */
    function wps_antispam_link_fields(): array {
        $keys = ['your-message'];
        return array_values(array_unique(array_filter(array_map('strval', (array) apply_filters('wps_antispam_link_fields', $keys)))));
    }
}

if (!function_exists('wps_antispam_gibberish_fields')) {
    /**
     * Fields scanned for long keyboard-mash gibberish tokens.
     *
     * @return string[]
     */
    function wps_antispam_gibberish_fields(): array {
        $keys = ['your-name', 'your-message'];
        return array_values(array_unique(array_filter(array_map('strval', (array) apply_filters('wps_antispam_gibberish_fields', $keys)))));
    }
}

if (!function_exists('wps_antispam_scan')) {
    /**
     * Pure spam scan over already-flattened text fields. Returns a short machine
     * reason string when the content looks like spam, or null when it's clean.
     * Kept WordPress-free so it can be unit-tested in isolation.
     *
     * @param array<string,string> $fields   field-key => single string value
     * @param string[]             $keywords lowercased blocklist terms
     */
    function wps_antispam_scan(array $fields, array $keywords): ?string {
        // 1) Keyword blocklist over the concatenated free-text fields.
        //    strpos on the UTF-8 byte string is a fine substring test for any script.
        $haystack = '';
        foreach (wps_antispam_scan_fields() as $key) {
            if (isset($fields[$key])) {
                $haystack .= ' ' . $fields[$key];
            }
        }
        $hay_lc = function_exists('mb_strtolower') ? mb_strtolower($haystack, 'UTF-8') : strtolower($haystack);
        foreach ($keywords as $kw) {
            if ($kw !== '' && strpos($hay_lc, $kw) !== false) {
                return 'keyword:' . $kw;
            }
        }

        // 2) Links where a human never types them (name / company / phone …).
        $link_re = '~(https?://|www\.|\[url|\[link|</?a[\s>])~i';
        foreach (wps_antispam_nolink_fields() as $key) {
            $val = (string) ($fields[$key] ?? '');
            if ($val !== '' && preg_match($link_re, $val)) {
                return 'link-in-field:' . $key;
            }
        }

        // 3) Narrative fields: BBCode links, or 2+ URLs = spam (one plain URL is tolerated).
        foreach (wps_antispam_link_fields() as $key) {
            $val = (string) ($fields[$key] ?? '');
            if ($val === '') {
                continue;
            }
            if (preg_match('~\[(?:url|link)~i', $val)) {
                return 'bbcode-link';
            }
            if (preg_match_all('~https?://~i', $val) >= 2) {
                return 'multi-url';
            }
        }

        // 4) Keyboard-mash gibberish: a long ASCII-alpha token (>= 20 chars, no spaces)
        //    with almost no vowels. Conservative — non-Latin tokens fail ctype_alpha and
        //    are skipped, so legit multi-byte (e.g. Cyrillic) text never trips this.
        foreach (wps_antispam_gibberish_fields() as $key) {
            $field = (string) ($fields[$key] ?? '');
            if ($field === '') {
                continue;
            }
            foreach ((array) preg_split('~\s+~', $field) as $tok) {
                $core = str_replace(["'", '-'], '', (string) $tok);
                $len  = strlen($core);
                if ($len >= 20 && ctype_alpha($core)) {
                    $vowels = (int) preg_match_all('~[aeiouy]~i', $core);
                    if ($vowels / max(1, $len) < 0.25) {
                        return 'gibberish';
                    }
                }
            }
        }

        return null;
    }
}

if (!function_exists('wps_antispam_keywords')) {
    /**
     * Blocklist = built-in defaults + WPS_ANTISPAM_KEYWORDS + WP "Disallowed Comment
     * Keys", then the `wps_antispam_keywords` filter. Always returned lowercased.
     *
     * @return string[]
     */
    function wps_antispam_keywords(): array {
        $keywords = [
            // finance / gambling spam
            'casino', 'payday loan', 'crypto wallet', 'forex signals',
            // SEO / link-spam pitches
            'buy followers', 'rank your site', 'cheap backlinks', 'mass email', 'bulk email',
        ];

        // Private additions from wp-config.php.
        $custom   = defined('WPS_ANTISPAM_KEYWORDS') ? constant('WPS_ANTISPAM_KEYWORDS') : [];
        $keywords = array_merge($keywords, is_string($custom) ? explode(',', $custom) : (array) $custom);

        // Fold in WP "Disallowed Comment Keys" (Settings → Discussion) so the blocklist
        // can be extended from the admin without touching code.
        $keywords = array_merge($keywords, (array) preg_split('~\R~', (string) get_option('disallowed_keys', '')));

        $list = array_map(static function ($keyword): string {
            $keyword = trim((string) $keyword);
            return function_exists('mb_strtolower') ? mb_strtolower($keyword, 'UTF-8') : strtolower($keyword);
        }, (array) apply_filters('wps_antispam_keywords', $keywords));
        return array_values(array_unique(array_filter($list)));
    }
}

if (!function_exists('wps_antispam_filter_submission')) {
    /**
     * Flag spammy CF7 submissions before they're mailed. Runs alongside any other
     * wpcf7_spam check (e.g. the Honeypot plugin) — an already-true verdict is left
     * untouched.
     *
     * @param mixed        $spam       current spam verdict
     * @param object|null  $submission CF7 submission (newer CF7 passes it)
     * @return mixed
     */
    function wps_antispam_filter_submission($spam, $submission = null) {
        if ($spam) {
            return $spam; // already flagged (e.g. honeypot tripped) — leave it
        }
        if (!class_exists('WPCF7_Submission')) {
            return $spam;
        }
        if (!$submission instanceof WPCF7_Submission) {
            $submission = WPCF7_Submission::get_instance();
        }
        if (!$submission) {
            return $spam;
        }

        $posted = $submission->get_posted_data();
        if (!is_array($posted) || !$posted) {
            return $spam;
        }

        // Flatten multi-value fields; drop CF7 internals (_wpcf7*, etc.).
        $fields = [];
        foreach ($posted as $key => $value) {
            if ($key === '' || $key[0] === '_') {
                continue;
            }
            $fields[$key] = is_array($value) ? implode(' ', array_map('strval', $value)) : (string) $value;
        }

        $reason = wps_antispam_scan($fields, wps_antispam_keywords());
        if ($reason !== null) {
            if (is_object($submission) && method_exists($submission, 'add_spam_log')) {
                $submission->add_spam_log([
                    'agent'  => 'wps_antispam',
                    'reason' => $reason,
                ]);
            }
            return true;
        }

        return $spam;
    }
}

// Stay inert unless Contact Form 7 is present — no CF7, no hook.
if (class_exists('WPCF7_ContactForm') || defined('WPCF7_VERSION')) {
    add_filter('wpcf7_spam', 'wps_antispam_filter_submission', 10, 2);
}
