<?php
/**
 * Outbound mail From: fix — a common deliverability problem on WordPress sites.
 *
 * WordPress defaults outbound mail to `wordpress@<host>`. On staging/local that host
 * is often a non-resolving TLD (e.g. *.test, *.local) which Gmail/MTAs silently drop,
 * so admin invites, password resets and form notifications never arrive. This derives
 * a real, per-environment sender from home_url() instead.
 *
 * This covers all mail sent through wp_mail(), including the theme's own AJAX form in
 * inc/form-handler.php; it does not touch Contact Form 7's per-form mail settings. Both
 * address and name are filterable so a project can point them at an authenticated
 * mailbox without editing this file.
 *
 * ⚠️ This sets WHERE mail comes FROM, not WHETHER it arrives. Real delivery still needs
 * an authenticated SMTP plugin (e.g. FluentSMTP) on the site's domain + SPF/DKIM/DMARC.
 */

defined('ABSPATH') || exit;

if (!function_exists('wps_mail_from_address')) {
    /**
     * Default From address for this environment: no-reply@<bare-host>.
     * Strips a leading www. so SPF/DKIM align with the registrable domain.
     */
    function wps_mail_from_address(): string {
        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        $host = preg_replace('/^www\./i', '', $host) ?: 'localhost';
        /**
         * Filter the outbound From address. Point this at an authenticated mailbox
         * (e.g. 'hello@example.com') to match your SMTP sender.
         */
        return (string) apply_filters('wps_mail_from_address', 'no-reply@' . $host);
    }
}

if (!function_exists('wps_mail_from_name')) {
    /** Default From name: the site title. Filter to override. */
    function wps_mail_from_name(): string {
        return (string) apply_filters('wps_mail_from_name', get_bloginfo('name'));
    }
}

/**
 * Only override WordPress's bad defaults — an empty sender, the `wordpress@…`
 * default, or a non-resolving dev TLD. An intentionally-set From is left alone.
 */
add_filter('wp_mail_from', function ($from) {
    $from = is_string($from) ? $from : '';
    $bad  = $from === ''
         || strpos($from, 'wordpress@') === 0
         || (bool) preg_match('/\.(test|local|localhost|invalid|example)$/i', $from);

    return $bad ? wps_mail_from_address() : $from;
}, 99);

add_filter('wp_mail_from_name', function ($name) {
    $name = is_string($name) ? $name : '';
    return ($name === '' || $name === 'WordPress') ? wps_mail_from_name() : $name;
}, 99);
