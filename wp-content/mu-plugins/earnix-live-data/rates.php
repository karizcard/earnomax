<?php
defined('ABSPATH') || exit;

$policies = [
    ['USD', 'فدرال رزرو', 'بازهٔ هدف وجوه فدرال', '۳٫۷۵ تا ۴٫۰۰٪', '2026-10-29', 'بازار باز فدرال رزرو برای هدایت نرخ کوتاه‌مدت، بازهٔ هدف تعیین می‌کند.', 'https://www.federalreserve.gov/economy-at-a-glance-policy-rate.htm'],
    ['EUR', 'بانک مرکزی اروپا', 'نرخ سپردهٔ شبانه', '۲٫۵۰٪', '2026-09-16', 'نرخ تسهیلات سپرده با نرخ بازتأمین مالی و نرخ وام‌دهی نهایی تفاوت دارد.', 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/key_ecb_interest_rates/html/index.en.html'],
    ['GBP', 'بانک انگلستان', 'نرخ سیاستی Bank Rate', '۴٫۰۰٪', '2026-11-05', 'کمیتهٔ سیاست پولی نرخ Bank Rate را در تصمیم‌های دوره‌ای اعلام می‌کند.', 'https://www.bankofengland.co.uk/monetary-policy/the-interest-rate-bank-rate'],
];
?>
<header class="policy-mast"><p>اتاق سیاست پولی</p><h1>نرخ بهرهٔ بانک‌های مرکزی</h1><p>سه تصمیم ثبت‌شده با تعریف و تاریخ. برای عدد جاری، مرجع رسمی هر بانک را باز کنید.</p></header>

<section class="policy-sheets" aria-label="تصمیم‌های ثبت‌شدهٔ بانک‌های مرکزی">
    <?php foreach ($policies as [$code, $name, $type, $rate, $date, $note, $href]) : ?>
        <article><div><bdi><?php echo esc_html($code); ?></bdi><time dir="rtl" datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html(earnix_solar_date($date)); ?></time></div>
            <h2><?php echo esc_html($name); ?></h2><p><?php echo esc_html($type); ?></p><strong><?php echo esc_html($rate); ?></strong><p><?php echo esc_html($note); ?></p><a href="<?php echo esc_url($href); ?>">آخرین تصمیم در مرجع رسمی</a>
        </article>
    <?php endforeach; ?>
</section>

<section class="policy-lab" data-receipt="bps" aria-labelledby="policy-lab-title">
    <div><h2 id="policy-lab-title">چند واحد پایه تغییر کرده؟</h2><p>افزایش از ۳٫۷۵٪ به ۴٪ یعنی ۲۵ واحد پایه. هر ۱۰۰ واحد پایه یک واحد درصد است.</p></div>
    <div class="policy-lab__inputs"><label>نرخ قبلی (٪)<input type="text" inputmode="decimal" dir="ltr" value="3.75" data-input="previous" disabled></label><label>نرخ جدید (٪)<input type="text" inputmode="decimal" dir="ltr" value="4" data-input="next" disabled></label></div>
    <div class="policy-lab__result"><output data-out="result" role="status">+۲۵ bps</output><p data-out="note">اختلاف نرخ جدید و قبلی</p></div>
</section>
<?php earnix_live_sources([['جلسات بعدی و منابع رسمی تقویم', earnix_live_url('economic-calendar')], ['تعریف نرخ مؤثر وجوه فدرال', 'https://www.federalreserve.gov/releases/h15/']]); ?>
