<?php
defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', static function (): void {
    if (!is_user_logged_in()) return;
    $url = plugin_dir_url(__FILE__);
    wp_enqueue_style('earnix-notifications', $url . 'header.css', [], (string) filemtime(__DIR__ . '/header.css'));
    wp_enqueue_script('earnix-notifications', $url . 'header.js', [], (string) filemtime(__DIR__ . '/header.js'), [
        'in_footer' => true, 'strategy' => 'defer',
    ]);
    wp_localize_script('earnix-notifications', 'earnixNotifications', [
        'inbox' => rest_url('earnix/v1/notifications'),
        'read' => rest_url('earnix/v1/notifications/read'),
        'nonce' => wp_create_nonce('wp_rest'),
    ]);
});

add_filter('elementor/widget/render_content', static function (string $content, $widget): string {
    if (!is_user_logged_in() || $widget->get_name() !== 'search-form') return $content;
    $classes = preg_split('/\s+/', (string) $widget->get_settings('_css_classes'), -1, PREG_SPLIT_NO_EMPTY);
    if ($widget->get_id() !== '126c2126' && !in_array('ex-header-search', $classes, true)) return $content;

    $panel = wp_unique_id('earnix-inbox-');
    ob_start();
    ?>
    <div class="earnix-header-search-tools">
        <?php echo $content; ?>
        <div class="earnix-notifications" data-earnix-notifications dir="rtl">
            <button class="earnix-notifications-trigger" type="button" aria-label="اعلان‌ها" popovertarget="<?php echo esc_attr($panel); ?>">
                <svg viewBox="0 0 24 24" width="19" height="19" aria-hidden="true" focusable="false">
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/>
                </svg>
                <span class="earnix-notifications-badge" data-inbox-badge hidden aria-hidden="true"></span>
            </button>
            <section class="earnix-notifications-panel" id="<?php echo esc_attr($panel); ?>" popover="auto" aria-label="صندوق اعلان‌ها">
                <header class="earnix-notifications-heading">
                    <h2>اعلان‌ها</h2>
                    <button type="button" class="earnix-notifications-link" data-inbox-mark-all hidden>خواندن همه</button>
                    <button type="button" class="earnix-notifications-close" popovertarget="<?php echo esc_attr($panel); ?>" popovertargetaction="hide" aria-label="بستن اعلان‌ها">×</button>
                </header>
                <div class="earnix-notifications-scroll">
                    <p class="earnix-notifications-status" data-inbox-status role="status" hidden></p>
                    <ul class="earnix-notifications-list" data-inbox-list></ul>
                    <button type="button" class="earnix-notifications-link earnix-notifications-more" data-inbox-more hidden>نمایش اعلان‌های قدیمی‌تر</button>
                </div>
            </section>
        </div>
    </div>
    <?php
    return ob_get_clean();
}, 30, 2);
