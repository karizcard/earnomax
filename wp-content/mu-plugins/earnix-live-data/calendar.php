<?php
defined('ABSPATH') || exit;

$topics = ['employment' => 'اشتغال', 'inflation' => 'تورم', 'policy' => 'سیاست پولی'];
$events = earnix_live_upcoming(earnix_live_events());
$calendar_zone = Earnix_Account_Settings::calendar_zone(get_current_user_id());
$display_timezone = new DateTimeZone($calendar_zone);
?>
<header class="calendar-mast"><p>صدای بعدی بازار چه زمانی است؟</p><h1>تقویم اقتصادی</h1><p>رویدادهای منتخب با لینک برنامهٔ رسمی. برای رویدادی که ساعت رسمی دارد، تبدیل زمان به تهران نمایش داده می‌شود.</p></header>

<div class="calendar-layout" data-calendar>
    <aside class="calendar-sidebar">
        <h2>فیلتر خط زمانی</h2>
        <div data-calendar-filters hidden>
            <label>موضوع<select data-calendar-topic><option value="all">همهٔ رویدادها</option><?php foreach ($topics as $key => $label) : ?><option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
            <label>ساعت نمایش<select data-calendar-zone><?php foreach (Earnix_Account_Settings::calendar_zones() as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected($calendar_zone, $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
        </div>
        <p>برای جلسه‌های بدون ساعت، فایل تقویم به‌صورت رویداد تمام‌روز ثبت می‌شود.</p>
        <h3>تبدیل ساعت دلخواه</h3><label data-clock-label hidden>تاریخ شمسی و ساعت UTC<input type="text" dir="ltr" placeholder="۱۴۰۵/۰۹/۲۲ ۱۵:۳۰" data-clock></label><p data-clock-result role="status">زمان تهران و نیویورک را برای تاریخ انتخابی مقایسه کنید.</p>
    </aside>
    <section class="calendar-timeline" aria-labelledby="calendar-list-title">
        <div class="live-data-head"><h2 id="calendar-list-title">رویدادهای پیش‌رو</h2><p data-calendar-count role="status"><?php echo (int) count($events); ?> رویداد منتخب</p></div>
        <?php if (!$events) : ?><p>برنامه‌های جدید را از تقویم‌های رسمی پایین صفحه بررسی کنید.</p><?php endif; ?>
        <ol>
            <?php foreach ($events as [$id, $date, $utc, $topic, $country, $title, $note, $href]) : ?>
                <?php
                $date_time = $date . ($utc !== '' ? 'T' . $utc . ':00Z' : '');
                $event_time = $utc !== '' ? strtotime($date_time) : null;
                ?>
                <li data-calendar-event="<?php echo esc_attr($topic); ?>" data-calendar-id="<?php echo esc_attr($id); ?>">
                    <time datetime="<?php echo esc_attr($date_time); ?>"><bdi data-event-date><?php echo esc_html($event_time === null ? earnix_solar_date($date) : earnix_solar_timestamp($event_time, $display_timezone)); ?></bdi><?php if ($event_time !== null) : ?> <span data-event-time><?php echo esc_html(Earnix_Goal_Calendar::digits(wp_date('H:i', $event_time, $display_timezone))); ?></span><?php endif; ?></time>
                    <div><p class="calendar-timeline__type"><?php echo esc_html($country . ' · ' . $topics[$topic]); ?></p><h3 data-event-title><?php echo esc_html($title); ?></h3><p><?php echo esc_html($note); ?></p><a data-event-source href="<?php echo esc_url($href); ?>">برنامهٔ رسمی</a> <button type="button" data-event-download hidden>افزودن به تقویم</button></div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>
</div>

<section class="calendar-guide"><h2>برای خواندن خبر آماده شوید</h2><p>عدد قبلی، مقدار مورد انتظار و انتشار واقعی را جدا ببینید. بازبینی دادهٔ قبلی یا تغییر ساعت انتشار ممکن است نتیجهٔ مقایسه را عوض کند. ساعت نهایی را پیش از رویداد از مرجع بررسی کنید.</p></section>
<?php earnix_live_sources([['تقویم آمار کار آمریکا', 'https://www.bls.gov/schedule/'], ['برنامهٔ فدرال رزرو', 'https://www.federalreserve.gov/monetarypolicy/fomccalendars.htm'], ['برنامهٔ بانک مرکزی اروپا', 'https://www.ecb.europa.eu/press/calendars/mgcgc/html/index.en.html'], ['برنامهٔ بانک انگلستان', 'https://www.bankofengland.co.uk/monetary-policy/upcoming-mpc-dates']]); ?>
