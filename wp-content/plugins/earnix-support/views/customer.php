<?php
defined('ABSPATH') || exit;
?>
<div class="es-customer-body" data-es-standalone data-es-human-only>
    <div class="es-toolbar">
        <button type="button" class="es-primary" data-start>گفتگو با پشتیبان</button>
        <?php if (!$account) : ?><button type="button" data-list-button>گفتگوهای من</button><?php endif; ?>
    </div>
    <p class="es-status" data-status role="status" hidden></p>
    <section class="es-customer-list" data-list-panel <?php if (!$account) echo 'hidden'; ?> aria-label="گفتگوهای من">
        <ul data-list></ul>
        <div class="es-toolbar" data-list-pages hidden>
            <button type="button" data-prev>قبلی</button>
            <span data-page></span>
            <button type="button" data-next>بعدی</button>
        </div>
    </section>
    <section class="es-customer-thread" data-thread hidden aria-label="پیام‌های پشتیبانی">
        <div class="es-toolbar">
            <b data-number></b>
            <button type="button" data-older hidden>پیام‌های قدیمی‌تر</button>
        </div>
        <div class="es-messages" data-messages role="log" aria-label="پیام‌های گفتگو"></div>
        <form data-compose class="es-compose">
            <label>پیام شما<textarea name="message" maxlength="4000" rows="2"></textarea></label>
            <div class="es-toolbar">
                <label class="es-file-label">پیوست <input name="files" type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf,text/plain"></label>
                <button type="submit" class="es-primary">ارسال</button>
            </div>
        </form>
    </section>
    <form data-profile class="es-profile" hidden>
        <p>برای پیگیری پاسخ پشتیبان، نام و شمارهٔ موبایل را وارد کنید.</p>
        <label>نام و نام خانوادگی<input name="name" autocomplete="name" maxlength="120" required></label>
        <label>شماره موبایل<input name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="22" required></label>
        <button type="submit" class="es-primary">ثبت و دریافت شمارهٔ پیگیری</button>
    </form>
</div>
