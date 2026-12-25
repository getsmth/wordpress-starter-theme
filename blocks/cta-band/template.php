<?php
defined('ABSPATH') || exit;

$eyebrow         = wps_field('eyebrow');
$title           = wps_field('title');
$body            = wps_field('body');
$primary_label   = wps_field('primary_label');
$primary_url     = wps_field('primary_url');
$primary_modal   = (bool) wps_field('primary_modal', false, false);
$secondary_label = wps_field('secondary_label');
$secondary_url   = wps_field('secondary_url');
$align           = wps_field('align', false, 'center');

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-cta-band wps-cta-band wps-cta-band--align-' . sanitize_html_class($align);
if (!empty($block['className'])) {
    $class .= ' ' . (string) $block['className'];
}
?>
<div
    <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>"<?php endif; ?>
    class="<?php echo esc_attr($class); ?>"
>
    <?php if ($eyebrow) : ?><p class="wps-cta-band__eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
    <h2 class="wps-cta-band__title"><?php echo esc_html($title); ?></h2>
    <?php if ($body) : ?><p class="wps-cta-band__body"><?php echo esc_html($body); ?></p><?php endif; ?>

    <p class="wps-cta-band__actions">
        <?php if ($primary_label && $primary_url) : ?>
            <a
                class="btn btn-primary wps-cta-band__primary"
                href="<?php echo esc_url($primary_url); ?>"
                <?php if ($primary_modal) : ?>data-modal="contact"<?php endif; ?>
            >
                <?php echo esc_html($primary_label); ?>
            </a>
        <?php endif; ?>
        <?php if ($secondary_label && $secondary_url) : ?>
            <a class="btn btn-ghost wps-cta-band__secondary" href="<?php echo esc_url($secondary_url); ?>">
                <?php echo esc_html($secondary_label); ?>
            </a>
        <?php endif; ?>
    </p>
</div>
