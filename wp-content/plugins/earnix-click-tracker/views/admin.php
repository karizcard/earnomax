<?php
namespace Earnix\ClickTracker;

defined('ABSPATH') || exit;

$periods = [
    'today' => ['امروز', 'نسبت به دیروز', 'clock'],
    'last7' => ['۷ روز اخیر', 'نسبت به ۷ روز قبل', 'calendar-alt'],
    'last30' => ['۳۰ روز اخیر', 'نسبت به ۳۰ روز قبل', 'chart-line'],
    'total' => ['کل کلیک‌ها', 'رشد مجموع در ۳۰ روز', 'chart-bar'],
];
?>
<main class="wrap" id="earnix-click-admin" dir="rtl" lang="fa">
    <?php settings_errors(); ?>
    <header class="ect-header">
        <div class="ect-heading">
            <span class="ect-heading-icon dashicons dashicons-chart-area" aria-hidden="true"></span>
            <div><p class="ect-brand">ارنومکس</p><h1>آمار کلیک‌ها</h1><p>بازدید از سایت مؤسسات مالی · ساعت تهران</p></div>
        </div>
        <div class="ect-actions">
            <button type="button" data-theme-toggle aria-pressed="false"><span class="ect-theme-icon" aria-hidden="true"></span><span data-theme-label>حالت تاریک</span></button>
            <button type="button" data-open-settings><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>تنظیمات</button>
            <button type="button" class="ect-primary" data-export disabled><span class="dashicons dashicons-download" aria-hidden="true"></span>خروجی اکسل</button>
        </div>
    </header>

    <form class="ect-panel ect-filters" data-filters>
        <label>از تاریخ شمسی<input name="from" type="text" maxlength="10" placeholder="۱۴۰۵/۰۹/۰۱"></label>
        <label>تا تاریخ شمسی<input name="to" type="text" maxlength="10" placeholder="۱۴۰۵/۰۹/۳۰"></label>
        <label>دسته<select name="category">
            <option value="">همه دسته‌ها</option>
            <?php foreach (Catalog::CATEGORIES as $key => $category) : ?>
                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($category); ?></option>
            <?php endforeach; ?>
        </select></label>
        <label>آیتم<select name="item"><option value="">همه مؤسسات</option></select></label>
        <label>نوع کاربر<select name="kind">
            <option value="">همه کاربران</option>
            <?php foreach (Query::KINDS as $key => $label) : ?>
                <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="ect-search">جست‌وجو<input name="search" type="search" maxlength="120" placeholder="نام، موبایل یا مؤسسه"></label>
        <div class="ect-actions">
            <button type="submit" class="ect-primary">اعمال فیلترها</button>
            <button type="reset">پاک‌کردن</button>
        </div>
    </form>
    <p class="ect-state" role="status" data-status>در حال بارگذاری گزارش…</p>
    <div data-report hidden>
        <section class="ect-cards" aria-label="شاخص‌های دوره‌ای">
            <?php foreach ($periods as $key => [$label, $comparison, $icon]) : ?>
                <article class="ect-panel ect-scorecard" data-period="<?php echo esc_attr($key); ?>">
                    <header><h2><?php echo esc_html($label); ?></h2><span class="ect-score-icon dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span></header>
                    <strong class="ect-metric" data-count="<?php echo esc_attr($key); ?>"></strong>
                    <div class="ect-comparison">
                        <span class="ect-change" data-change="<?php echo esc_attr($key); ?>"></span>
                        <span class="ect-muted"><?php echo esc_html($comparison); ?></span>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
        <p class="ect-muted ect-period-note">کارت‌های بالا بازهٔ ثابت خود را دارند. فیلتر تاریخ بر نمودارها و لاگ اعمال می‌شود.</p>

        <section class="ect-layout ect-main-charts" aria-label="روند و ترکیب کاربران">
            <article class="ect-panel">
                <header class="ect-section-head"><h2>روند کلیک‌ها</h2><span class="ect-period-chip" data-trend-caption></span></header>
                <div class="ect-chart ect-line"><canvas role="img" aria-label="نمودار روند کلیک‌ها" data-chart="trend"></canvas></div>
                <p class="ect-chart-empty" data-trend-empty hidden>در این بازه کلیکی ثبت نشده است.</p>
            </article>
            <article class="ect-panel">
                <header class="ect-section-head"><h2>سهم اعضا و غیراعضا</h2></header>
                <div class="ect-audience">
                    <div class="ect-chart ect-donut">
                        <canvas role="img" aria-label="نمودار سهم اعضا و غیراعضا" data-chart="audience"></canvas>
                        <div class="ect-donut-total"><b data-total></b><span>کلیک</span></div>
                    </div>
                    <ul class="ect-list" data-audience></ul>
                </div>
                <p class="ect-muted">یکتایی غیراعضا و ناشناس‌ها بر اساس نشست مرورگر و تقریبی است.</p>
            </article>
        </section>

        <section class="ect-layout ect-secondary-charts" aria-label="دسته‌ها و مؤسسات">
            <article class="ect-panel">
                <header class="ect-section-head"><h2>سهم دسته‌ها</h2></header>
                <div class="ect-chart ect-bar"><canvas role="img" aria-label="نمودار سهم شش دسته" data-chart="categories"></canvas></div>
                <ul class="ect-list" data-categories></ul>
            </article>
            <article class="ect-panel">
                <header class="ect-section-head"><h2>۱۰ مؤسسهٔ پرکلیک</h2><span class="ect-muted">کلیک</span></header>
                <ol class="ect-list" data-top></ol>
            </article>
        </section>

        <section class="ect-panel">
            <header class="ect-section-head"><h2 id="ect-log-title">لاگ کلیک‌ها</h2><span class="ect-muted">آخرین کلیک و تعداد هر کاربر برای هر مؤسسه</span></header>
            <p class="ect-state" data-log-status role="status" hidden></p>
            <div class="ect-table" data-log-table role="region" aria-labelledby="ect-log-title" tabindex="0">
                <table><thead><tr><th scope="col">نام</th><th scope="col">موبایل</th><th scope="col">نوع کاربر</th><th scope="col">دسته</th><th scope="col">آیتم</th><th scope="col">تاریخ شمسی</th><th scope="col">ساعت</th><th scope="col">تعداد کلیک</th><th scope="col">عملیات</th></tr></thead><tbody data-log></tbody></table>
            </div>
            <footer class="ect-pager" data-pager>
                <button type="button" data-next-page="-1">قبلی</button>
                <span data-page-label></span>
                <button type="button" data-next-page="1">بعدی</button>
            </footer>
        </section>
    </div>

    <dialog data-settings aria-labelledby="ect-settings-title">
        <header class="ect-section-head"><h2 id="ect-settings-title">تنظیمات فرم مهمان</h2><button type="button" data-close aria-label="بستن">×</button></header>
        <form action="options.php" method="post">
            <?php settings_fields('earnix-click-tracker'); ?>
            <label>حالت فرم <select name="earnix_click_mode">
                <option value="optional" <?php selected($mode, 'optional'); ?>>اختیاری</option>
                <option value="required" <?php selected($mode, 'required'); ?>>اجباری</option>
                <option value="off" <?php selected($mode, 'off'); ?>>خاموش</option>
            </select></label>
            <p class="ect-muted">خاموش کردن فرم، ثبت کلیک را فعال نگه می‌دارد.</p>
            <button type="submit" class="ect-primary">ذخیرهٔ تنظیمات</button>
        </form>
    </dialog>

    <dialog data-drawer class="ect-drawer" aria-labelledby="ect-drawer-title">
        <header class="ect-section-head"><h2 id="ect-drawer-title">خط زمانی کلیک‌ها</h2><button type="button" data-close aria-label="بستن">×</button></header>
        <p class="ect-muted" data-person></p>
        <p class="ect-muted">بازه و فیلترهای گزارش فعلی اعمال می‌شوند.</p>
        <button type="button" class="ect-primary" data-export-person><span class="dashicons dashicons-download" aria-hidden="true"></span>خروجی اکسل این کاربر</button>
        <p role="status" class="ect-state" data-timeline-status hidden></p>
        <ol class="ect-timeline" data-timeline></ol>
        <button type="button" data-more hidden>کلیک‌های قدیمی‌تر</button>
    </dialog>
</main>
