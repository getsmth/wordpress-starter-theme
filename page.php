<?php
/**
 * Default page template.
 *
 * For a homepage hero-driven layout, set the page as "Front Page" and edit
 * via Gutenberg blocks — front-page.php will pick it up and render
 * the_content() with the theme's ACF blocks.
 */
defined('ABSPATH') || exit;

get_header(); ?>

<main id="main" class="page">
    <?php while (have_posts()) : the_post(); ?>
        <article <?php post_class('page-article'); ?>>
            <?php if (!is_front_page()) : ?>
                <header class="page-header">
                    <div class="container">
                        <h1><?php echo esc_html(get_the_title()); ?></h1>
                    </div>
                </header>
            <?php endif; ?>
            <div class="page-content">
                <?php the_content(); ?>
            </div>
        </article>
    <?php endwhile; ?>
</main>

<?php get_footer();
