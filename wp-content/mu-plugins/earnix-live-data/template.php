<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/components.php';

function earnix_live_render(array $desk): void {
    $pages = earnix_live_pages();
    $catalog = earnix_live_catalog();
    get_header();
    ?>
    <main id="content" class="earnix-live earnix-live--<?php echo esc_attr($desk['view']); ?>" dir="rtl"
        data-local="<?php echo esc_url(rest_url('earnix/v1/live-local')); ?>" data-kraken="<?php echo esc_url(rest_url('earnix/v1/live-orderbook')); ?>"
        data-reference="<?php echo esc_url(rest_url('earnix/v1/currency-rates')); ?>" data-history="<?php echo esc_url(rest_url('earnix/v1/market-history')); ?>">
        <div class="live-shell">
            <?php if ($desk['view'] !== 'hub') : ?>
                <div class="live-section-nav">
                    <a href="<?php echo esc_url(earnix_live_url('live-data')); ?>"><?php earnix_live_icon('dashboard'); ?> میز داده‌های زنده</a>
                    <details>
                        <summary>مرور صفحه‌های بازار</summary>
                        <nav aria-label="صفحه‌های داده‌های زنده">
                            <?php foreach ($pages as $slug => $page) : if ($slug === 'live-data') continue; ?>
                                <a href="<?php echo esc_url(earnix_live_url($slug)); ?>"<?php if ($slug === $desk['slug']) : ?> aria-current="page"<?php endif; ?>><?php echo esc_html($page['name']); ?></a>
                            <?php endforeach; ?>
                        </nav>
                    </details>
                </div>
            <?php endif; ?>
            <?php require __DIR__ . '/' . $desk['view'] . '.php'; ?>
        </div>
    </main>
    <?php get_footer();
}

earnix_live_render(earnix_live_current());
