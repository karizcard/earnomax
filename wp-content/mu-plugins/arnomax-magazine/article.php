<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/covers.php';

the_post();
$post_id = get_the_ID();
$permalink = get_permalink($post_id);
$magazine_url = home_url('/magazine/');
$title = get_the_title($post_id);
$author_id = (int) get_the_author_meta('ID');
$author = get_the_author_meta('display_name', $author_id);
$bio = get_the_author_meta('description', $author_id);
$published = get_the_date(DATE_W3C);
$modified = get_the_modified_date(DATE_W3C);
$content = apply_filters('the_content', get_the_content());
if (get_post_meta($post_id, '_arnomax_blog_api_run', true)) {
    $content = str_replace('href="../', 'href="' . esc_url(trailingslashit(home_url('/'))), $content);
}
[$body, $toc] = arnomax_blog_heading_links($content);
$faq = arnomax_blog_faq($post_id);
$share = add_query_arg(['url' => $permalink, 'text' => $title], 'https://t.me/share/url');
$root = get_category_by_slug('financial-education');
$topics = array_filter(get_the_category($post_id), static function ($category) use ($root) {
    return $root && cat_is_ancestor_of($root->term_id, $category->term_id);
});
$related_args = [
    'post_status' => 'publish', 'numberposts' => 3, 'post__not_in' => [$post_id],
    'category__in' => [(int) ($root->term_id ?? 0)],
];
$related = [];
if ($root && $topics) {
    $related = get_posts([
        'tax_query' => [
            'relation' => 'AND',
            ['taxonomy' => 'category', 'terms' => [(int) $root->term_id], 'include_children' => false],
            ['taxonomy' => 'category', 'terms' => array_column($topics, 'term_id'), 'include_children' => false],
        ],
    ] + array_diff_key($related_args, ['category__in' => true]));
}
if ($root && count($related) < 3) {
    $related_args['numberposts'] = 3 - count($related);
    $related_args['post__not_in'] = array_merge([$post_id], array_column($related, 'ID'));
    $related = array_merge($related, get_posts($related_args));
}
$topic_slugs = implode(' ', array_column($topics, 'slug'));
$broker_topic = preg_match('/forex|broker|prop/i', $topic_slugs);
$planning = !$broker_topic && class_exists('Earnix_Account');
$cta_url = $planning ? Earnix_Account::url(Earnix_Account::FINANCIAL_PLANNING)
    : home_url($broker_topic ? '/brokers/' : '/financial-tools/');
$cta_label = $planning ? 'برنامه‌ریزی مالی من'
    : ($broker_topic ? 'دیدن فهرست بروکرها' : 'ابزارهای مالی ارنومکس');

get_header();
?>
<main id="content" class="arnomax-blog-single" dir="rtl">
    <div class="arnomax-blog-progress" aria-hidden="true"><span></span></div>
    <article class="arnomax-blog-article">
        <?php if (!function_exists('rank_math_get_breadcrumbs')) : ?><nav class="arnomax-blog-breadcrumbs" aria-label="مسیر صفحه">
            <a href="<?php echo esc_url(home_url('/')); ?>">خانه</a>
            <a href="<?php echo esc_url($magazine_url); ?>">مجلهٔ ارنومکس</a>
            <span aria-current="page"><?php echo esc_html($title); ?></span>
        </nav><?php endif; ?>
        <header class="arnomax-blog-article-header">
            <h1><?php echo esc_html($title); ?></h1>
            <?php if (has_excerpt()) : ?><p><?php echo esc_html(get_the_excerpt()); ?></p><?php endif; ?>
            <div class="arnomax-blog-meta">
                <?php if ($author !== '') : ?><a href="#arnomax-blog-author"><?php echo esc_html($author); ?></a><?php endif; ?>
                <span>انتشار <time datetime="<?php echo esc_attr($published); ?>"><?php echo esc_html(arnomax_blog_shamsi_date()); ?></time></span>
                <span>آخرین به‌روزرسانی <time datetime="<?php echo esc_attr($modified); ?>"><?php echo esc_html(arnomax_blog_shamsi_date('modified')); ?></time></span>
                <span><?php echo esc_html(arnomax_blog_reading_time(get_the_content())); ?></span>
            </div>
        </header>
        <?php arnomax_blog_render_cover(true); ?>
        <?php if ($toc) : ?>
            <nav class="arnomax-blog-toc" aria-labelledby="arnomax-blog-toc-title">
                <p id="arnomax-blog-toc-title"><strong>فهرست مطالب</strong></p>
                <ul>
                    <?php foreach ($toc as $item) : ?>
                        <li class="arnomax-blog-toc-level-<?php echo esc_attr($item['level']); ?>"><a href="#<?php echo esc_attr(rawurlencode($item['id'])); ?>"><?php echo esc_html($item['text']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>
        <div class="arnomax-blog-content"><?php echo $body; // WordPress filters the stored post content. ?></div>
        <?php if ($faq) : ?>
            <section class="arnomax-blog-faq" aria-labelledby="arnomax-blog-faq-title">
                <h2 id="arnomax-blog-faq-title">سؤال‌های متداول</h2>
                <?php foreach ($faq as $row) : ?>
                    <details><summary><?php echo esc_html($row['question']); ?></summary><p><?php echo esc_html($row['answer']); ?></p></details>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php if ($author !== '') : ?>
            <aside id="arnomax-blog-author" class="arnomax-blog-author" aria-labelledby="arnomax-blog-author-title">
                <h2 id="arnomax-blog-author-title">دربارهٔ نویسنده</h2>
                <p><strong><?php echo esc_html($author); ?></strong></p>
                <?php if ($bio !== '') : ?><p><?php echo esc_html($bio); ?></p><?php endif; ?>
            </aside>
        <?php endif; ?>
        <div class="arnomax-blog-actions">
            <?php if (!is_preview()) : ?><a class="arnomax-blog-button" href="<?php echo esc_url($share); ?>">اشتراک‌گذاری در تلگرام</a><?php endif; ?>
            <a href="<?php echo esc_url($cta_url); ?>"><?php echo esc_html($cta_label); ?></a>
        </div>
        <?php if ($related) : ?>
            <section class="arnomax-blog-related" aria-labelledby="arnomax-blog-related-title">
                <h2 id="arnomax-blog-related-title">مقاله‌های مرتبط</h2>
                <ul><?php foreach ($related as $entry) : ?><li><a href="<?php echo esc_url(get_permalink($entry)); ?>"><?php echo esc_html(get_the_title($entry)); ?></a></li><?php endforeach; ?></ul>
            </section>
        <?php endif; ?>
        <?php if (comments_open() || get_comments_number()) { comments_template(); } ?>
    </article>
</main>
<?php get_footer(); ?>
