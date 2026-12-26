<?php

defined('ABSPATH') || exit;

[$code, $label, $group, $unit, $feed, $context] = $selected;
$unit_label = earnix_live_unit($unit);
$history = earnix_symbol_history_source($requested, $selected);
$quote = earnix_symbol_cached_quote($requested, $feed);
$change = $quote['change'] ?? null;
$header_art = match ($requested) {
    'gold-18k', 'gold-mesghal', 'xau' => 'symbol-gold-hero.webp',
    'coin-emami', 'coin-half', 'coin-quarter' => 'symbol-coin-hero.webp',
    'xag' => 'symbol-silver-hero.webp',
    'brent', 'wti' => 'symbol-oil-hero.webp',
    'dow', 'sp500', 'ndx' => 'symbol-index-hero.webp',
    default => $group === 'crypto' ? 'symbol-token-hero.webp' : 'symbol-fx-hero.webp',
};
$basis = match ($requested) {
    'gold-18k' => 'هر گرم · عیار ۷۵۰',
    'gold-mesghal' => 'هر مثقال · مظنه',
    'coin-emami', 'coin-half', 'coin-quarter' => 'هر عدد سکه',
    'xau', 'xag' => 'هر اونس تروا',
    'brent', 'wti' => 'هر بشکه',
    default => $unit === 'INDEX' ? 'امتیاز شاخص' : 'هر واحد',
};
$related_page = match ($group) {
    'gold', 'fx' => ['تابلوی ارز و طلا', 'gold-prices'],
    'world' => ['قیمت‌های جهانی', 'global-prices'],
    'crypto' => ['تابلوی رمزارزها', 'crypto-prices'],
};
?>
<article id="symbol-detail" class="symbol-detail<?php if ($group === 'gold') echo ' symbol-detail--gold'; ?>" aria-labelledby="symbol-title" data-symbol-detail>
    <header class="symbol-detail__heading symbol-detail__heading--illustrated">
        <div>
            <p><?php echo esc_html($families[$group]); ?> <span aria-hidden="true">·</span> <bdi><?php echo esc_html($code); ?></bdi></p>
            <h1 id="symbol-title"><?php echo esc_html(($feed === 'official' ? 'مشخصات ' : 'قیمت ') . $label); ?></h1>
        </div>
        <img class="symbol-detail__heading-art" src="<?php echo esc_url(plugin_dir_url(__FILE__) . $header_art); ?>" alt="" width="720" height="260" decoding="async" fetchpriority="low">
        <a href="#symbols-list-title"><?php earnix_live_icon('list-view'); ?> فهرست نمادها</a>
    </header>

    <div class="symbol-detail__layout<?php if (!$history) echo ' symbol-detail__layout--single'; ?>">
        <section class="symbol-card symbol-card--quote" aria-labelledby="symbol-quote-title" data-symbol-quote
            data-symbol-price="<?php echo esc_attr((string) ($quote['price'] ?? '')); ?>"
            <?php if (!in_array($feed, ['history', 'official'], true)) : ?>data-live-row="<?php echo esc_attr($requested); ?>" data-feed="<?php echo esc_attr($feed); ?>"<?php endif; ?>
            <?php if ($feed === 'history') : ?>data-symbol-quote-from-history<?php endif; ?>>
            <h2 id="symbol-quote-title"><?php echo $feed === 'official' ? 'شناسنامهٔ شاخص' : 'آخرین نرخ موجود'; ?></h2>
            <?php if ($feed !== 'official') : ?>
                <p class="symbol-card__price"><bdi data-live-price><?php echo $quote ? esc_html(number_format_i18n($quote['price'], $quote['price'] < 10 ? 6 : 2)) : '—'; ?></bdi> <small><?php echo esc_html($unit_label); ?></small></p>
                <div class="symbol-card__meta">
                    <?php if ($feed === 'local') : ?>
                        <span class="symbol-card__change">تغییر ۲۴ساعته <bdi data-live-change<?php if ($change !== null) : ?> data-direction="<?php echo (int) ($change <=> 0); ?>"<?php endif; ?>><?php echo $change === null ? '—' : esc_html(($change > 0 ? '+' : '') . number_format_i18n($change, 2) . '٪'); ?></bdi></span>
                    <?php endif; ?>
                    <small><?php echo $feed === 'kraken' ? 'زمان دریافت' : 'آخرین ثبت'; ?> <time data-live-time<?php if ($quote) : ?> datetime="<?php echo esc_attr(gmdate(DATE_ATOM, $quote['timestamp'])); ?>"<?php endif; ?>><?php echo $quote ? esc_html(earnix_solar_timestamp($quote['timestamp'], new DateTimeZone('Asia/Tehran')) . '، ' . Earnix_Goal_Calendar::digits(wp_date('H:i', $quote['timestamp'], new DateTimeZone('Asia/Tehran')))) : '—'; ?></time></small>
                    <small data-live-stale<?php if (empty($quote['stale'])) echo ' hidden'; ?>>آخرین دادهٔ موجود</small>
                </div>
            <?php endif; ?>
            <dl class="symbol-card__facts">
                <div><dt>بازار</dt><dd><?php echo esc_html($families[$group]); ?></dd></div>
                <div><dt>مبنای قیمت</dt><dd><?php echo esc_html($basis); ?></dd></div>
                <div><dt>واحد</dt><dd><?php echo esc_html($unit_label); ?></dd></div>
            </dl>
            <?php if ($group === 'gold') : ?>
                <div class="symbol-card__calculator" data-symbol-calculator hidden>
                    <label for="symbol-quantity"><?php echo $requested === 'gold-18k' ? 'وزن به گرم' : ($requested === 'gold-mesghal' ? 'وزن به مثقال' : 'تعداد سکه'); ?></label>
                    <div><input id="symbol-quantity" type="number" dir="ltr" value="1" min="0" step="<?php echo str_starts_with($requested, 'coin-') ? '1' : 'any'; ?>">
                        <output for="symbol-quantity" aria-label="ارزش برآوردی به تومان">—</output></div>
                    <small>برآورد بر اساس نرخ بالا، بدون هزینه‌های معامله</small>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($history) : ?>
            <section class="symbol-card symbol-card--chart" aria-labelledby="symbol-history-title"
                data-symbol-chart="<?php echo esc_url(add_query_arg('symbol', $requested, rest_url('earnix/v1/symbol-history'))); ?>" data-symbol-unit="<?php echo esc_attr($unit_label); ?>">
                <header class="symbol-chart__heading">
                    <div><h2 id="symbol-history-title">روند قیمت <?php echo esc_html($label); ?></h2><p><?php echo esc_html($history['measure'] . ' · ' . $unit_label); ?></p></div>
                    <div class="symbol-chart__periods" role="group" aria-label="بازهٔ نمودار" data-symbol-periods hidden>
                        <button type="button" data-days="7" aria-pressed="false">۷ روز</button>
                        <button type="button" data-days="30" aria-pressed="true">۳۰ روز</button>
                        <button type="button" data-days="90" aria-pressed="false">۹۰ روز</button>
                        <button type="button" data-days="365" aria-pressed="false">۱ سال</button>
                    </div>
                </header>
                <div class="symbol-chart__stage" data-symbol-stage>
                    <p class="symbol-chart__status" data-symbol-status role="status">تاریخچهٔ ثبت‌شدهٔ این نماد</p>
                    <button class="symbol-chart__retry" type="button" data-symbol-retry hidden>تلاش دوباره</button>
                    <div class="symbol-chart__drawing" data-symbol-drawing hidden>
                        <div class="symbol-chart__axis" data-symbol-y aria-hidden="true"></div>
                        <div class="symbol-chart__figure" data-symbol-figure>
                            <svg viewBox="0 0 640 220" preserveAspectRatio="none" aria-hidden="true">
                                <defs><linearGradient id="symbol-chart-fill" x1="0" x2="0" y1="0" y2="1" gradientUnits="objectBoundingBox"><stop offset="0" stop-color="currentColor" stop-opacity=".32"/><stop offset="1" stop-color="currentColor" stop-opacity=".02"/></linearGradient></defs>
                                <path fill="url(#symbol-chart-fill)" data-symbol-area/>
                                <path fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" data-symbol-line/>
                            </svg>
                            <span class="symbol-chart__point" data-symbol-point aria-hidden="true"></span>
                        </div>
                        <div class="symbol-chart__dates" data-symbol-dates aria-hidden="true"></div>
                    </div>
                </div>
                <div class="symbol-chart__selection" data-symbol-selection hidden>
                    <output for="symbol-point-picker" data-symbol-reading></output>
                    <input type="range" id="symbol-point-picker" aria-label="مرور نقاط نمودار" dir="ltr" value="0" min="0" max="0">
                </div>
                <dl class="symbol-chart__metrics" data-symbol-metrics hidden>
                    <div><dt>کمترین در بازه</dt><dd data-symbol-min></dd></div>
                    <div><dt>بیشترین در بازه</dt><dd data-symbol-max></dd></div>
                    <div><dt>تغییر در بازه</dt><dd data-symbol-performance></dd></div>
                </dl>
                <details class="symbol-chart__table" data-symbol-table hidden>
                    <summary>آخرین داده‌های بازه</summary>
                    <table><thead><tr><th scope="col">تاریخ</th><th scope="col"><?php echo esc_html($unit_label); ?></th></tr></thead><tbody></tbody></table>
                </details>
                <noscript><p>برای مشاهدهٔ نمودار تعاملی، جاوااسکریپت مرورگر را فعال کنید.</p></noscript>
            </section>
        <?php endif; ?>
    </div>

    <section class="symbol-card symbol-card--about" aria-labelledby="symbol-about-title">
        <div><h2 id="symbol-about-title">دربارهٔ <?php echo esc_html($label); ?></h2><p><?php echo esc_html($context); ?></p></div>
        <a href="<?php echo esc_url(earnix_live_url($related_page[1])); ?>"><?php echo esc_html($related_page[0]); ?></a>
    </section>
    <?php require __DIR__ . '/symbol-insights-view.php'; ?>
</article>
