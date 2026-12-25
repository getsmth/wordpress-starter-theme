<?php
/**
 * Block: Section (generic container with InnerBlocks).
 *
 * Vars provided by ACF: $block, $is_preview, $content (InnerBlocks output).
 *
 * Layout flags become CSS classes — style in blocks/section/style.scss or rely on
 * blocks-base.css defaults. Filter `wps_section_allowed_blocks` restricts the
 * InnerBlocks slot (default: any block).
 */
defined('ABSPATH') || exit;

$eyebrow         = wps_field('eyebrow');
$title           = wps_field('title');
$intro           = wps_field('intro');
$layout          = wps_field('layout', false, 'stack');
$max_width       = wps_field('max_width', false, 'default');
$padding         = wps_field('padding', false, 'normal');
$bg_type         = wps_field('bg_type', false, 'none');
$bg_image_arr    = wps_field('bg_image');
$bg_image_mobile = wps_field('bg_image_mobile');
$bg_video        = wps_field('bg_video');
$bg_video_webm   = wps_field('bg_video_webm');
$overlay         = wps_field('overlay', false, 'medium');
$bg_position     = wps_field('bg_position', false, 'center');

$anchor  = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$classes = [
    'block-section',
    'wps-section',
    'wps-section--layout-' . sanitize_html_class($layout),
    'wps-section--max-' . sanitize_html_class($max_width),
    'wps-section--pad-' . sanitize_html_class($padding),
    'wps-section--bg-' . sanitize_html_class($bg_type),
];
if ($bg_type === 'image' || $bg_type === 'video') {
    $classes[] = 'has-wps-section-bg';
}
if (!empty($block['className'])) {
    $classes[] = (string) $block['className'];
}
if (!empty($block['align'])) {
    $classes[] = 'align' . sanitize_html_class($block['align']);
}

$bg_args = [];
if ($bg_type === 'image' && is_array($bg_image_arr) && !empty($bg_image_arr['url'])) {
    $bg_args = [
        'image'        => wps_webp_companion_url($bg_image_arr['url']) ?: $bg_image_arr['url'],
        'image_mobile' => is_array($bg_image_mobile) ? (wps_webp_companion_url($bg_image_mobile['url']) ?: $bg_image_mobile['url']) : '',
        'overlay'      => $overlay,
        'position'     => $bg_position,
        'alt'          => $bg_image_arr['alt'] ?? '',
    ];
} elseif ($bg_type === 'video' && $bg_video) {
    $bg_args = [
        'video'      => $bg_video,
        'video_webm' => $bg_video_webm,
        'poster'     => is_array($bg_image_arr) ? $bg_image_arr['url'] : '',
        'overlay'    => $overlay,
        'position'   => $bg_position,
    ];
}

$allowed_blocks = apply_filters('wps_section_allowed_blocks', null, $block);
$template       = apply_filters('wps_section_inner_template', [], $block);

$inner_attrs = [
    'class'           => 'wps-section__inner wps-section__inner--' . sanitize_html_class($layout),
];
if (is_array($allowed_blocks)) {
    $inner_attrs['allowedBlocks'] = wp_json_encode($allowed_blocks);
}
if (!empty($template)) {
    $inner_attrs['template'] = wp_json_encode($template);
}
$inner_attr_str = '';
foreach ($inner_attrs as $k => $v) {
    $inner_attr_str .= ' ' . $k . '="' . esc_attr((string) $v) . '"';
}
?>
<section
    <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>"<?php endif; ?>
    class="<?php echo esc_attr(implode(' ', $classes)); ?>"
>
    <?php if ($bg_args) {
        echo function_exists('wps_section_bg') ? wps_section_bg($bg_args) : '';
    } ?>

    <div class="container wps-section__container wps-section__container--<?php echo esc_attr($max_width); ?>">
        <?php if ($eyebrow || $title || $intro) : ?>
            <header class="wps-section__header">
                <?php if ($eyebrow) : ?><p class="wps-section__eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title)   : ?><h2 class="wps-section__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
                <?php if ($intro)   : ?><p class="wps-section__intro"><?php echo esc_html($intro); ?></p><?php endif; ?>
            </header>
        <?php endif; ?>

        <InnerBlocks<?php echo $inner_attr_str; ?> />
    </div>
</section>
