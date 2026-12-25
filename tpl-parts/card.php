<?php
/**
 * Generic post card — used by archive.php, search.php, and any block that
 * lists posts in a grid. Override per CPT by adding `tpl-parts/card-<cpt>.php`.
 */
defined('ABSPATH') || exit;
?>
<article <?php post_class('card'); ?>>
    <?php if (has_post_thumbnail()) : ?>
        <a class="card-thumb" href="<?php the_permalink(); ?>">
            <?php the_post_thumbnail('card', ['loading' => 'lazy', 'decoding' => 'async']); ?>
        </a>
    <?php endif; ?>
    <h2 class="card-title">
        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
    </h2>
    <p class="card-meta">
        <time datetime="<?php echo esc_attr((string) get_the_date('c')); ?>">
            <?php echo esc_html((string) get_the_date()); ?>
        </time>
    </p>
    <p class="card-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 24)); ?></p>
</article>
