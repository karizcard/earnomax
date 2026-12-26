<?php

defined('ABSPATH') || exit;

function earnix_editorial_icon(string $class): void {
    ?><span class="dashicons dashicons-<?php echo esc_attr($class); ?>" aria-hidden="true"></span><?php
}

function earnix_editorial_photo(string $file): string {
    if ($file === 'editorial-cover.webp' && is_file(__DIR__ . '/editorial-cover.webp')) {
        return plugin_dir_url(__FILE__) . $file;
    }
    return plugin_dir_url(dirname(__DIR__) . '/earnix-peak-chart.php') . 'earnix-peak-chart/news/' . ($file === 'editorial-cover.webp' ? 'macro-economy.jpg' : $file);
}

function earnix_editorial_posts(string $category, string $title): void {
    $posts = get_posts(['category_name' => $category, 'post_status' => 'publish', 'numberposts' => 6]);
    if (!$posts) return;
    ?>
    <section class="editorial-posts" aria-label="<?php echo esc_attr($title); ?>">
        <h2><?php echo esc_html($title); ?></h2>
        <ul><?php foreach ($posts as $entry) : ?><li><a href="<?php echo esc_url(get_permalink($entry)); ?>"><?php echo esc_html(get_the_title($entry)); ?></a><time datetime="<?php echo esc_attr(get_the_date('c', $entry)); ?>"><?php echo esc_html(get_the_date('', $entry)); ?></time></li><?php endforeach; ?></ul>
    </section>
    <?php
}

function earnix_editorial_render(array $desk): void {
    $desks = earnix_editorial_pages();
    get_header();
    ?>
    <main id="content" class="earnix-editorial earnix-editorial--<?php echo esc_attr($desk['view']); ?>" dir="rtl">
        <div class="editorial-shell">
            <nav class="editorial-nav" aria-label="صفحه‌های محتوای بازار">
                <?php foreach ($desks as $slug => $section) : ?><a href="<?php echo esc_url(earnix_editorial_url($slug)); ?>"<?php if ($slug === $desk['slug']) : ?> aria-current="page"<?php endif; ?>><?php echo esc_html($section['name']); ?></a><?php endforeach; ?>
            </nav>
            <?php require __DIR__ . '/' . $desk['view'] . '.php'; ?>
        </div>
    </main>
    <?php
    get_footer();
}

earnix_editorial_render(earnix_editorial_current());
