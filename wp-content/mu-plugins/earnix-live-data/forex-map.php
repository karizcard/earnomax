<?php

defined('ABSPATH') || exit;

$member = is_user_logged_in();
?>
<header class="live-map-heading forex-map-heading">
    <div class="live-map-heading-copy">
        <h1><?php echo esc_html($desk['name']); ?></h1>
        <p><?php echo esc_html($desk['intro']); ?></p>
        <nav class="live-map-market-nav" aria-label="نقشه‌های بازار">
            <a href="<?php echo esc_url(earnix_live_url(EARNIX_FOREX_PAGE)); ?>" aria-current="page"><?php earnix_live_icon('chart-line'); ?> فارکس</a>
            <a href="<?php echo esc_url(earnix_live_url('iran-stock-market-map')); ?>"><?php earnix_live_icon('chart-bar'); ?> بورس ایران</a>
            <a href="<?php echo esc_url(earnix_live_url('crypto-market-map')); ?>"><?php earnix_live_icon('chart-area'); ?> ارز دیجیتال</a>
        </nav>
    </div>
    <div class="live-map-heading-rail">
        <img class="live-map-heading-art" src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'forex-map-hero-coins.webp'); ?>" alt="" width="720" height="260" decoding="async" fetchpriority="low">
        <?php if ($member) : ?>
            <dl class="live-map-heading-stats" aria-label="آمار جفت‌ارزها">
                <div><dt>جفت‌ارز</dt><dd data-forex-count="total">—</dd></div>
                <div><dt>افزایشی</dt><dd data-forex-count="gain" data-map-hero-count="gain">—</dd></div>
                <div><dt>کاهشی</dt><dd data-forex-count="loss" data-map-hero-count="loss">—</dd></div>
            </dl>
        <?php endif; ?>
    </div>
</header>

<?php if (!$member) : ?>
    <section class="live-map-panel" aria-labelledby="forex-member-title">
        <h2 id="forex-member-title">مشاهدهٔ نقشهٔ تعاملی فارکس</h2>
        <p>برای مشاهدهٔ هیت‌مپ، جدول جفت‌ارزها و نمودار نرخ مرجع وارد حساب ارنومکس شوید.</p>
        <div class="live-map-links">
            <a href="<?php echo esc_url(Earnix_Local_OTP::login_url(EARNIX_FOREX_PAGE)); ?>">ورود به حساب</a>
            <a href="<?php echo esc_url(home_url('/register/')); ?>">عضویت در ارنومکس</a>
        </div>
    </section>
<?php else : ?>
    <div class="forex-map-dashboard" data-forex-map data-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/forex')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
        <section class="live-map-panel" aria-labelledby="forex-heatmap-title">
            <header class="forex-map-bar">
                <div><h2 id="forex-heatmap-title">نقشه حرارتی جفت‌ارزها</h2><p data-forex-status role="status">در انتظار نرخ‌های مرجع…</p></div>
                <button type="button" data-forex-reload>به‌روزرسانی</button>
            </header>
            <noscript><p>برای نمایش نقشهٔ تعاملی، جاوااسکریپت مرورگر را فعال کنید.</p></noscript>
            <div class="forex-map-bar" data-forex-controls hidden>
                <div class="forex-map-legend" aria-label="راهنمای رنگ"><span data-tone="gain">افزایش</span><span data-tone="flat">تغییر ناچیز</span><span data-tone="loss">کاهش</span></div>
                <div class="forex-map-directory-tools">
                    <label>نوع جفت‌ارز<select data-forex-group><option value="all">همهٔ جفت‌ها</option><option value="major">جفت‌های دلاری</option><option value="cross">جفت‌های متقاطع</option></select></label>
                    <label>تعداد نمایش<select data-forex-limit><option value="50">۵۰</option><option value="100">۱۰۰</option><option value="250" selected>۲۵۰</option><option value="all">همهٔ جفت‌ها</option></select></label>
                </div>
            </div>
            <p class="forex-map-note" data-forex-visible role="status" hidden></p>
            <div class="forex-map-tiles" data-forex-tiles role="region" tabindex="0" aria-label="خانه‌های نقشهٔ فارکس" hidden></div>
            <p class="forex-map-note">رنگ هر خانه جهت و شدت تغییر بین دو انتشار مرجع را نشان می‌دهد. همهٔ خانه‌ها هم‌اندازه‌اند.</p>
        </section>

        <div class="forex-map-split" data-forex-detail hidden>
            <section class="live-map-panel" aria-labelledby="forex-pair-title">
                <header class="forex-map-bar"><h2 id="forex-pair-title"><bdi data-forex-symbol></bdi></h2><p data-forex-pair-name></p></header>
                <dl class="forex-map-metrics">
                    <div><dt>آخرین نرخ مرجع</dt><dd><bdi data-forex-price></bdi></dd></div>
                    <div><dt>نرخ انتشار قبلی</dt><dd><bdi data-forex-previous></bdi></dd></div>
                    <div><dt>تغییر</dt><dd><bdi data-forex-change></bdi></dd></div>
                </dl>
                <header class="forex-map-bar"><h3>روند نرخ مرجع</h3><div class="forex-map-periods" role="group" aria-label="تعداد مشاهده‌های نمودار"><button type="button" data-forex-period="7" aria-pressed="false">۷ مشاهده</button><button type="button" data-forex-period="30" aria-pressed="true">۳۰ مشاهده</button></div></header>
                <figure class="forex-map-chart">
                    <div class="forex-map-chart-scale" data-forex-scale aria-hidden="true"></div>
                    <svg viewBox="0 0 640 175" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="forex-chart-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="currentColor" stop-opacity=".28"/><stop offset="1" stop-color="currentColor" stop-opacity=".02"/></linearGradient></defs><path fill="url(#forex-chart-fill)" data-forex-area/><path fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" data-forex-line/><line data-forex-cursor y1="0" y2="175" vector-effect="non-scaling-stroke"/></svg>
                    <div class="forex-map-chart-dates" data-forex-chart-dates aria-hidden="true"></div>
                    <figcaption class="forex-map-bar"><output for="forex-chart-cursor" data-forex-reading></output><input id="forex-chart-cursor" type="range" min="0" max="0" aria-label="مرور نرخ‌های تاریخی" dir="ltr"></figcaption>
                </figure>
                <a data-forex-symbol-link hidden>مشاهدهٔ جزئیات نماد</a>
            </section>
            <section class="live-map-panel" aria-labelledby="forex-strength-title">
                <h2 id="forex-strength-title">قدرت نسبی ارزها</h2>
                <p class="forex-map-note">میانگین هندسی تغییر هر ارز در برابر دیگر ارزهای تحت پوشش، با وزن برابر</p>
                <ul class="forex-map-strength" data-forex-strength></ul>
            </section>
        </div>

        <section class="live-map-panel" aria-labelledby="forex-summary-title" data-forex-summary hidden>
            <h2 id="forex-summary-title">خلاصهٔ داده‌های فارکس</h2>
            <p data-forex-summary-text></p>
            <dl class="forex-map-metrics" data-forex-movers></dl>
        </section>

        <section class="live-map-panel forex-ai-brief" aria-labelledby="forex-ai-title" data-forex-analysis
            data-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/forex/analysis')); ?>">
            <header><h2 id="forex-ai-title"><?php earnix_live_market_analysis_icon(); ?> <span data-forex-analysis-title>تحلیل هوش مصنوعی بازار امروز</span></h2></header>
            <p data-forex-analysis-status role="status">در انتظار نرخ مرجع امروز…</p>
            <small data-forex-analysis-meta hidden></small>
            <ul data-forex-analysis-lines hidden></ul>
            <?php if (function_exists('earnix_smart_market_sources')) earnix_smart_market_sources('forex'); ?>
        </section>

        <section class="live-map-panel" data-forex-directory aria-labelledby="forex-directory-title" hidden>
            <header class="forex-map-bar">
                <h2 id="forex-directory-title">فهرست جفت‌ارزها</h2>
                <div class="forex-map-directory-tools">
                    <label>جست‌وجو<input data-forex-search type="search" placeholder="مثلاً EURUSD یا یورو" maxlength="80"></label>
                    <label>ترتیب<select data-forex-sort><option value="absolute">بیشترین تغییر</option><option value="gain">بیشترین افزایش</option><option value="loss">بیشترین کاهش</option><option value="symbol">نام نماد</option></select></label>
                </div>
            </header>
            <p class="forex-map-note" data-forex-results role="status"></p>
            <div class="live-table-wrap" role="region" tabindex="0" aria-labelledby="forex-directory-title">
                <table><thead><tr><th scope="col">جفت‌ارز</th><th scope="col">ارز پایه و مظنه</th><th scope="col">نرخ مرجع</th><th scope="col">نرخ قبلی</th><th scope="col">تغییر</th></tr></thead><tbody data-forex-rows></tbody></table>
            </div>
            <nav class="forex-map-pages" aria-label="صفحه‌های فهرست جفت‌ارزها" data-forex-pages hidden>
                <button type="button" data-forex-page-prev>قبلی</button><span data-forex-page-number aria-live="polite"></span><button type="button" data-forex-page-next>بعدی</button>
            </nav>
        </section>
    </div>

    <section class="live-map-panel live-map-community ep-card ep-experiences live-map-community--forex" aria-labelledby="forex-community-title">
        <header class="ep-experiences-heading">
            <span class="ep-experiences-icon dashicons dashicons-testimonial" aria-hidden="true"></span>
            <div><h2 id="forex-community-title">دیدگاه کاربران</h2><p>دیدگاه‌ها دربارهٔ نقشه بازار فارکس</p></div>
            <?php if (comments_open()) : ?><a class="ep-experiences-action" href="#respond">دیدگاهتان را بنویسید</a><?php endif; ?>
        </header>
        <?php
        if (class_exists(Earnix_PF_AI_Summary::class)) {
            $format = static fn($value): string => is_int($value) ? number_format_i18n($value) : (string) $value;
            Earnix_PF_AI_Summary::render(Earnix_PF_AI_Summary::for_post(get_queried_object_id()), $format, true);
        }
        $forex_comments = static fn(): string => __DIR__ . '/market-map-comments.php';
        add_filter('comments_template', $forex_comments);
        comments_template();
        remove_filter('comments_template', $forex_comments);
        ?>
    </section>
<?php endif; ?>

<section class="live-map-panel live-map-guide forex-map-guide" aria-labelledby="forex-guide-title">
    <h2 id="forex-guide-title">چطور نقشه بازار فارکس را بخوانیم؟</h2>
    <p>این هیت‌مپ تغییر جفت‌ارزهای قابل محاسبه را میان دو انتشار مرجع مقایسه می‌کند. نمای پیش‌فرض تا ۲۵۰ جفت را نشان می‌دهد و گزینهٔ «همه» فهرست کامل را نمایش می‌دهد. در جفت <bdi>EUR/USD</bdi>، نرخ نشان می‌دهد هر یورو معادل چند دلار آمریکاست. سبز یعنی ارزش ارز پایه در برابر ارز مظنه بیشتر شده و قرمز یعنی کمتر شده است.</p>
    <details><summary>جفت‌های اصلی و متقاطع چه تفاوتی دارند؟</summary><p>جفت‌های دلاری این نقشه یکی از دو سمتشان دلار آمریکاست. جفت‌های متقاطع مثل <bdi>EUR/GBP</bdi> و <bdi>GBP/JPY</bdi> بدون دلار آمریکا نمایش داده می‌شوند. نرخ متقاطع از نسبت دو نرخ هم‌تاریخ بر پایهٔ یورو به دست می‌آید.</p></details>
    <details><summary>نرخ‌ها چه زمانی به‌روز می‌شوند؟</summary><p>نرخ‌های مرجع معمولاً روزهای کاری حدود ساعت ۱۶ به وقت اروپای مرکزی منتشر می‌شوند. نرخ‌ها مرجع روزانه‌اند و قیمت لحظه‌ای معاملات یا اسپرد بروکر را نشان نمی‌دهند.</p></details>
    <details><summary>آیا همهٔ این جفت‌ها در بروکرها قابل معامله‌اند؟</summary><p>هر دو ارزی که در انتشارهای مرجع مشترک باشند یک جفت در نقشه می‌سازند. تعداد جفت‌ها به پوشش منبع بستگی دارد. برای معامله، موجود بودن جفت‌ارز را در بروکر بررسی کنید.</p></details>
    <details><summary>قدرت نسبی ارزها چطور محاسبه می‌شود؟</summary><p>تغییر هر ارز مقابل تمام ارزهای دیگرِ تحت پوشش با وزن برابر میانگین‌گیری هندسی می‌شود. عدد مثبت یا منفی حرکت آن ارز را در همین سبد و همین بازه نشان می‌دهد.</p></details>
    <div class="live-map-links">
        <a href="<?php echo esc_url(earnix_live_url('global-prices')); ?>">قیمت‌های جهانی و نمودار فارکس</a>
        <a href="<?php echo esc_url(earnix_live_url('economic-calendar')); ?>">تقویم اقتصادی</a>
    </div>
</section>
