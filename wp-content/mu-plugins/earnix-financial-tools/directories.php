<?php

defined('ABSPATH') || exit;

switch ($tool['kind']) {
    case 'hub':
        $groups = [
            ['اندازهٔ معامله و ریسک', 'حجم معامله و اثر زیان‌های پیاپی بر سرمایه را بسنجید.', ['drawdown-lab', 'trading-calculators']],
            ['محاسبه و تبدیل', 'برای سنجیدن هزینه، وجه تضمین و ارزش تبدیل.', ['spread-calculator', 'leverage-calculator', 'currency-converter']],
            ['دیده‌بان و تقویم', 'برای دیدن نرخ، نمودار و زمان انتشار تصمیم یا داده.', ['crypto-prices', 'global-prices', 'economic-calendar', 'central-bank-rates']],
            ['مقایسه قبل از انتخاب', 'برای یکسان‌سازی معیارها و خواندن هزینه‌ها و شرایط هر گزینه.', ['compare-financial-institutions', 'exchange-price-comparison', 'forex-broker-bonuses']],
        ];
        foreach ($groups as [$title, $description, $slugs]) : ?>
            <div class="earnix-tools__group">
                <h2><?php echo esc_html($title); ?></h2>
                <p class="earnix-tools__section-note"><?php echo esc_html($description); ?></p>
                <?php earnix_tools_cards($slugs, $pages); ?>
            </div>
        <?php endforeach;
        break;

    case 'crypto':
    case 'world':
        $all_quotes = earnix_market_board_rows();
        $quote_keys = $tool['kind'] === 'crypto' ? ['btc', 'eth'] : ['xau', 'usd', 'coin-emami'];
        $market_keys = $tool['kind'] === 'crypto' ? ['crypto'] : ['forex', 'gold', 'stocks'];
        $markets = earnix_peak_market_sources();
        ?>
        <section class="earnix-tools__quotes" data-tool-quotes="<?php echo esc_url(rest_url('earnix/v1/market-board')); ?>" aria-labelledby="tool-quotes-title">
            <div class="earnix-tools__quotes-head"><div><h2 id="tool-quotes-title">آخرین نرخ‌های ثبت‌شده</h2><p data-quote-status role="status">برای دیدن نرخ‌ها جاوااسکریپت را فعال کنید.</p></div><button type="button" data-quote-refresh hidden>دریافت دوبارهٔ نرخ‌ها</button></div>
            <div class="earnix-tools__stat-grid">
                <?php foreach ($quote_keys as $quote_key) : ?>
                    <?php [$symbol, $name, $icon, , $unit, $digits] = $all_quotes[$quote_key]; ?>
                    <article data-quote-row="<?php echo esc_attr($quote_key); ?>" data-digits="<?php echo (int) $digits; ?>">
                        <h3><?php echo esc_html($name); ?> <bdi><?php echo esc_html($symbol); ?></bdi></h3>
                        <strong><bdi data-quote-value>—</bdi> <small><?php echo esc_html($unit); ?></small></strong>
                        <div class="earnix-tools__quote-detail"><bdi data-quote-change>—</bdi><time data-quote-time>—</time></div>
                        <p data-quote-stale hidden>آخرین نرخ موجود</p>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="earnix-tools__section-note">زمان ثبت به وقت تهران است. تغییرها ۲۴ ساعته‌اند.</p>
        </section>
        <section class="earnix-tools__chart" data-history="<?php echo esc_url(rest_url('earnix/v1/market-history')); ?>" aria-labelledby="tool-chart-title">
            <div class="earnix-tools__chart-head">
                <div><h2 id="tool-chart-title">نمودار تاریخچهٔ بازار</h2><p data-history-status role="status">برای دیدن نمودار جاوااسکریپت را فعال کنید.</p></div>
                <div class="earnix-tools__chart-controls" hidden data-history-controls>
                    <label>نماد
                        <select data-history-market>
                            <?php foreach ($market_keys as $key) : $market = $markets[$key]; ?>
                                <option value="<?php echo esc_attr($key); ?>" data-title="<?php echo esc_attr($market['title']); ?>" data-unit="<?php echo esc_attr($market['unit']); ?>" data-decimals="<?php echo (int) $market['decimals']; ?>"><?php echo esc_html($market['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>بازه
                        <select data-history-range><option value="week">هفتگی</option><option value="month" selected>ماهانه</option><option value="year">سالانه</option></select>
                    </label>
                </div>
            </div>
            <canvas data-history-canvas width="900" height="235" aria-hidden="true"></canvas>
            <div class="earnix-tools__chart-summary" data-history-summary hidden>
                <div><span>آخرین مشاهده</span><strong data-history-latest>—</strong></div>
                <div><span>تغییر در بازه</span><strong data-history-change>—</strong></div>
                <div><span>واحد</span><p data-history-unit></p></div>
            </div>
        </section>
        <?php
        break;

    case 'institutions':
        $directories = [
            ['بروکرهای فارکس', 'مقایسهٔ حداقل واریز، پلتفرم، نوع حساب و روش‌های پرداخت.', 'broker-directory', 'brokers'],
            ['صرافی‌های ارز دیجیتال', 'بررسی بازارهای معاملاتی، احراز هویت، کارمزد و شبکه‌ها.', 'crypto-exchange-directory', 'crypto-exchanges'],
            ['پراپ‌فرم‌ها', 'مقایسهٔ هزینهٔ چالش، افت سرمایه و مشخصات حساب ارزیابی.', 'prop-forms', 'prop-firms'],
            ['کارگزاری‌های بورس', 'بررسی سامانه‌های معاملاتی، شعب و خدمات اعلام‌شده.', 'stock-broker-directory', 'stock-brokers'],
        ];
        ?>
        <h2>فهرست مؤسسات بر اساس نوع خدمت</h2>
        <div class="earnix-tools__stat-grid">
            <?php foreach ($directories as [$label, $description, $category, $slug]) : $term = get_category_by_slug($category); ?>
                <article><h3><?php echo esc_html($label); ?></h3><p><?php echo esc_html($description); ?></p><?php if ($term) : ?><strong><?php echo esc_html(number_format_i18n($term->count)); ?> <small>پروفایل</small></strong><?php endif; ?><a href="<?php echo esc_url(earnix_tools_url($slug)); ?>">مشاهدهٔ فهرست <?php echo esc_html($label); ?></a></article>
            <?php endforeach; ?>
        </div>
        <?php earnix_tools_source_links([
            ['سیاست تحریریهٔ ارنومکس', 'روش مقایسه و شیوهٔ گزارش اصلاح', earnix_tools_url('editorial-policy')],
            ['ماشین‌حساب اسپرد', 'مقایسهٔ هزینه برای حجم و شرایط یکسان', earnix_tools_url('spread-calculator')],
            ['هشدار کلاهبرداری', 'نشانه‌های ریسک هنگام ارزیابی یک مؤسسه', earnix_tools_url('scam-alerts')],
        ]); ?>
        <?php
        break;

    case 'bonus':
        $checks = [
            'متن کامل شرایط را از صفحهٔ رسمی بروکر خوانده‌ام.',
            'محدودیت کشور، نوع حساب و تاریخ پایان را بررسی کرده‌ام.',
            'شرط حجم معامله و محدودیت برداشت اصل اعتبار و سود را می‌دانم.',
            'اثر برداشت یا حذف بونوس بر مارجین موقعیت‌های باز را بررسی کرده‌ام.',
            'هزینهٔ حساب با طرح و بدون طرح را برای یک سناریوی یکسان مقایسه کرده‌ام.',
        ];
        ?>
        <section class="earnix-tools__checklist" data-bonus-checklist aria-labelledby="bonus-title">
            <h2 id="bonus-title">چک‌لیست بررسی بونوس</h2>
            <p>برای هر موردی که از متن رسمی بررسی کرده‌اید، علامت بزنید.</p>
            <div hidden data-bonus-progress><progress max="<?php echo count($checks); ?>" value="0" aria-label="پیشرفت بررسی شرایط"></progress><span data-bonus-count role="status"></span></div>
            <?php foreach ($checks as $check) : ?><label><input type="checkbox" disabled> <span><?php echo esc_html($check); ?></span></label><?php endforeach; ?>
            <noscript><p>برای علامت زدن موارد، جاوااسکریپت را فعال کنید.</p></noscript>
        </section>
        <?php earnix_tools_source_links([
            ['فهرست بروکرهای ارنومکس', 'مقایسهٔ مشخصات حساب و امکانات بروکرها', earnix_tools_url('brokers')],
        ]); ?>
        <?php
        break;
}
