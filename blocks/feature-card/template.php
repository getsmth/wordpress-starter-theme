<?php
/**
 * Block: Feature card. Designed to live inside acf/section.
 */
defined('ABSPATH') || exit;

$visual_type = wps_field('visual_type', false, 'none');
$icon        = wps_field('icon');
$image       = wps_field('image');
$eyebrow     = wps_field('eyebrow');
$title       = wps_field('title');
$body        = wps_field('body');
$cta_label   = wps_field('cta_label');
$cta_url     = wps_field('cta_url');

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-feature-card wps-feature-card wps-feature-card--visual-' . sanitize_html_class($visual_type);
if (!empty($block['className'])) {
    $class .= ' ' . (string) $block['className'];
}
?>
<article
    <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>"<?php endif; ?>
    class="<?php echo esc_attr($class); ?>"
>
    <?php if ($visual_type === 'icon' && $icon) : ?>
        <span class="wps-feature-card__icon" aria-hidden="true"><i class="<?php echo esc_attr($icon); ?>"></i></span>
    <?php elseif ($visual_type === 'image' && $image) : ?>
        <div class="wps-feature-card__image">
            <?php echo function_exists('wps_acf_image') ? wps_acf_image($image, 'medium', ['class' => 'wps-feature-card__img', 'loading' => 'lazy']) : ''; ?>
        </div>
    <?php endif; ?>

    <?php if ($eyebrow) : ?><p class="wps-feature-card__eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
    <h3 class="wps-feature-card__title"><?php echo esc_html($title); ?></h3>
    <?php if ($body) : ?><p class="wps-feature-card__body"><?php echo esc_html($body); ?></p><?php endif; ?>

    <?php if ($cta_label && $cta_url) : ?>
        <a class="wps-feature-card__cta btn btn-link" href="<?php echo esc_url($cta_url); ?>">
            <?php echo esc_html($cta_label); ?>
        </a>
    <?php endif; ?>
</article>
