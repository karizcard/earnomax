<?php

defined('ABSPATH') || exit;
require_once __DIR__ . '/components.php';

$capital = 100000000;
$losses = 8;
$risks = [4, 1.5];
$scenarios = [
    ['label' => 'سناریوی الف', 'tone' => 'coral'],
    ['label' => 'سناریوی ب', 'tone' => 'mint'],
];
$format = static fn(float $value, int $digits = 0): string => strtr(number_format($value, $digits), [
    '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷',
    '8' => '۸', '9' => '۹', '.' => '٫', ',' => '٬',
]);

get_header();
?>
<main id="content" class="drawdown-lab" dir="rtl" data-drawdown-lab>
    <div class="drawdown-lab__shell">
        <nav class="drawdown-lab__breadcrumb" aria-label="بخش ابزارهای مالی">
            <a href="<?php echo esc_url(earnix_tools_url('financial-tools')); ?>">همهٔ ابزارهای مالی</a>
        </nav>

        <header class="drawdown-lab__hero">
            <p class="drawdown-lab__kicker">شبیه‌ساز ریسک <span aria-hidden="true"></span> ارنومکس</p>
            <h1>آزمایشگاه <em>افت سرمایه</em></h1>
            <p>اگر چند معامله پشت‌سرهم زیان بدهند، چقدر از سرمایه می‌ماند؟ دو اندازهٔ ریسک را کنار هم امتحان کنید و فاصله تا جبران افت را ببینید.</p>
        </header>

        <section class="drawdown-lab__workspace" aria-label="مقایسهٔ سناریوهای افت سرمایه">
            <section class="drawdown-lab__controls" aria-labelledby="drawdown-inputs-title">
                <h2 id="drawdown-inputs-title">تنظیم سناریو</h2>
                <fieldset disabled data-drawdown-controls>
                    <legend class="drawdown-lab__sr">پارامترهای شبیه‌سازی</legend>
                    <label for="drawdown-capital">سرمایهٔ اولیه</label>
                    <div class="drawdown-lab__amount">
                        <input id="drawdown-capital" data-field="capital" type="text" inputmode="numeric" maxlength="18" value="<?php echo esc_attr($format($capital)); ?>" dir="ltr" aria-describedby="drawdown-capital-unit drawdown-error">
                        <span id="drawdown-capital-unit">تومان</span>
                    </div>
                    <p class="drawdown-lab__error" id="drawdown-error" role="status" hidden>مبلغ را به تومان و به‌صورت عدد صحیح بین ۱ و ۱ میلیارد وارد کنید.</p>

                    <div class="drawdown-lab__slider">
                        <label for="drawdown-losses">زیان‌های پیاپی</label>
                        <bdi data-readout="losses"><?php echo esc_html($format($losses)); ?></bdi>
                        <input id="drawdown-losses" data-field="losses" type="range" min="1" max="20" step="1" value="<?php echo (int) $losses; ?>" dir="ltr">
                    </div>

                    <?php foreach ($scenarios as $index => $scenario) : ?>
                        <div class="drawdown-lab__slider drawdown-lab__slider--<?php echo esc_attr($scenario['tone']); ?>">
                            <label for="drawdown-risk-<?php echo (int) $index; ?>">ریسک هر معامله در <?php echo esc_html($scenario['label']); ?></label>
                            <bdi data-readout="risk-<?php echo (int) $index; ?>"><?php echo esc_html($format($risks[$index], $index) . '٪'); ?></bdi>
                            <input id="drawdown-risk-<?php echo (int) $index; ?>" data-field="risk-<?php echo (int) $index; ?>" type="range" min="0.25" max="15" step="0.25" value="<?php echo esc_attr((string) $risks[$index]); ?>" dir="ltr">
                        </div>
                    <?php endforeach; ?>

                    <p class="drawdown-lab__preset-label">سناریوهای آماده</p>
                    <div class="drawdown-lab__presets">
                        <button type="button" data-preset="4,2,1" aria-pressed="false">۴ زیان</button>
                        <button type="button" data-preset="8,4,1.5" aria-pressed="true">۸ زیان</button>
                        <button type="button" data-preset="12,6,2" aria-pressed="false">۱۲ زیان</button>
                    </div>
                </fieldset>
                <noscript><p>برای تغییر ورودی‌ها، جاوااسکریپت را فعال کنید. نتیجهٔ مثال اولیه در پایین صفحه آمده است.</p></noscript>
            </section>

            <div class="drawdown-lab__results">
                <figure class="drawdown-lab__chart">
                    <figcaption>
                        <div>
                            <h2>مسیر سرمایه پس از هر زیان</h2>
                            <p>درصد باقی‌مانده از سرمایهٔ اولیه</p>
                        </div>
                        <div class="drawdown-lab__legend">
                            <?php foreach ($scenarios as $scenario) : ?>
                                <span class="drawdown-lab__swatch drawdown-lab__swatch--<?php echo esc_attr($scenario['tone']); ?>"><?php echo esc_html($scenario['label']); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </figcaption>
                    <canvas data-drawdown-chart aria-hidden="true" hidden></canvas>
                    <noscript><p>نتیجهٔ هر دو سناریو در جدول زیر نمودار آمده است.</p></noscript>
                </figure>

                <div class="drawdown-lab__comparison">
                    <?php foreach ($scenarios as $index => $scenario) :
                        $remaining = (1 - $risks[$index] / 100) ** $losses;
                        ?>
                        <section class="drawdown-lab__scenario drawdown-lab__scenario--<?php echo esc_attr($scenario['tone']); ?>" data-scenario>
                            <h3><?php echo esc_html($scenario['label']); ?></h3>
                            <dl>
                                <div><dt>سرمایهٔ باقی‌مانده</dt><dd><bdi data-result="balance"><?php echo esc_html($format($capital * $remaining)); ?></bdi> <small>تومان</small></dd></div>
                                <div><dt>افت سرمایه</dt><dd><bdi data-result="drawdown"><?php echo esc_html($format((1 - $remaining) * 100, 2) . '٪'); ?></bdi></dd></div>
                                <div><dt>بازده لازم برای جبران</dt><dd><bdi data-result="recovery"><?php echo esc_html($format((1 / $remaining - 1) * 100, 2) . '٪'); ?></bdi></dd></div>
                            </dl>
                        </section>
                    <?php endforeach; ?>
                </div>
                <p class="drawdown-lab__sr" role="status" data-drawdown-announcement></p>
            </div>
        </section>

        <section class="drawdown-lab__guide" aria-labelledby="drawdown-guide-title">
            <div class="drawdown-lab__explanation">
                <h2 id="drawdown-guide-title">چرا جبران افت سخت‌تر است؟</h2>
                <p>وقتی ۱۰۰ میلیون تومان سرمایه ۲۰٪ افت کند، ۸۰ میلیون تومان می‌ماند. برای جبران همان ۲۰ میلیون تومان، حالا باید روی سرمایهٔ باقی‌مانده ۲۵٪ بازده داشته باشید.</p>
                <p>در شبیه‌ساز، درصد ریسک در هر گام روی موجودی همان لحظه اعمال می‌شود. این مثال آموزشی زیان‌های پیاپی را مدل می‌کند و کارمزد، لغزش قیمت، واریز و برداشت را در نظر نمی‌گیرد.</p>
                <a href="https://www.cmegroup.com/education/courses/trade-and-risk-management/controlling-risk">مطالعهٔ بیشتر دربارهٔ افت و جبران در CME Group</a>
            </div>
            <aside class="drawdown-lab__recovery" aria-labelledby="drawdown-recovery-title">
                <h2 id="drawdown-recovery-title">از افت تا جبران</h2>
                <div><span>۱۰٪ افت</span><bdi>۱۱٫۱۱٪ بازده لازم</bdi></div>
                <div><span>۲۵٪ افت</span><bdi>۳۳٫۳۳٪ بازده لازم</bdi></div>
                <div><span>۵۰٪ افت</span><bdi>۱۰۰٪ بازده لازم</bdi></div>
            </aside>
        </section>
    </div>
</main>
<?php get_footer(); ?>
