<?php
/**
 * Block: Testimonials
 */
defined('ABSPATH') || exit;

$eyebrow  = wps_field('eyebrow');
$title    = wps_field('title');
$score    = wps_field('aggregate_score');
$source   = wps_field('aggregate_source');
$layout   = wps_field('layout', false, 'grid');
$items    = wps_field('items',  false, []);

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-testimonials testimonials testimonials--' . sanitize_html_class($layout);
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="<?php echo esc_attr($class); ?>">
    <div class="container">
        <header class="testimonials__header">
            <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
            <?php if ($title) : ?><h2 class="testimonials__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            <?php if ($score || $source) : ?>
                <p class="testimonials__aggregate">
                    <?php if ($score) : ?>
                        <span class="testimonials__score"><?php echo esc_html($score); ?></span>
                        <span class="testimonials__stars" aria-hidden="true">★★★★★</span>
                    <?php endif; ?>
                    <?php if ($source) : ?><span class="testimonials__source"><?php echo esc_html($source); ?></span><?php endif; ?>
                </p>
            <?php endif; ?>
        </header>

        <?php if (!empty($items) && is_array($items)) : ?>
            <ul class="testimonials__list"<?php echo $layout === 'carousel' ? ' data-carousel="testimonials"' : ''; ?>>
                <?php foreach ($items as $item) :
                    $rating = max(1, min(5, (int) ($item['rating'] ?? 5)));
                ?>
                    <li class="testimonials__item">
                        <figure class="testimonials__card">
                            <div class="testimonials__rating" aria-label="<?php echo esc_attr(sprintf(/* translators: %d is the number of stars in the rating (1-5). */ _n('%d out of 5 stars', '%d out of 5 stars', $rating, 'wp-starter'), $rating)); ?>">
                                <?php echo str_repeat('★', $rating) . str_repeat('☆', 5 - $rating); ?>
                            </div>
                            <blockquote class="testimonials__quote">
                                <?php echo esc_html($item['quote'] ?? ''); ?>
                            </blockquote>
                            <figcaption class="testimonials__attrib">
                                <?php if (!empty($item['avatar']) && is_array($item['avatar'])) : ?>
                                    <img class="testimonials__avatar" src="<?php echo esc_url($item['avatar']['url'] ?? ''); ?>" alt="<?php echo esc_attr($item['avatar']['alt'] ?? ''); ?>" loading="lazy">
                                <?php endif; ?>
                                <span class="testimonials__author">
                                    <strong><?php echo esc_html($item['author'] ?? ''); ?></strong>
                                    <?php if (!empty($item['role'])) : ?>
                                        <span class="testimonials__role"><?php echo esc_html($item['role']); ?></span>
                                    <?php endif; ?>
                                </span>
                            </figcaption>
                        </figure>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
