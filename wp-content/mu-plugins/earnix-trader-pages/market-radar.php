<?php defined('ABSPATH') || exit; ?>

<section class="trader-hero trader-hero--radar" aria-labelledby="trader-title">
    <div class="trader-hero__copy">
        <p class="trader-hero__label"><?php $earnix_icon('dashboard'); ?> رادار بازار</p>
        <h1 id="trader-title">از قیمت تا وضعیت دسترسی.</h1>
        <p>آخرین نرخ ارز، طلا و رمزارز را با زمان ثبت ببینید. برای دسترسی سرورها و مقایسهٔ اسپرد، به پایشگر اصلی بروید.</p>
        <div class="trader-hero__actions">
            <a class="trader-button" href="https://radar.iranbroker.net/uptime">مشاهدهٔ وضعیت سرورها</a>
            <a class="trader-button trader-button--outline" href="https://radar.iranbroker.net/spread">مقایسهٔ اسپرد</a>
        </div>
    </div>
    <?php
    $earnix_quotes = earnix_market_board_rows();
    $earnix_quote_groups = ['xau' => 'currency', 'usd' => 'currency', 'coin-emami' => 'currency', 'btc' => 'crypto', 'eth' => 'crypto'];
    ?>
    <section class="radar-board" aria-labelledby="radar-board-title" data-radar="<?php echo esc_url(rest_url('earnix/v1/market-board')); ?>">
        <div class="radar-board__head">
            <div><h2 id="radar-board-title">دیده‌بان قیمت</h2><p data-radar-status role="status">در حال دریافت آخرین نرخ‌ها</p></div>
            <button type="button" class="radar-board__refresh" data-radar-refresh hidden aria-label="دریافت دوبارهٔ نرخ‌ها"><?php $earnix_icon('update'); ?></button>
        </div>
        <div class="radar-board__filters" role="group" aria-label="فیلتر بازار" data-radar-filters hidden>
            <button type="button" aria-pressed="true" data-radar-filter="all">همه</button>
            <button type="button" aria-pressed="false" data-radar-filter="currency">ارز و طلا</button>
            <button type="button" aria-pressed="false" data-radar-filter="crypto">رمزارز</button>
        </div>
        <ul class="radar-board__list">
            <?php foreach ($earnix_quote_groups as $quote_key => $quote_group) : ?>
                <?php [$quote_symbol, $quote_name, $quote_icon, , $quote_unit, $quote_digits] = $earnix_quotes[$quote_key]; ?>
                <li data-radar-row="<?php echo esc_attr($quote_key); ?>" data-radar-group="<?php echo esc_attr($quote_group); ?>" data-radar-digits="<?php echo (int) $quote_digits; ?>">
                    <div class="radar-board__symbol"><span aria-hidden="true"><?php echo esc_html($quote_icon); ?></span><div><strong><?php echo esc_html($quote_name); ?></strong><bdi><?php echo esc_html($quote_symbol); ?></bdi></div></div>
                    <div class="radar-board__timestamp"><time data-radar-time>—</time><span data-radar-age hidden>آخرین نرخ موجود</span></div>
                    <div class="radar-board__value"><bdi data-radar-price>—</bdi><small><?php echo esc_html($quote_unit); ?></small><bdi data-radar-change hidden></bdi></div>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="radar-board__source">زمان ثبت به وقت تهران · تغییر ۲۴ ساعته</p>
        <noscript><p>برای دریافت نرخ‌ها، جاوااسکریپت مرورگر را فعال کنید.</p></noscript>
    </section>
</section>

<section class="trader-section" aria-labelledby="radar-tools-title">
    <div class="trader-section__heading"><h2 id="radar-tools-title">برای بررسی دقیق‌تر بازار</h2></div>
    <?php $earnix_cards([
        ['dashboard', 'دسترسی بروکرها و صرافی‌ها', 'وضعیت دسترسی سرورها و سابقهٔ قطعی را در سرویس اصلی رادار ببینید. زمان ثبت داده را کنار گزارش وضعیت بخوانید.', 'https://radar.iranbroker.net/uptime', 'دیدن وضعیت در رادار'],
        ['chart-area', 'اسپرد فارکس و رمزارز', 'اختلاف قیمت خرید و فروش را برای یک بازار یا نماد مشخص مقایسه کنید. اسپرد می‌تواند با نقدشوندگی و زمان تغییر کند.', 'https://radar.iranbroker.net/spread', 'باز کردن اسپرد مانیتور'],
        ['list-view', 'فهرست‌های ارنومکس', 'برای بررسی مشخصات مؤسسات و مقایسهٔ گزینه‌ها، از اطلاعات فهرست‌ بروکرهای ارنومکس استفاده کنید.', home_url('/brokers/'), 'مقایسهٔ بروکرها در ارنومکس'],
    ]); ?>
</section>
