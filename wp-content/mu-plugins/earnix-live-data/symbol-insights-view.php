<?php
defined('ABSPATH') || exit;

$comparison = in_array($unit, ['IRT', 'USD'], true);
$periods = [30 => '۳۰ روز', 90 => '۹۰ روز', 365 => '۱ سال', 1095 => '۳ سال'];
$faq = [
    ["مبنای قیمت {$label} چیست؟", "مبنای نمایش {$basis} و واحد قیمت {$unit_label} است. {$context}"],
    ["برای مقایسهٔ {$label} به چه نکاتی توجه کنیم؟", 'واحد قیمت، زمان ثبت و بازار مرجع را یکسان بگیرید. نرخ‌های ثبت‌شده در زمان‌های متفاوت الزاماً قابل مقایسه نیستند.'],
];
?>
<section class="symbol-card symbol-insights__faq" aria-labelledby="symbol-faq-title">
    <h2 id="symbol-faq-title">سؤال‌های متداول <?php echo esc_html($label); ?></h2>
    <?php if ($history) : ?>
        <details><summary>آخرین قیمت <?php echo esc_html($label); ?> چقدر است؟</summary>
            <p><span data-insight-quote><?php echo $quote ? esc_html(number_format_i18n($quote['price'], 2) . ' ' . $unit_label) : 'آخرین نرخ و زمان ثبت را در کارت قیمت همین صفحه ببینید.'; ?></span></p>
        </details>
        <?php if ($feed === 'local') : ?>
            <details><summary>قیمت <?php echo esc_html($label); ?> در ۲۴ ساعت گذشته چقدر تغییر کرده است؟</summary><p data-insight-day>تغییر ۲۴ساعته در صورت انتشار نرخ به‌روز در کارت قیمت نمایش داده می‌شود.</p></details>
            <details><summary>کمترین و بیشترین قیمت ۲۴ساعته چقدر بوده؟</summary><p data-insight-day-range>زمانی نمایش داده می‌شود که هر دو حد بازه در دادهٔ به‌روز منتشر شده باشند.</p></details>
        <?php endif; ?>
        <details data-insight-month-question><summary>قیمت <?php echo esc_html($label); ?> در یک ماه چقدر تغییر کرده است؟</summary><p data-insight-month-answer>تغییر از مقایسهٔ آخرین مشاهدهٔ روزانه با نرخ مبنای ۳۰ روز قبل به دست می‌آید. اگر پوشش زمانی کافی باشد، عدد در جدول بازده می‌آید.</p></details>
        <details><summary>نمودار و تاریخچهٔ <?php echo esc_html($label); ?> را کجا ببینیم؟</summary><p>در <a href="#symbol-history-title">نمودار روند قیمت</a> بازه را انتخاب کنید. بخش تحلیل تکنیکال هم روند روزانه و میانگین‌های متحرک را نمایش می‌دهد.</p></details>
    <?php endif; ?>
    <?php foreach ($faq as [$question, $answer]) : ?>
        <details><summary><?php echo esc_html($question); ?></summary><p><?php echo esc_html($answer); ?></p></details>
    <?php endforeach; ?>
    <?php if ($group === 'gold') : ?>
        <details><summary>چه عواملی روی قیمت <?php echo esc_html($label); ?> اثر دارند؟</summary><p>قیمت جهانی طلا و نرخ ارز در ارزش طلای به‌کاررفته اثر دارند. برای سکه، عرضه و تقاضای همان قطعه هم می‌تواند قیمت بازار را از ارزش طلای آن جدا کند.</p></details>
        <details><summary>آیا نرخ نمایش‌داده‌شده مبلغ نهایی خرید است؟</summary><p>مبلغ معامله به قیمت خرید یا فروش، اختلاف نرخ فروشنده و هزینه‌های قابل اعمال بستگی دارد. نرخ مرجع این صفحه مبنای مقایسه و برآورد است.</p></details>
    <?php endif; ?>
</section>

<?php if ($history) : ?>
    <div class="symbol-insights" data-symbol-insights="<?php echo esc_url(add_query_arg('symbol', $requested, rest_url('earnix/v1/symbol-insights'))); ?>" data-label="<?php echo esc_attr($label); ?>" data-unit="<?php echo esc_attr($unit_label); ?>" data-unit-code="<?php echo esc_attr($unit); ?>">
        <section class="symbol-card" aria-labelledby="symbol-returns-title">
            <h2 id="symbol-returns-title">بازده در بازه‌های مختلف</h2>
            <div class="symbol-insights__table" tabindex="0" role="region" aria-labelledby="symbol-returns-title">
                <table><thead><tr><th scope="col">۲۴ ساعت</th><th scope="col">۱ هفته</th><th scope="col">۳۰ روز</th><th scope="col">۹۰ روز</th><th scope="col">۱ سال</th><th scope="col">از ابتدای سال میلادی</th></tr></thead>
                    <tbody><tr><?php foreach (['day', 'week', 'month', 'quarter', 'year', 'ytd'] as $period) : ?><td data-symbol-return="<?php echo esc_attr($period); ?>">—</td><?php endforeach; ?></tr></tbody>
                </table>
            </div>
            <p class="symbol-insights__note" data-insight-status role="status">بازه‌های بلندتر بر پایهٔ مشاهده‌های روزانه‌اند. خط تیره یعنی دادهٔ قابل‌محاسبه در دسترس نیست.</p>
            <button type="button" data-insight-retry hidden>تلاش دوباره</button>
        </section>

        <?php if ($comparison) : ?>
            <section class="symbol-card" aria-labelledby="symbol-compare-title" data-insight-compare>
                <header class="symbol-insights__header"><div><h2 id="symbol-compare-title">مقایسهٔ بازده <?php echo esc_html($label); ?></h2><p>بر پایهٔ تومان، از تاریخ مشترک به بعد</p></div>
                    <div class="symbol-chart__periods" role="group" aria-label="بازهٔ مقایسه" data-insight-periods hidden>
                        <?php foreach ($periods as $days => $title) : ?><button type="button" data-period="<?php echo (int) $days; ?>" aria-pressed="<?php echo $days === 30 ? 'true' : 'false'; ?>"><?php echo esc_html($title); ?></button><?php endforeach; ?>
                    </div>
                </header>
                <p class="symbol-insights__note" data-insight-compare-note>با تاریخچهٔ مشترک دارایی‌ها محاسبه می‌شود.</p>
                <ul class="symbol-insights__legend" data-insight-compare-legend hidden></ul>
                <div data-insight-compare-plot></div>
                <details class="symbol-insights__calculator" data-insight-calculator hidden>
                    <summary>ماشین‌حساب بازده</summary>
                    <div class="symbol-card__calculator">
                        <label for="symbol-compare-capital">سرمایهٔ ابتدای بازه به تومان</label>
                        <div><input id="symbol-compare-capital" type="number" dir="ltr" min="1" step="1" inputmode="numeric">
                            <output for="symbol-compare-capital">—</output></div>
                        <small>ارزش تقریبی در پایان بازهٔ نمودار، پیش از هزینه‌های معامله</small>
                    </div>
                </details>
            </section>
            <?php if ($requested !== 'usd') : ?>
                <section class="symbol-card" aria-labelledby="symbol-equivalent-title" data-insight-equivalent>
                    <h2 id="symbol-equivalent-title">روند قیمت و برابری دلار</h2>
                    <p class="symbol-insights__note" data-insight-equivalent-note>هر خط به‌صورت درصد تغییر از ابتدای همان بازه نمایش داده می‌شود.</p>
                    <ul class="symbol-insights__legend" data-insight-equivalent-legend hidden></ul>
                    <div data-insight-equivalent-plot></div>
                    <p class="symbol-insights__note" data-insight-equivalent-value hidden></p>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <section class="symbol-card" aria-labelledby="symbol-technical-title">
            <header class="symbol-insights__header"><div><h2 id="symbol-technical-title">نمودار تحلیل تکنیکال <?php echo esc_html($label); ?></h2><p data-insight-technical-note><?php echo $feed === 'kraken' ? 'قیمت روزانه و میانگین متحرک' : esc_html($history['measure'] . ' و میانگین متحرک'); ?></p></div>
                <fieldset class="symbol-insights__indicators" data-insight-indicators hidden>
                    <legend class="screen-reader-text">میانگین متحرک</legend>
                    <label><input type="checkbox" data-insight-ma="7" checked> ۷ مشاهده</label>
                    <label><input type="checkbox" data-insight-ma="30" checked> ۳۰ مشاهده</label>
                </fieldset>
            </header>
            <div data-insight-technical-plot></div>
            <p class="symbol-insights__note" data-insight-technical-value hidden></p>
        </section>
        <noscript><p>برای مشاهدهٔ نمودارهای تعاملی، جاوااسکریپت مرورگر را فعال کنید.</p></noscript>
    </div>
<?php endif; ?>
