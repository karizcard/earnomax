<?php defined('ABSPATH') || exit; ?>

<header class="crypto-header">
    <div><p>بازار نقدی</p><h1>قیمت ارز دیجیتال</h1></div>
    <p>قیمت معامله در جفت‌های دلاری، همراه با بهترین سفارش خرید و فروش. بازار محلی تتر در صفحهٔ نماد آن جداگانه گزارش می‌شود.</p>
</header>

<section class="crypto-desk" aria-labelledby="crypto-table-title">
    <div class="live-data-head"><div><h2 id="crypto-table-title">دیده‌بان رمزارزها</h2><p data-live-status role="status">زمان نمایش، زمان دریافت داده است.</p></div><button data-live-refresh hidden type="button">دریافت دوباره</button></div>
    <label class="live-search" data-live-search hidden>جست‌وجوی نماد<input type="search" placeholder="مثلاً بیت‌کوین یا BTC"></label>
    <div class="live-table-wrap" tabindex="0" role="region" aria-label="جدول قیمت ارزهای دیجیتال">
        <table class="crypto-table">
            <thead><tr><th scope="col">رمزارز</th><th scope="col">آخرین معامله</th><th scope="col">بهترین Bid</th><th scope="col">بهترین Ask</th><th scope="col">زمان دریافت</th></tr></thead>
            <tbody>
                <?php foreach (earnix_live_kraken_pairs() as $key => [, , $symbol, $label]) : ?>
                    <tr data-search-row data-live-row="<?php echo esc_attr($key); ?>" data-feed="kraken">
                        <th scope="row"><a href="<?php echo esc_url(earnix_live_symbol_url($key)); ?>"><strong><?php echo esc_html($label); ?></strong><bdi><?php echo esc_html($symbol); ?></bdi></a></th>
                        <td><bdi data-live-price>—</bdi> <small>دلار</small></td><td><bdi data-live-bid>—</bdi></td><td><bdi data-live-ask>—</bdi></td><td><time data-live-time>—</time><small data-live-stale hidden>آخرین دریافت موجود</small></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p data-live-empty hidden>نمادی مطابق جست‌وجو پیدا نشد.</p>
    <?php earnix_live_sources([['مقایسهٔ شکاف خرید و فروش', earnix_live_url('spreads')]]); ?>
</section>

<?php earnix_live_chart(['crypto']); ?>

<aside class="crypto-footnote"><h2>چرا دو عدد برای یک رمزارز می‌بینم؟</h2><p>آخرین معامله قیمتی است که یک معامله در آن انجام شده. Bid و Ask بهترین سفارش‌های فعلی دفتر سفارش‌اند و هر لحظه ممکن است تغییر کنند. نمودار بیت‌کوین از تاریخچهٔ تکمیل‌شدهٔ روزانه می‌آید و برای خواندن روند کاربرد دارد.</p></aside>
