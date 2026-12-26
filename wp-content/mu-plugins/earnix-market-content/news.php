<?php
defined('ABSPATH') || exit;
$stories = earnix_editorial_news_items();
?>
<header class="editorial-cover" aria-labelledby="news-cover-title">
    <div class="editorial-cover__story">
        <p class="editorial-kicker">اتاق خبر ارنومکس</p>
        <h1 id="news-cover-title">اخبار مالی</h1>
        <p>خلاصهٔ فارسی در کنار سند اصلی، با تاریخ انتشار مشخص.</p>
    </div>
    <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'financial-news-cover.webp'); ?>" width="1200" height="800" alt="" fetchpriority="high">
</header>

<div class="news-layout">
    <section class="news-briefs" aria-labelledby="briefs-title">
        <h2 id="briefs-title">مرور منتخب گزارش‌ها</h2>
        <?php foreach ($stories as [$date, $topic, $source, $title, $summary, $context, $url]) : ?>
            <article><div class="news-briefs__metadata"><span><?php echo esc_html($topic); ?></span><time dir="rtl" datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html(earnix_solar_date($date)); ?></time><span><?php echo esc_html($source); ?></span></div>
                <h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($summary); ?></p><details><summary>جزئیاتی که در خواندن گزارش مهم است</summary><p><?php echo esc_html($context); ?></p></details><a href="<?php echo esc_url($url); ?>">متن رسمی گزارش</a>
            </article>
        <?php endforeach; ?>
    </section>

    <aside class="news-wire" aria-labelledby="wire-title" data-news-feed="<?php echo esc_url(rest_url('earnix/v1/market-bulletins')); ?>">
        <h2 id="wire-title">بیانیه‌ها و اطلاعیه‌های رسمی</h2>
        <p>عنوان‌ها به فارسی نمایش داده می‌شوند و پیوند هر اطلاعیه به متن رسمی آن می‌رسد.</p>
        <div class="news-wire__filters" role="group" aria-label="منبع اطلاعیه" data-wire-filters hidden><button type="button" data-wire-source="all" aria-pressed="true">همه</button><button type="button" data-wire-source="fed" aria-pressed="false">فدرال رزرو</button><button type="button" data-wire-source="ecb" aria-pressed="false">بانک مرکزی اروپا</button></div>
        <p data-wire-status role="status">برای خواندن اطلاعیه‌ها به مراجع رسمی بروید.</p>
        <ol data-wire-items></ol>
        <div class="news-wire__sources"><a href="https://www.federalreserve.gov/feeds/feeds.htm">خوراک‌های فدرال رزرو</a><a href="https://www.ecb.europa.eu/press/html/index.en.html">اتاق مطبوعات بانک مرکزی اروپا</a><a href="https://www.bls.gov/newsroom/home.htm">انتشارهای ادارهٔ آمار کار آمریکا</a></div>
    </aside>
</div>

<?php earnix_editorial_posts('financial-news', 'تازه‌ترین نوشته‌های خبری ارنومکس'); ?>
<aside class="editorial-readline"><div><h2>انتشار بعدی چه زمانی است؟</h2><p>تاریخ رویدادهای برگزیده و ساعت تهران را در تقویم ببینید.</p></div><a href="<?php echo esc_url(earnix_editorial_url('economic-calendar')); ?>">تقویم اقتصادی</a></aside>
