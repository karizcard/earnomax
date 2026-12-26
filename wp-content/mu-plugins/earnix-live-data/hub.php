<?php defined('ABSPATH') || exit; ?>

<section class="live-terminal" aria-labelledby="live-title">
    <div class="live-terminal__intro">
        <p class="live-terminal__edition"><?php earnix_live_icon('dashboard'); ?> میز بازار ارنومکس</p>
        <h1 id="live-title">داده‌های زنده</h1>
        <p>در یک نگاه ببینید بازار چه عددی ثبت کرده، خبر بعدی چه زمانی است و هزینهٔ اجرای معامله از کجا می‌آید.</p>
    </div>
    <div class="live-terminal__board" aria-label="گزیدهٔ نرخ‌های بازار">
        <div class="live-terminal__board-head"><h2>در یک نگاه</h2><button data-live-refresh hidden type="button">دریافت دوباره</button></div>
        <div class="live-terminal__quotes"><?php earnix_live_tiles(['usd', 'gold-18k', 'xau', 'btc'], $catalog); ?></div>
        <p class="live-terminal__feed" data-live-status role="status">زمان ثبت یا دریافت داده کنار قیمت درج می‌شود.</p>
    </div>
</section>

<section class="live-routes" aria-labelledby="live-routes-title">
    <h2 id="live-routes-title">از کدام بازار شروع می‌کنید؟</h2>
    <?php
    $lanes = [
        ['قیمت و مسیر بازار', 'chart-line', ['gold-prices', 'crypto-prices', 'global-prices', 'iran-stock-market-map', 'crypto-market-map', 'forex-market-map']],
        ['هزینه و مشخصات معامله', 'calculator', ['spreads', 'swap-commission', 'trading-symbols']],
        ['خبر و سیاست پولی', 'calendar-alt', ['economic-calendar', 'central-bank-rates']],
    ];
    foreach ($lanes as [$title, $icon, $slugs]) : ?>
        <article class="live-route">
            <h3><?php earnix_live_icon($icon); ?> <?php echo esc_html($title); ?></h3>
            <?php foreach ($slugs as $slug) : ?><a href="<?php echo esc_url(earnix_live_url($slug)); ?>"><?php echo esc_html($pages[$slug]['name']); ?></a><?php endforeach; ?>
        </article>
    <?php endforeach; ?>
</section>

<?php $upcoming = earnix_live_upcoming(earnix_live_events()); ?>
<section class="live-up-next" aria-labelledby="live-next-title">
    <div><h2 id="live-next-title">نزدیک‌ترین رویداد منتخب</h2>
        <?php if ($upcoming) : ?>
            <p><strong><?php echo esc_html($upcoming[0][5]); ?></strong> · <time dir="rtl" datetime="<?php echo esc_attr($upcoming[0][1]); ?>"><?php echo esc_html(earnix_solar_date($upcoming[0][1])); ?></time></p>
            <p><?php echo esc_html($upcoming[0][6]); ?></p>
        <?php else : ?><p>تاریخ انتشارهای بعدی را از مراجع رسمی در تقویم ببینید.</p><?php endif; ?>
    </div>
    <a href="<?php echo esc_url(earnix_live_url('economic-calendar')); ?>">مشاهدهٔ خط زمانی تقویم</a>
</section>
