<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
    <noscript><style>.reveal{opacity:1!important;transform:none!important}</style></noscript>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="skip-link screen-reader-text" href="#main"><?php esc_html_e('Skip to content', 'wp-starter'); ?></a>

<header class="nav" id="site-nav">
    <div class="container nav-inner">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="brand">
            <?php bloginfo('name'); ?>
        </a>
        <nav class="nav-links" aria-label="<?php esc_attr_e('Primary', 'wp-starter'); ?>">
            <?php
            // Source-of-truth order: ACF Options nav_links → WP nav_menu (primary).
            $links = function_exists('get_field') ? get_field('nav_links', 'option') : null;
            if ($links) {
                foreach ($links as $link) {
                    printf(
                        '<a href="%s">%s</a>',
                        esc_url($link['url'] ?? '#'),
                        esc_html($link['label'] ?? '')
                    );
                }
            } elseif (has_nav_menu('primary')) {
                wp_nav_menu([
                    'theme_location' => 'primary',
                    'container'      => '',
                    'items_wrap'     => '%3$s',
                    'depth'          => 1,
                ]);
            }
            ?>
        </nav>
        <button class="nav-hamburger" aria-label="Menu" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>
