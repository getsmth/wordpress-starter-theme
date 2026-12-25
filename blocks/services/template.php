<?php
/**
 * Block: Services
 */
defined('ABSPATH') || exit;

$eyebrow  = wps_field('eyebrow');
$title    = wps_field('title');
$subtitle = wps_field('subtitle');
$items    = wps_field('items', false, []);

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="block-services services">
    <div class="container">
        <header class="services__header">
            <?php if ($eyebrow) : ?>
                <p class="eyebrow"><?php echo esc_html($eyebrow); ?></p>
            <?php endif; ?>
            <h2 class="services__title"><?php echo esc_html($title); ?></h2>
            <?php if ($subtitle) : ?>
                <p class="services__subtitle"><?php echo esc_html($subtitle); ?></p>
            <?php endif; ?>
        </header>

        <?php if (!empty($items) && is_array($items)) : ?>
            <ul class="services__grid grid-auto">
                <?php foreach ($items as $item) :
                    $url = $item['url'] ?? '';
                    $tag = $url ? 'a' : 'div';
                    $href_attr = $url ? ' href="' . esc_url($url) . '"' : '';
                ?>
                    <li class="services__item">
                        <<?php echo $tag; ?> class="services__card card"<?php echo $href_attr; ?>>
                            <?php if (!empty($item['icon'])) {
                                $icon = wps_icon($item['icon'], ['class' => 'services__icon', 'aria-hidden' => 'true']);
                                if ($icon !== '') {
                                    echo $icon;
                                }
                            } ?>
                            <h3 class="services__item-title"><?php echo esc_html($item['title'] ?? ''); ?></h3>
                            <?php if (!empty($item['description'])) : ?>
                                <p class="services__item-desc"><?php echo esc_html($item['description']); ?></p>
                            <?php endif; ?>
                            <?php if ($url) : ?>
                                <span class="services__arrow" aria-hidden="true">→</span>
                            <?php endif; ?>
                        </<?php echo $tag; ?>>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
