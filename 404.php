<?php
/**
 * 404 — not found.
 */
defined('ABSPATH') || exit;

get_header(); ?>

<main id="main" class="error-404">
    <div class="container container-narrow">
        <h1>404</h1>
        <p class="lead"><?php esc_html_e('The page you were looking for is not here.', 'wp-starter'); ?></p>
        <?php get_search_form(); ?>
        <p>
            <a class="btn btn-primary" href="<?php echo esc_url(home_url('/')); ?>">
                ← <?php esc_html_e('Back to home', 'wp-starter'); ?>
            </a>
        </p>
    </div>
</main>

<?php get_footer();
