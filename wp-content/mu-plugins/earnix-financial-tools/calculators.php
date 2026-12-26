<?php

defined('ABSPATH') || exit;

$pip_options = ['0.0001' => '۰٫۰۰۰۱ · بیشتر جفت‌ارزها', '0.01' => '۰٫۰۱ · جفت‌های ین', 'custom' => 'اندازهٔ سفارشی'];
$contract = ['contract', 'تعداد واحد در یک لات', '100000', null, 'مطابق مشخصات قرارداد نماد'];
$lots = ['lots', 'حجم به لات', '0.1'];
$conversion = ['conversion', 'نرخ تبدیل به ارز حساب', '1', null, 'ارزش یک واحد ارز مظنه به ارز حساب. اگر یکسان‌اند، ۱.'];
$pip_fields = [['pip', 'اندازهٔ پیپ', '0.0001', $pip_options], ['customPip', 'اندازهٔ پیپ سفارشی', '0.001']];

switch ($tool['kind']) {
    case 'spread':
        earnix_tools_calc('spread', 'هزینهٔ اسپرد و کمیسیون', 'نمونهٔ اولیه برای EUR/USD با حساب دلاری است.', [
            ['bid', 'قیمت فروش (Bid)', '1.08500'], ['ask', 'قیمت خرید (Ask)', '1.08512'],
            $lots, $contract, ...$pip_fields, $conversion, ['commission', 'کمیسیون رفت‌وبرگشت به ارز حساب', '0.70'],
        ], [['total', 'جمع هزینه به ارز حساب', '۱٫۹۰'], ['pips', 'اسپرد به پیپ', '۱٫۲'], ['cost', 'هزینهٔ اسپرد بدون کمیسیون', '۱٫۲۰'], ['difference', 'اختلاف قیمت Ask و Bid', '۰٫۰۰۰۱۲']],
        'هزینهٔ نمایش‌داده‌شده برآوردی برای یک اسپرد و کمیسیون واردشده است.');
        break;

    case 'leverage':
        earnix_tools_calc('leverage', 'مارجین و فشار روی وجه آزاد', 'همهٔ نتایج پولی با واحد ارز حساب محاسبه می‌شوند.', [
            $lots, $contract, ['price', 'قیمت هر واحد نماد', '1.085'], $conversion,
            ['ratio', 'ضریب اهرم', '30', null, 'برای اهرم ۱:۳۰ عدد ۳۰ را وارد کنید.'], ['capital', 'وجه آزاد فعلی', '1000'],
            ['move', 'حرکت فرضی نامطلوب قیمت (٪)', '1'],
        ], [['margin', 'مارجین تقریبی', '۳۶۱٫۶۷'], ['exposure', 'ارزش موقعیت', '۱۰٬۸۵۰٫۰۰'], ['usage', 'سهم از وجه آزاد', '۳۶٫۱۷٪'], ['loss', 'زیان فرضی حرکت قیمت', '۱۰۸٫۵۰']],
        'مدل خطی است. مارجین پلکانی، سواپ و قوانین ویژهٔ نماد در نتیجه لحاظ نمی‌شوند.');
        break;

    case 'convert':
        $currencies = ['USD' => 'دلار آمریکا · USD', 'EUR' => 'یورو · EUR', 'IRT' => 'تومان · IRT', 'GBP' => 'پوند انگلیس · GBP', 'JPY' => 'ین ژاپن · JPY', 'CHF' => 'فرانک سوئیس · CHF', 'CAD' => 'دلار کانادا · CAD', 'AUD' => 'دلار استرالیا · AUD', 'TRY' => 'لیر ترکیه · TRY', 'CNY' => 'یوان چین · CNY'];
        earnix_tools_calc('convert', 'تبدیل ارز با نرخ مرجع یا دستی', 'مبلغ و جهت تبدیل را انتخاب کنید. حالت دستی برای وارد کردن نرخ پیشنهادی صرافی است.', [
            ['amount', 'مبلغ مبدأ', '100'], ['mode', 'نوع نرخ', 'market', ['market' => 'از منابع مرجع', 'manual' => 'نرخ دستی']],
            ['from', 'ارز مبدأ', 'USD', $currencies], ['to', 'ارز مقصد', 'IRT', $currencies],
            ['manualRate', 'نرخ دستی برای یک واحد مبدأ', '', null, 'مثلاً نرخ دلار به تومان را به‌صورت تومان برای هر دلار وارد کنید.'],
        ], [['converted', 'مبلغ معادل', '—'], ['rate', 'نرخ هر واحد مبدأ', '—'], ['reverse', 'نرخ معکوس', '—']],
        'نرخ‌ها جنبهٔ مرجع دارند. کارمزد و نرخ اجرای صرافی را جداگانه بررسی کنید.', ['url' => rest_url('earnix/v1/currency-rates')]);
        break;

    case 'trade':
        ?>
        <nav class="earnix-tools__subnav" aria-label="انتخاب ماشین حساب معاملاتی">
            <a href="#calc-position">حجم بر اساس ریسک</a><a href="#calc-pip">ارزش پیپ</a><a href="#calc-pnl">سود و زیان</a>
        </nav>
        <?php
        earnix_tools_calc('position', 'حجم معامله بر اساس ریسک', 'بودجهٔ ریسک را با فاصلهٔ تا حد ضرر و ارزش پیپ یک لات مقایسه کنید.', [
            ['equity', 'ارزش فعلی حساب', '1000'], ['risk', 'سهم ریسک از حساب (٪)', '1'], ['stop', 'فاصلهٔ حد ضرر به پیپ', '25'],
            ['pipValue', 'ارزش یک پیپ در یک لات به ارز حساب', '10'], ['lotStep', 'گام مجاز حجم به لات', '0.01'],
        ], [['size', 'حجم پس از گرد کردن به پایین', '۰٫۰۴ لات'], ['budget', 'بودجهٔ ریسک', '۱۰٫۰۰'], ['planned', 'ریسک اسمی حجم محاسبه‌شده', '۱۰٫۰۰']],
        'کمترین حجم قابل سفارش را با مشخصات حساب و نماد تطبیق دهید.');
        earnix_tools_calc('pip', 'ارزش هر پیپ', 'مقدار پولی یک پیپ را در حجم مشخص محاسبه کنید.', [$lots, $contract, ...$pip_fields, $conversion],
        [['value', 'ارزش پیپ به ارز حساب', '۱٫۰۰'], ['units', 'تعداد واحدهای معامله', '۱۰٬۰۰۰']]);
        earnix_tools_calc('pnl', 'سود یا زیان معامله', 'قیمت‌های ورود و خروج را با جهت معامله و هزینه‌های خارج از قیمت وارد کنید.', [
            ['side', 'جهت موقعیت', 'long', ['long' => 'خرید (Long)', 'short' => 'فروش (Short)']],
            ['entry', 'قیمت ورود', '1.085'], ['exit', 'قیمت خروج', '1.088'], $lots, $contract, $conversion, ['fee', 'کل هزینه‌های خارج از قیمت به ارز حساب', '1'],
        ], [['net', 'سود یا زیان خالص', '۲۹٫۰۰'], ['gross', 'سود یا زیان ناخالص', '۳۰٫۰۰'], ['cost', 'هزینهٔ واردشده', '۱٫۰۰']],
        'فرمول برای قراردادهای خطی است و از قیمت‌های واردشده استفاده می‌کند.');
        break;

    case 'exchange':
        earnix_tools_calc('exchange', 'مقایسهٔ دو پیشنهاد خرید یا فروش', 'برای هردو صرافی، قیمت هر واحد و هزینهٔ ثابت را به تومان وارد کنید.', [
            ['side', 'نوع سفارش', 'buy', ['buy' => 'خرید از صرافی', 'sell' => 'فروش به صرافی']], ['amount', 'تعداد واحد دارایی', '100'],
            ['priceA', 'قیمت هر واحد در صرافی اول', '100'], ['priceB', 'قیمت هر واحد در صرافی دوم', '101'],
            ['percentA', 'کارمزد صرافی اول (٪)', '1'], ['percentB', 'کارمزد صرافی دوم (٪)', '0'],
            ['fixedA', 'هزینهٔ ثابت صرافی اول', '0'], ['fixedB', 'هزینهٔ ثابت صرافی دوم', '0'],
        ], [['difference', 'اختلاف مبلغ نهایی', '۰ تومان'], ['netA', 'مبلغ نهایی در صرافی اول', '۱۰٬۱۰۰ تومان'], ['netB', 'مبلغ نهایی در صرافی دوم', '۱۰٬۱۰۰ تومان']],
        'ورودی‌های اولیه برای نمایش روش محاسبه‌اند.');
        earnix_tools_source_links([
            ['فهرست صرافی‌های ارنومکس', 'مشخصات و امکانات صرافی‌ها', earnix_tools_url('crypto-exchanges')],
        ]);
        break;

    case 'policy':
        $policy = [
            ['فدرال رزرو · FOMC', 'بازهٔ هدف وجوه فدرال', '۳٫۷۵ تا ۴٫۰۰٪', '2026-10-29', 'https://www.federalreserve.gov/economy-at-a-glance-policy-rate.htm'],
            ['بانک مرکزی اروپا · ECB', 'نرخ سپردهٔ شبانه', '۲٫۵۰٪', '2026-09-16', 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/key_ecb_interest_rates/html/index.en.html'],
            ['بانک انگلستان · BoE', 'نرخ سیاستی Bank Rate', '۴٫۰۰٪', '2026-11-05', 'https://www.bankofengland.co.uk/monetary-policy/the-interest-rate-bank-rate'],
        ];
        ?>
        <h2>تصمیم‌های سیاستی ثبت‌شده</h2>
        <p class="earnix-tools__section-note">هر عدد مربوط به تاریخ درج‌شده است. نرخ جاری را در صفحهٔ رسمی ببینید.</p>
        <div class="earnix-tools__stat-grid">
            <?php foreach ($policy as [$label, $type, $rate, $date, $href]) : ?>
                <article><h3><?php echo esc_html($label); ?></h3><p><?php echo esc_html($type); ?></p><strong><?php echo esc_html($rate); ?></strong><time dir="rtl" datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html(earnix_solar_date($date)); ?></time><a href="<?php echo esc_url($href); ?>">آخرین نرخ در مرجع رسمی</a></article>
            <?php endforeach; ?>
        </div>
        <?php
        earnix_tools_calc('basis', 'تبدیل تغییر نرخ به واحد پایه', 'نرخ قبل و بعد را بر حسب درصد وارد کنید.', [
            ['previous', 'نرخ قبلی (٪)', '3.75'], ['next', 'نرخ جدید (٪)', '4'],
        ], [['bps', 'تغییر به واحد پایه', '+۲۵ bps'], ['points', 'تغییر به واحد درصد', '+۰٫۲۵']], 'هر ۱۰۰ واحد پایه برابر یک واحد درصد است.');
        break;

    case 'calendar':
        $events = [
            ['2026-12-09', 'تصمیم فدرال رزرو', 'FOMC', 'https://www.federalreserve.gov/monetarypolicy/fomccalendars.htm'],
            ['2026-12-17', 'تصمیم بانک مرکزی اروپا', 'ECB', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
            ['2026-12-17', 'تصمیم بانک انگلستان', 'BoE', 'https://www.bankofengland.co.uk/monetary-policy/upcoming-mpc-dates'],
            ['2027-02-04', 'جلسهٔ سیاست پولی بانک مرکزی اروپا', 'ECB', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
            ['2027-03-18', 'جلسهٔ سیاست پولی بانک مرکزی اروپا', 'ECB', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
        ];
        $today = wp_date('Y-m-d', null, new DateTimeZone('Asia/Tehran'));
        $upcoming = array_filter($events, static fn(array $event): bool => $event[0] >= $today);
        ?>
        <div class="earnix-tools__events">
            <h2>جلسات منتخب آینده</h2>
            <p>تاریخ‌ها از برنامه‌های رسمی انتخاب شده‌اند. زمان بیانیه و تغییر برنامه را در مرجع هر رویداد بررسی کنید.</p>
            <?php if ($upcoming) : ?>
                <ul>
                    <?php foreach ($upcoming as [$date, $label, $market, $href]) : ?>
                        <li><time datetime="<?php echo esc_attr($date); ?>" dir="rtl"><?php echo esc_html(earnix_solar_date($date)); ?></time><strong><?php echo esc_html($label); ?></strong><a href="<?php echo esc_url($href); ?>">برنامهٔ رسمی <?php echo esc_html($market); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?><p>تاریخ‌های بعدی را در تقویم‌های رسمی پایین صفحه بررسی کنید.</p><?php endif; ?>
        </div>
        <?php
        earnix_tools_source_links([
            ['آمار کار آمریکا · BLS', 'زمان انتشار داده‌های تورم و اشتغال', 'https://www.bls.gov/schedule/'],
            ['جلسات فدرال رزرو', 'بیانیه‌ها، نشست‌ها و صورت‌جلسه‌ها', 'https://www.federalreserve.gov/monetarypolicy/fomccalendars.htm'],
            ['جلسات بانک مرکزی اروپا', 'زمان‌بندی تصمیم‌ها و نشست خبری', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'],
        ]);
        earnix_tools_calc('calendar', 'تبدیل زمان خبر به وقت تهران', 'تاریخ شمسی کامل و ساعت رسمی معادل UTC را وارد کنید.', [
            ['utc', 'تاریخ شمسی و ساعت UTC', '', 'solar-datetime'],
        ], [['tehran', 'زمان تهران', '—'], ['newYork', 'زمان نیویورک', '—']], 'تبدیل برای همان تاریخ و با منطقهٔ زمانی رسمی هر شهر انجام می‌شود.');
        break;
}
