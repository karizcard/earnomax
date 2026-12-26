<?php
namespace Earnix\Support;

defined('ABSPATH') || exit;
?>
<main id="earnix-support-admin" class="wrap" dir="rtl" lang="fa">
    <header class="esa-hero">
        <div><p>ارنومکس</p><h1>پشتیبانی و تیکت‌ها</h1></div>
        <div class="esa-actions">
            <button type="button" data-presence aria-pressed="false">آفلاین · آنلاین شوید</button>
            <button type="button" data-theme aria-pressed="false">حالت تاریک</button>
            <button type="button" data-templates-open>پاسخ‌های آماده</button>
        </div>
    </header>
    <p class="esa-notice" data-queue-status role="status">در حال دریافت تیکت‌ها…</p>
    <section class="esa-metrics" aria-label="شاخص‌های پشتیبانی">
        <?php foreach (Store::STATUSES as $key => $label) : ?>
            <article class="esa-card" data-metric="<?php echo esc_attr($key); ?>">
                <h2><?php echo esc_html($label); ?></h2><strong data-count="<?php echo esc_attr($key); ?>">—</strong>
            </article>
        <?php endforeach; ?>
        <article class="esa-card" data-metric="average"><h2>میانگین زمان اولین پاسخ</h2><strong data-average>—</strong></article>
    </section>
    <section class="esa-card" aria-labelledby="esa-list-title">
        <header class="esa-head"><h2 id="esa-list-title">فهرست گفتگوها</h2><b data-unread>۰ خوانده‌نشده</b></header>
        <form class="esa-filters" data-filters>
            <label>جست‌وجو<input type="search" name="search" maxlength="120" placeholder="شماره، موضوع، نام یا موبایل"></label>
            <label>وضعیت<select name="status"><option value="">همه وضعیت‌ها</option>
                <?php foreach (Store::STATUSES as $key => $label) : ?>
                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>اولویت<select name="priority"><option value="">همه اولویت‌ها</option>
                <?php foreach (Store::PRIORITIES as $key => $label) : ?>
                    <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>مسئول<select name="assignee"><option value="">همه</option></select></label>
            <label>نوع گفتگو<select name="channel"><option value="">همه</option><option value="live">گفتگوی زنده</option><option value="ticket">تیکت</option></select></label>
            <div class="esa-actions"><button type="submit" class="es-primary">اعمال فیلترها</button><button type="reset">پاک‌کردن</button></div>
        </form>
        <p class="esa-notice" data-empty hidden>گفتگویی با این فیلترها پیدا نشد.</p>
        <div class="esa-table" data-table role="region" aria-labelledby="esa-list-title" tabindex="0" hidden>
            <table>
                <thead><tr>
                    <th scope="col">شماره</th><th scope="col">نام</th><th scope="col">موبایل</th><th scope="col">نوع کاربر</th><th scope="col">موضوع</th>
                    <th scope="col">وضعیت</th><th scope="col">اولویت</th><th scope="col">مسئول</th><th scope="col">تاریخ ایجاد</th><th scope="col">آخرین پیام</th><th scope="col">عملیات</th>
                </tr></thead>
                <tbody data-rows></tbody>
            </table>
        </div>
        <div class="esa-pager" data-pages hidden>
            <button type="button" data-prev>قبلی</button><span data-page></span><button type="button" data-next>بعدی</button>
        </div>
    </section>
    <dialog class="esa-ticket" data-ticket-dialog aria-labelledby="esa-ticket-title">
        <header class="esa-head"><h2 id="esa-ticket-title" data-ticket-title>گفتگو</h2><button type="button" data-close aria-label="بستن">×</button></header>
        <p data-ticket-meta></p>
        <p class="esa-notice" data-thread-status role="status" hidden></p>
        <div class="esa-detail">
            <section class="esa-card">
                <h3>خلاصهٔ مسئله</h3><p class="esa-summary" data-summary></p>
                <form data-ticket-settings class="esa-settings">
                    <label>وضعیت<select name="status">
                        <?php foreach (Store::STATUSES as $key => $label) : ?>
                            <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label>اولویت<select name="priority">
                        <?php foreach (Store::PRIORITIES as $key => $label) : ?>
                            <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label>ارجاع به<select name="assignee"></select></label>
                    <button class="es-primary" type="submit">ذخیرهٔ تغییرات</button>
                </form>
            </section>
            <section class="esa-card">
                <header class="esa-head"><h3>تاریخچهٔ گفتگو</h3><button data-older type="button" hidden>پیام‌های قدیمی‌تر</button></header>
                <div data-thread-messages role="log" aria-label="تاریخچهٔ گفتگو" class="esa-thread"></div>
                <form data-reply class="esa-reply">
                    <label>پاسخ آماده<select data-insert-template><option value="">انتخاب کنید</option></select></label>
                    <label>متن<textarea name="message" rows="3" maxlength="8000"></textarea></label>
                    <label>فایل پیوست<input name="files" type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf,text/plain"></label>
                    <div class="esa-actions">
                        <button type="submit" value="public" class="es-primary">ارسال پاسخ</button>
                        <button type="submit" value="internal">ثبت یادداشت داخلی</button>
                    </div>
                </form>
            </section>
        </div>
    </dialog>
    <dialog class="esa-templates" data-templates-dialog aria-labelledby="esa-templates-title">
        <header class="esa-head"><h2 id="esa-templates-title">پاسخ‌های آماده</h2><button type="button" data-close aria-label="بستن">×</button></header>
        <p class="esa-notice" data-template-status role="status" hidden></p>
        <ul data-templates></ul>
        <form data-template-form>
            <input name="template" type="hidden">
            <label>عنوان<input name="title" required maxlength="120"></label>
            <label>متن پاسخ<textarea name="message" rows="4" required maxlength="8000"></textarea></label>
            <div class="esa-actions"><button type="submit" class="es-primary">ذخیره</button><button type="reset">پاسخ تازه</button></div>
        </form>
    </dialog>
</main>
