<?php
defined('ABSPATH') || exit;

$prefix   = wps_field('prefix');
$number   = wps_field('number');
$suffix   = wps_field('suffix');
$label    = wps_field('label');
$sublabel = wps_field('sublabel');

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-stat-tile wps-stat-tile';
if (!empty($block['className'])) {
    $class .= ' ' . (string) $block['className'];
}
?>
<div
    <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>"<?php endif; ?>
    class="<?php echo esc_attr($class); ?>"
>
    <p class="wps-stat-tile__value">
        <?php if ($prefix) : ?><span class="wps-stat-tile__prefix"><?php echo esc_html($prefix); ?></span><?php endif; ?>
        <span class="wps-stat-tile__number"><?php echo esc_html($number); ?></span>
        <?php if ($suffix) : ?><span class="wps-stat-tile__suffix"><?php echo esc_html($suffix); ?></span><?php endif; ?>
    </p>
    <p class="wps-stat-tile__label"><?php echo esc_html($label); ?></p>
    <?php if ($sublabel) : ?><p class="wps-stat-tile__sublabel"><?php echo esc_html($sublabel); ?></p><?php endif; ?>
</div>
