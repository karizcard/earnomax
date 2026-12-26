<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/covers.php';

$guides = earnix_editorial_guides();
$cover = $guides['trade-cost'];
$url = get_permalink(get_queried_object_id());
$root = get_category_by_slug('financial-education');
$topics = arnomax_blog_topics();
$get_text = static function (string $key): string {
    return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
};
$search = $get_text('mag_q');
$topic_id = absint($get_text('mag_topic'));
$topic_ids = array_map(static function ($topic) { return (int) $topic->term_id; }, $topics);
$topic_id = in_array($topic_id, $topic_ids, true) ? $topic_id : 0;
$magazine_page = max(1, absint($get_text('mag_page')));
$args = [
    'post_type' => 'post',
    'post_status' => 'publish',
    'posts_per_page' => 8,
    'category__and' => array_values(array_filter([(int) ($root->term_id ?? 0), $topic_id])),
    'post__in' => $root ? [] : [0],
    'ignore_sticky_posts' => true,
    'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
    'paged' => $magazine_page,
    's' => $search,
];
$filter_args = array_filter(['mag_topic' => $topic_id, 'mag_q' => $search], static function ($value) {
    return $value !== 0 && $value !== '';
});
if (isset($filter_args['mag_q'])) {
    $filter_args['mag_q'] = rawurlencode($filter_args['mag_q']);
}
$page_url = static function (int $number) use ($url, $filter_args): string {
    $params = $filter_args + ($number > 1 ? ['mag_page' => $number] : []);
    return add_query_arg($params, $url) . '#arnomax-blog-posts';
};
$posts = new WP_Query($args);
$is_fragment = $get_text('mag_fragment') === '1';
if ($magazine_page > max(1, $posts->max_num_pages)) {
    $args['paged'] = 1;
    $posts = new WP_Query($args);
    $magazine_page = 1;
}
$number = static function (int $value): string {
    return strtr(number_format_i18n($value), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
};
$last_page = (int) $posts->max_num_pages;
ob_start();
require __DIR__ . '/archive-pagination.php';
$pagination = ob_get_clean();
if ($is_fragment) {
    // Let the browser use the same filtered query and card markup as the full archive.
    nocache_headers();
    ob_start();
    require __DIR__ . '/archive-cards.php';
    wp_send_json([
        'cards' => ob_get_clean(),
        'pagination' => $pagination,
        'count' => $number($posts->found_posts) . ' مقاله',
        'url' => $page_url($magazine_page),
    ]);
}
$cover_url = plugin_dir_url(__FILE__);
get_header();
?>
<main id="content" class="earnix-editorial earnix-editorial--magazine arnomax-blog-archive" dir="rtl">
    <div class="editorial-shell">
        <nav class="editorial-nav" aria-label="صفحه‌های محتوای بازار">
            <?php foreach (earnix_editorial_pages() as $slug => $section) : ?>
                <a href="<?php echo esc_url(earnix_editorial_url($slug)); ?>"<?php if ($slug === 'magazine') : ?> aria-current="page"<?php endif; ?>><?php echo esc_html($section['name']); ?></a>
            <?php endforeach; ?>
        </nav>
        <header class="mag-mast">
            <p class="editorial-kicker">مجلهٔ ارنومکس</p>
            <h1>بازار را آهسته‌تر بخوانید.</h1>
            <p>راهنماهای کوتاه برای پرسش‌هایی که بین دیدن یک قیمت و تصمیم‌گرفتن پیش می‌آیند.</p>
        </header>
        <section class="mag-feature" aria-labelledby="mag-feature-title">
            <img src="<?php echo esc_url($cover_url . 'cover-960.webp'); ?>"
                 srcset="<?php echo esc_url($cover_url . 'cover-480.webp'); ?> 480w, <?php echo esc_url($cover_url . 'cover-960.webp'); ?> 960w"
                 sizes="(max-width: 700px) calc(100vw - 26px), 650px" width="960" height="640" alt="" fetchpriority="high">
            <div>
                <p class="editorial-kicker"><?php echo esc_html($cover[0]); ?></p>
                <h2 id="mag-feature-title"><?php echo esc_html($cover[1]); ?></h2>
                <p><?php echo esc_html($cover[2]); ?></p>
                <a class="editorial-button" href="#read-trade-cost" data-open-guide>خواندن راهنما</a>
            </div>
        </section>
        <section class="mag-library" aria-labelledby="mag-library-title">
            <h2 id="mag-library-title">راهنماهای خواندنی</h2>
            <div class="mag-library__entries">
                <?php foreach ($guides as $key => [$category, $title, $summary, $image, $paragraphs, $route, $action]) : ?>
                    <details id="read-<?php echo esc_attr($key); ?>" class="mag-entry">
                        <summary><span><?php echo esc_html($category); ?></span><strong><?php echo esc_html($title); ?></strong><p><?php echo esc_html($summary); ?></p></summary>
                        <div>
                            <?php foreach ($paragraphs as $paragraph) : ?><p><?php echo esc_html($paragraph); ?></p><?php endforeach; ?>
                            <a href="<?php echo esc_url(earnix_editorial_url($route)); ?>"><?php echo esc_html($action); ?></a>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>
        <section id="arnomax-blog-posts" class="arnomax-blog-library" aria-labelledby="arnomax-blog-library-title">
            <h2 id="arnomax-blog-library-title">مقاله‌های مجله</h2>
            <form class="arnomax-blog-filters" role="search" aria-label="جستجو در مجله" method="get" action="<?php echo esc_url($url . '#arnomax-blog-posts'); ?>">
                <?php if (!get_option('permalink_structure')) : ?>
                    <input type="hidden" name="page_id" value="<?php echo esc_attr(get_queried_object_id()); ?>">
                <?php endif; ?>
                <label>جستجو در مجله<input name="mag_q" type="search" value="<?php echo esc_attr($search); ?>"></label>
                <label>دسته‌بندی
                    <select name="mag_topic">
                        <option value="0">همهٔ مقاله‌ها</option>
                        <?php foreach ($topics as $topic) : ?>
                            <option value="<?php echo esc_attr($topic->term_id); ?>" <?php selected($topic_id, $topic->term_id); ?>><?php echo esc_html($topic->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="arnomax-blog-button" type="submit">نمایش مقاله‌ها</button>
                <?php if ($topic_id || $search !== '') : ?><a href="<?php echo esc_url($url . '#arnomax-blog-posts'); ?>">پاک کردن فیلترها</a><?php endif; ?>
            </form>
            <?php if ($posts->have_posts()) : ?>
                <div class="arnomax-blog-shelf">
                    <div class="arnomax-blog-shelf-bar">
                        <span data-arnomax-blog-count><?php echo esc_html($number($posts->found_posts) . ' مقاله'); ?></span>
                    </div>
                    <div class="arnomax-blog-viewport" role="region" aria-label="فهرست اسکرول‌دار مقاله‌ها" tabindex="0">
                        <div class="arnomax-blog-grid" id="arnomax-blog-grid">
                            <?php require __DIR__ . '/archive-cards.php'; ?>
                        </div>
                    </div>
                    <nav class="arnomax-blog-pagination" aria-label="صفحه‌بندی مقاله‌ها"<?php if ($pagination === '') : ?> hidden<?php endif; ?>>
                        <?php echo $pagination; // Escaped in archive-pagination.php. ?>
                    </nav>
                    <p class="screen-reader-text" data-arnomax-blog-status role="status"></p>
                </div>
            <?php else : ?>
                <p class="arnomax-blog-empty"><?php echo $search !== '' || $topic_id ? 'مقاله‌ای با این فیلترها پیدا نشد.' : 'هنوز مقاله‌ای منتشر نشده است.'; ?></p>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php get_footer(); ?>
