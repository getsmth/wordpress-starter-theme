<?php
/**
 * Default archive template — categories, tags, custom post types,
 * date-based archives. Inherits index.php loop style but with a richer
 * header that exposes the archive title and description.
 */
defined('ABSPATH') || exit;

get_header(); ?>

<main id="main" class="archive">
    <div class="container">
        <header class="archive-header">
            <?php the_archive_title('<h1>', '</h1>'); ?>
            <?php the_archive_description('<p class="archive-description">', '</p>'); ?>
        </header>

        <?php if (have_posts()) : ?>
            <div class="grid-auto">
                <?php while (have_posts()) : the_post();
                    get_template_part('tpl-parts/card', 'archive');
                endwhile; ?>
            </div>
            <?php the_posts_pagination(['mid_size' => 2, 'prev_text' => '←', 'next_text' => '→']); ?>
        <?php else : ?>
            <p class="empty"><?php esc_html_e('No posts in this archive.', 'wp-starter'); ?></p>
        <?php endif; ?>
    </div>
</main>

<?php get_footer();
