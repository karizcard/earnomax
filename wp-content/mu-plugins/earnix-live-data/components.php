<?php

defined('ABSPATH') || exit;

function earnix_live_icon(string $name): void {
    ?><span class="dashicons dashicons-<?php echo esc_attr($name); ?>" aria-hidden="true"></span><?php
}

function earnix_live_market_analysis_icon(): void {
    ?>
    <span class="live-market-analysis-icon" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" focusable="false">
            <path d="M10.5 3.5c.8 4.7 2.3 6.2 7 7-4.7.8-6.2 2.3-7 7-.8-4.7-2.3-6.2-7-7 4.7-.8 6.2-2.3 7-7Z"/>
            <path d="M18.5 3a4.2 4.2 0 0 0 2.5 2.5A4.2 4.2 0 0 0 18.5 8 4.2 4.2 0 0 0 16 5.5 4.2 4.2 0 0 0 18.5 3Zm0 10.5c.6 2 1.5 2.9 3.5 3.5-2 .6-2.9 1.5-3.5 3.5-.6-2-1.5-2.9-3.5-3.5 2-.6 2.9-1.5 3.5-3.5Z" opacity=".8"/>
        </svg>
    </span>
    <?php
}

function earnix_live_unit(string $unit): string {
    return ['IRT' => 'تومان', 'USD' => 'دلار', 'JPY' => 'ین', 'INDEX' => 'واحد شاخص'][$unit] ?? $unit;
}

function earnix_live_tiles(array $keys, array $catalog): void {
    foreach ($keys as $key) : [$symbol, $label, , $unit, $feed] = $catalog[$key]; ?>
        <a class="live-quote-tile" href="<?php echo esc_url(earnix_live_symbol_url($key)); ?>" data-live-row="<?php echo esc_attr($key); ?>" data-feed="<?php echo esc_attr($feed); ?>">
            <span class="live-quote-tile__identity"><strong><?php echo esc_html($label); ?></strong><bdi><?php echo esc_html($symbol); ?></bdi></span>
            <span class="live-quote-tile__amount"><bdi data-live-price>—</bdi> <small><?php echo esc_html(earnix_live_unit($unit)); ?></small></span>
            <span class="live-quote-tile__meta"><bdi data-live-change>—</bdi><time data-live-time>—</time><small data-live-stale hidden>آخرین نرخ موجود</small></span>
        </a>
    <?php endforeach;
}

function earnix_live_sources(array $links): void {
    ?><div class="live-sources">
        <?php foreach ($links as [$title, $href]) : ?><a href="<?php echo esc_url($href); ?>"><?php echo esc_html($title); ?></a><?php endforeach; ?>
    </div><?php
}

function earnix_live_chart(array $keys): void {
    $markets = earnix_peak_market_sources();
    ?>
    <section class="live-chart" data-live-chart="<?php echo esc_url(rest_url('earnix/v1/market-history')); ?>" aria-labelledby="live-chart-title">
        <header>
            <div><h2 id="live-chart-title">تاریخچهٔ قیمت</h2><p data-chart-status role="status">آخرین مشاهده و نوع بازار کنار نمودار نمایش داده می‌شود.</p></div>
            <div class="live-chart__controls" data-chart-controls hidden>
                <label>بازار<select data-chart-market>
                    <?php foreach ($keys as $key) : $market = $markets[$key]; ?>
                        <option value="<?php echo esc_attr($key); ?>" data-title="<?php echo esc_attr($market['title']); ?>" data-unit="<?php echo esc_attr($market['unit']); ?>" data-decimals="<?php echo (int) $market['decimals']; ?>"><?php echo esc_html($market['title']); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>بازه<select data-chart-range><option value="week">هفتگی</option><option value="month" selected>ماهانه</option><option value="year">سالانه</option></select></label>
            </div>
        </header>
        <div class="live-chart__plot"><canvas width="960" height="290" aria-hidden="true"></canvas></div>
        <div class="live-chart__metrics" data-chart-metrics hidden>
            <div><span>ابتدای بازه</span><strong data-chart-start></strong></div>
            <div><span>آخرین مشاهده</span><strong data-chart-last></strong></div>
            <div><span>تغییر بازه</span><strong data-chart-change></strong></div>
            <div><span data-chart-unit></span></div>
        </div>
    </section>
    <?php
}

function earnix_live_events(): array {
    return [
        ['jolts-dec-26', '2026-12-01', '15:00', 'employment', 'آمریکا', 'فرصت‌های شغلی JOLTS', 'گزارش فرصت‌های شغلی و گردش نیروی کار برای بازهٔ ۹ مهر تا ۹ آبان ۱۴۰۵.', 'https://www.bls.gov/schedule/2026/12_sched_list.htm'],
        ['nfp-dec-26', '2026-12-04', '13:30', 'employment', 'آمریکا', 'گزارش اشتغال آمریکا', 'اشتغال غیرکشاورزی، نرخ بیکاری و دستمزدها برای بازهٔ ۱۰ آبان تا ۹ آذر ۱۴۰۵.', 'https://www.bls.gov/schedule/2026/12_sched_list.htm'],
        ['fomc-dec-26', '2026-12-09', '', 'policy', 'آمریکا', 'تصمیم فدرال رزرو', 'روز پایانی نشست FOMC. زمان بیانیه را در تقویم رسمی بررسی کنید.', 'https://www.federalreserve.gov/monetarypolicy/fomccalendars.htm'],
        ['cpi-dec-26', '2026-12-10', '13:30', 'inflation', 'آمریکا', 'شاخص قیمت مصرف‌کننده CPI', 'گزارش تغییر قیمت مصرف‌کنندهٔ آمریکا برای بازهٔ ۱۰ آبان تا ۹ آذر ۱۴۰۵.', 'https://www.bls.gov/schedule/2026/12_sched_list.htm'],
        ['ppi-dec-26', '2026-12-15', '13:30', 'inflation', 'آمریکا', 'شاخص قیمت تولیدکننده PPI', 'شاخص تغییر قیمت‌های دریافتی تولیدکنندگان آمریکا برای بازهٔ ۱۰ آبان تا ۹ آذر ۱۴۰۵.', 'https://www.bls.gov/schedule/2026/12_sched_list.htm'],
        ['ecb-dec-26', '2026-12-17', '', 'policy', 'اروپا', 'تصمیم بانک مرکزی اروپا', 'روز دوم نشست سیاست پولی و کنفرانس خبری. جزئیات در برنامهٔ رسمی.', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
        ['boe-dec-26', '2026-12-17', '', 'policy', 'بریتانیا', 'تصمیم بانک انگلستان', 'انتشار خلاصهٔ تصمیم کمیتهٔ سیاست پولی. ساعت را از مرجع رسمی بخوانید.', 'https://www.bankofengland.co.uk/monetary-policy/upcoming-mpc-dates'],
        ['ecb-feb-27', '2027-02-04', '', 'policy', 'اروپا', 'نشست سیاست پولی ECB', 'تاریخ برنامه‌ریزی‌شده برای روز دوم نشست سیاست پولی.', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
        ['ecb-mar-27', '2027-03-18', '', 'policy', 'اروپا', 'نشست سیاست پولی ECB', 'تاریخ برنامه‌ریزی‌شده برای روز دوم نشست سیاست پولی.', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
    ];
}

function earnix_live_upcoming(array $events): array {
    $today = wp_date('Y-m-d', null, new DateTimeZone('Asia/Tehran'));
    return array_values(array_filter($events, static fn(array $event): bool => $event[1] >= $today));
}
