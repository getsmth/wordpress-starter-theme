<?php
/**
 * Generic shortcodes useful across most freelance projects.
 *
 *   [year]                              — current year
 *   [site-name]                         — site title from WP Settings
 *   [contact-email label="Write us"]    — encoded mailto link from Theme Settings
 *   [contact-phone label="Call"]        — tel: link from Theme Settings
 *   [social network="linkedin"]         — single social link
 */
defined('ABSPATH') || exit;

add_shortcode('year', function (): string {
    return esc_html(gmdate('Y'));
});

add_shortcode('site-name', function (): string {
    return esc_html(get_bloginfo('name'));
});

add_shortcode('contact-email', function ($atts): string {
    $a = shortcode_atts(['label' => '', 'field' => 'contact_email'], $atts);
    $email = function_exists('get_field') ? (string) get_field($a['field'], 'option') : '';
    if (!is_email($email)) {
        return '';
    }
    return function_exists('wps_email') ? wps_email($email, $a['label']) : esc_html($email);
});

add_shortcode('contact-phone', function ($atts): string {
    $a = shortcode_atts(['label' => '', 'field' => 'contact_phone'], $atts);
    $phone = function_exists('get_field') ? (string) get_field($a['field'], 'option') : '';
    if ($phone === '') {
        return '';
    }
    return function_exists('wps_phone') ? wps_phone($phone, $a['label']) : esc_html($phone);
});

add_shortcode('social', function ($atts): string {
    $a = shortcode_atts(['network' => '', 'label' => ''], $atts);
    $network = sanitize_key($a['network']);
    if (!$network || !function_exists('get_field')) {
        return '';
    }
    $url = (string) get_field('social_' . $network, 'option');
    if ($url === '') {
        return '';
    }
    $label = $a['label'] !== '' ? $a['label'] : ucfirst($network);
    return sprintf(
        '<a class="social social--%s" href="%s" rel="noopener" target="_blank">%s</a>',
        esc_attr($network),
        esc_url($url),
        esc_html($label)
    );
});
