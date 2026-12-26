<?php defined('ABSPATH') || exit; ?>

<header class="spread-mast"><div><p>Bid / Ask</p><h1>اسپرد بازار</h1><p>شکاف بهترین خرید و فروش را برای جفت‌های دلاری یک بازار مشخص مقایسه کنید.</p></div><a href="<?php echo esc_url(earnix_live_url('spread-calculator')); ?>">محاسبهٔ هزینه روی حجم معامله</a></header>

<section class="spread-stage" aria-labelledby="spread-table-title">
    <div class="spread-stage__legend"><div><bdi>BID</bdi><p>بهترین نرخ خریدار</p></div><span aria-hidden="true"></span><div><bdi>ASK</bdi><p>بهترین نرخ فروشنده</p></div></div>
    <div class="live-data-head"><div><h2 id="spread-table-title">شکاف دفتر سفارش‌ها</h2><p data-live-status role="status">اسپرد نسبت به قیمت میانی به واحد پایه نمایش داده می‌شود.</p></div><button type="button" data-live-refresh hidden>تازه‌سازی</button></div>
    <label class="spread-sort" data-spread-sort hidden>ترتیب نمایش<select><option value="original">ترتیب بازارها</option><option value="narrow">کمترین اسپرد نسبی</option><option value="wide">بیشترین اسپرد نسبی</option></select></label>
    <div class="live-table-wrap" role="region" tabindex="0" aria-label="جدول اسپرد دفتر سفارش">
        <table class="spread-table">
            <thead><tr><th scope="col">جفت‌ارز</th><th scope="col">Bid</th><th scope="col">Ask</th><th scope="col">اختلاف دلار</th><th scope="col">اسپرد (bps)</th></tr></thead>
            <tbody data-spread-rows>
                <?php foreach (earnix_live_kraken_pairs() as $key => [, , $pair]) : ?>
                    <tr data-feed="kraken" data-live-row="<?php echo esc_attr($key); ?>"><th scope="row"><a href="<?php echo esc_url(earnix_live_symbol_url($key)); ?>"><bdi><?php echo esc_html($pair); ?></bdi></a></th><td><bdi data-live-bid>—</bdi></td><td><bdi data-live-ask>—</bdi></td><td><bdi data-live-gap>—</bdi></td><td><bdi data-live-bps>—</bdi><meter data-spread-meter min="0" max="10" value="0" aria-label="اسپرد نسبی، تا ۱۰ واحد پایه" hidden></meter><small data-live-stale hidden>آخرین دریافت موجود</small></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="spread-stage__note">اسپرد نسبی از تقسیم اختلاف Ask و Bid بر قیمت میانی به دست می‌آید. هر ۱۰۰ واحد پایه برابر یک درصد است. زمان دریافت خوراک: <time data-spread-time>—</time></p>
</section>

<div class="live-split-note"><article><h2>برای فارکس</h2><p>برای مقایسهٔ اسپرد بروکرها، نوع حساب و ساعت مشاهده را کنار عدد بخوانید.</p><a href="https://radar.iranbroker.net/spread">مشاهدهٔ پایش اسپرد</a></article><article><h2>برای هزینهٔ یک سفارش</h2><p>حجم، ارز حساب، اندازهٔ پیپ و کمیسیون را وارد کنید تا هزینهٔ برآوردی به یک عدد قابل مقایسه تبدیل شود.</p><a href="<?php echo esc_url(earnix_live_url('spread-calculator')); ?>">ماشین‌حساب اسپرد</a></article></div>
