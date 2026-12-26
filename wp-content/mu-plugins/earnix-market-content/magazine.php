<?php
defined('ABSPATH') || exit;
$guides = earnix_editorial_guides();
$cover_story = $guides['trade-cost'];
?>
<header class="mag-mast"><p class="editorial-kicker">مجلهٔ ارنومکس</p><h1>بازار را آهسته‌تر بخوانید.</h1><p>راهنماهای کوتاه برای پرسش‌هایی که بین دیدن یک قیمت و تصمیم‌گرفتن پیش می‌آیند.</p></header>

<section class="mag-feature" aria-labelledby="mag-feature-title">
    <img src="<?php echo esc_url(earnix_editorial_photo($cover_story[3])); ?>" width="1100" height="700" alt="" fetchpriority="high">
    <div><p class="editorial-kicker"><?php echo esc_html($cover_story[0]); ?></p><h2 id="mag-feature-title"><?php echo esc_html($cover_story[1]); ?></h2><p><?php echo esc_html($cover_story[2]); ?></p><a class="editorial-button" href="#read-trade-cost" data-open-guide>خواندن راهنما</a></div>
</section>

<section class="mag-library" aria-labelledby="mag-library-title"><h2 id="mag-library-title">راهنماهای خواندنی</h2>
    <div class="mag-library__entries">
        <?php foreach ($guides as $key => [$category, $title, $summary, $image, $paragraphs, $route, $action]) : ?>
            <details id="read-<?php echo esc_attr($key); ?>" class="mag-entry">
                <summary><span><?php echo esc_html($category); ?></span><strong><?php echo esc_html($title); ?></strong><p><?php echo esc_html($summary); ?></p></summary>
                <div><?php foreach ($paragraphs as $paragraph) : ?><p><?php echo esc_html($paragraph); ?></p><?php endforeach; ?><a href="<?php echo esc_url(earnix_editorial_url($route)); ?>"><?php echo esc_html($action); ?></a></div>
            </details>
        <?php endforeach; ?>
    </div>
</section>
<?php earnix_editorial_posts('financial-education', 'تازه‌ترین نوشته‌های آموزشی'); ?>
