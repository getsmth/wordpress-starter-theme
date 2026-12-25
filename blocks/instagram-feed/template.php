<?php
/**
 * Block: Instagram Feed
 *
 * Project-agnostic — does NOT call the Instagram Graph API directly. Each
 * project hooks `wps_instagram_feed_items` to provide the data, e.g.:
 *
 *   add_filter('wps_instagram_feed_items', function ($items, $handle, $count) {
 *       // Implementation options per project:
 *       //  - Read a cached JSON file refreshed by a daily cron
 *       //  - Call Instagram Graph API via a server-side access token
 *       //  - Read from Smash Balloon / Spotlight WP plugins (their internal store)
 *       //
 *       // Return shape: array of [
 *       //   'url'      => 'https://instagram.com/p/...',
 *       //   'thumbnail'=> '<image url>',
 *       //   'caption'  => 'Optional alt text',
 *       //   'likes'    => 1234, // optional
 *       // ]
 *       return $items;
 *   }, 10, 3);
 */
defined('ABSPATH') || exit;

$eyebrow = wps_field('eyebrow');
$title   = wps_field('title');
$handle  = trim((string) wps_field('handle', false, ''));
$count   = max(3, min(12, (int) wps_field('count', false, 9)));

$normalised_handle = ltrim($handle, '@');
$profile_url = $normalised_handle !== '' ? 'https://instagram.com/' . rawurlencode($normalised_handle) : '';

/**
 * Filter: wps_instagram_feed_items
 *
 * @param array  $items   array of post arrays — url, thumbnail, caption, likes
 * @param string $handle  raw handle (no @)
 * @param int    $count   max items to return
 */
$items = (array) apply_filters('wps_instagram_feed_items', [], $normalised_handle, $count);

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="block-instagram instagram-feed">
    <div class="container">
        <header class="instagram-feed__header">
            <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
            <?php if ($title) : ?><h2 class="instagram-feed__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            <?php if ($handle && $profile_url) : ?>
                <p class="instagram-feed__handle">
                    <a href="<?php echo esc_url($profile_url); ?>" target="_blank" rel="noopener">
                        @<?php echo esc_html($normalised_handle); ?>
                    </a>
                </p>
            <?php endif; ?>
        </header>

        <?php if (!empty($items)) : ?>
            <ul class="instagram-feed__grid">
                <?php foreach (array_slice($items, 0, $count) as $item) :
                    $url   = $item['url']       ?? $profile_url;
                    $thumb = $item['thumbnail'] ?? '';
                    if (!$thumb) {
                        continue;
                    }
                ?>
                    <li class="instagram-feed__cell">
                        <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">
                            <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($item['caption'] ?? ''); ?>" loading="lazy" decoding="async">
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else : ?>
            <p class="instagram-feed__placeholder">
                <?php
                printf(
                    /* translators: %s is the filter hook name */
                    esc_html__('Instagram feed not wired yet. Hook the %s filter or install a feed plugin to populate.', 'wp-starter'),
                    '<code>wps_instagram_feed_items</code>'
                );
                ?>
            </p>
        <?php endif; ?>
    </div>
</section>
