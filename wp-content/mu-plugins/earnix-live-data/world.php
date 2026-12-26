<?php defined('ABSPATH') || exit; ?>

<header class="world-header">
    <div><p>فارکس · فلزات · انرژی · شاخص‌ها</p><h1>قیمت جهانی</h1></div>
    <p>نمودار تاریخی را کنار نرخ ثبت‌شدهٔ بازار بخوانید. تاریخ مشاهده و واحد هر عدد در همان بخش مشخص است.</p>
</header>

<div class="world-workbench">
    <?php earnix_live_chart(['forex', 'gold', 'stocks']); ?>
    <aside class="world-tape" aria-labelledby="world-tape-title">
        <div class="live-data-head"><h2 id="world-tape-title">فلزات و انرژی</h2><button data-live-refresh hidden type="button">تازه‌سازی</button></div>
        <?php earnix_live_tiles(['xau', 'xag', 'brent', 'wti'], $catalog); ?>
        <p data-live-status role="status">آخرین نرخ ثبت‌شده.</p>
    </aside>
</div>
<section class="world-index" aria-labelledby="world-index-title">
    <h2 id="world-index-title">راهنمای بازارهای جهانی</h2>
    <div>
        <a href="<?php echo esc_url(earnix_live_symbol_url('sp500')); ?>"><bdi>SPX</bdi><strong>اس‌اندپی ۵۰۰</strong><span>شاخص شرکت‌های بزرگ آمریکا</span></a>
        <a href="<?php echo esc_url(earnix_live_symbol_url('dow')); ?>"><bdi>DJIA</bdi><strong>داو جونز</strong><span>شاخص قیمت‌وزن ۳۰ شرکت آمریکایی</span></a>
        <a href="<?php echo esc_url(earnix_live_symbol_url('ndx')); ?>"><bdi>NDX</bdi><strong>نزدک ۱۰۰</strong><span>شرکت‌های بزرگ غیرمالی نزدک</span></a>
    </div>
</section>
<p class="live-inline-note">در مقایسهٔ چند نمودار، بازه و تغییر نسبی را یکسان بگیرید. عدد اونس، دلار به‌ازای هر اونس ترواست و عدد شاخص با واحد شاخص گزارش می‌شود.</p>
<?php earnix_live_sources([['ارز و طلای بازار داخلی', earnix_live_url('gold-prices')], ['تقویم اقتصادی', earnix_live_url('economic-calendar')]]); ?>
