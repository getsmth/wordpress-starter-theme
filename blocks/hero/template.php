<?php
/**
 * Block: Hero
 * Variables: $block, $is_preview (provided by ACF)
 */
defined('ABSPATH') || exit;

$eyebrow     = wps_field('eyebrow');
$title       = wps_field('title');
$subtitle    = wps_field('subtitle');
$cta_label   = wps_field('cta_label');
$cta_url     = wps_field('cta_url');
$cta_modal   = (bool) wps_field('cta_modal', false, false);
$visual_type = wps_field('visual_type', false, 'none');
$image       = wps_field('image');
$video_url   = wps_field('video_url');

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-hero hero hero--visual-' . sanitize_html_class($visual_type);
if (!empty($block['className'])) {
    $class .= ' ' . (string) $block['className'];
}
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="<?php echo esc_attr($class); ?>">
    <div class="container hero__inner">
        <div class="hero__content">
            <?php if ($eyebrow) : ?>
                <p class="hero__eyebrow"><?php echo esc_html($eyebrow); ?></p>
            <?php endif; ?>
            <h1 class="hero__title"><?php echo esc_html($title); ?></h1>
            <?php if ($subtitle) : ?>
                <p class="hero__subtitle"><?php echo esc_html($subtitle); ?></p>
            <?php endif; ?>
            <?php if ($cta_label && $cta_url) : ?>
                <a
                    class="btn btn-primary hero__cta"
                    href="<?php echo esc_url($cta_url); ?>"
                    <?php if ($cta_modal) : ?>data-modal="contact"<?php endif; ?>
                >
                    <?php echo esc_html($cta_label); ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($visual_type === 'image' && $image) : ?>
            <div class="hero__visual">
                <?php echo wps_acf_image($image, 'hero', ['class' => 'hero__image', 'loading' => 'eager', 'fetchpriority' => 'high']); ?>
            </div>
        <?php elseif ($visual_type === 'video' && $video_url) : ?>
            <div class="hero__visual">
                <video class="hero__video" autoplay muted loop playsinline preload="metadata">
                    <source src="<?php echo esc_url($video_url); ?>" type="video/mp4">
                </video>
            </div>
        <?php elseif ($visual_type === 'pattern') : ?>
            <div class="hero__visual hero__visual--pattern" aria-hidden="true"></div>
        <?php endif; ?>
    </div>
</section>
