<?php
defined('ABSPATH') || exit;

$image = wps_field('image');
$name  = wps_field('name');
$url   = wps_field('url');
$style = wps_field('style', false, 'natural');

if (!$image) return;

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-logo-tile wps-logo-tile wps-logo-tile--' . sanitize_html_class($style);
if (!empty($block['className'])) {
    $class .= ' ' . (string) $block['className'];
}
$alt = $name ?: (is_array($image) ? ($image['alt'] ?? '') : '');

$img_attrs = ['class' => 'wps-logo-tile__img', 'loading' => 'lazy', 'alt' => $alt];
$img_html  = function_exists('wps_acf_image') ? wps_acf_image($image, 'medium', $img_attrs) : '';
?>
<<?php echo $url ? 'a href="' . esc_url($url) . '" rel="noopener noreferrer" target="_blank"' : 'div'; ?>
    <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>"<?php endif; ?>
    class="<?php echo esc_attr($class); ?>"
    <?php if ($name) : ?>title="<?php echo esc_attr($name); ?>"<?php endif; ?>
>
    <?php echo $img_html; ?>
</<?php echo $url ? 'a' : 'div'; ?>>
