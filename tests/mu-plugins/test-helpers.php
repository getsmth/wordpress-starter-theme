<?php
/**
 * Test helpers for wp-env, mounted by .wp-env.json. Never install this on a real site.
 *
 *  - Catches outgoing email, because wp-env can't send any, and returns the last one at
 *    /?test-mail. A request with the header `X-Test-Mail: fail` gets a sending failure.
 *  - `X-Test-Login: 1` returns the error code plugins receive for a failed login.
 *  - `X-Test-Early-User: 1` acts like a plugin that looks up the user early in a REST
 *    request, which makes WordPress report why an application password failed.
 */
if (!defined('ABSPATH') || wp_get_environment_type() !== 'local') {
    return;
}

add_filter('pre_wp_mail', function ($sent, array $mail): bool {
    if (($_SERVER['HTTP_X_TEST_MAIL'] ?? '') === 'fail') {
        return false;
    }
    return set_transient('test_mail', ['to' => $mail['to'], 'message' => $mail['message']], 5 * MINUTE_IN_SECONDS);
}, 10, 2);

add_action('init', function (): void {
    if (isset($_GET['test-mail'])) {
        $mail = get_transient('test_mail');
        delete_transient('test_mail');
        wp_send_json($mail);
    }
});

add_filter('rest_authentication_errors', function ($result) {
    if (isset($_SERVER['HTTP_X_TEST_EARLY_USER'])) {
        wp_get_current_user();
    }
    return $result;
});

add_action('wp_login_failed', function (string $username, WP_Error $error): void {
    if (isset($_SERVER['HTTP_X_TEST_LOGIN'])) {
        header('X-Test-Login-Code: ' . $error->get_error_code());
    }
}, 10, 2);
