<?php
defined('ABSPATH') || exit;
$topics = \Earnix\Support\Routing::topics();
?>
<div class="es-customer-body" data-es-standalone data-es-human-only>
    <div class="es-toolbar">
        <button type="button" class="es-primary" data-start hidden>گفتگو با پشتیبان</button>
        <?php if (!$account) : ?><button type="button" data-list-button hidden>گفتگوهای من</button><?php endif; ?>
    </div>
    <section class="es-login" data-login hidden>
        <p><?php echo esc_html(\Earnix\Support\Identity::LOGIN_REQUIRED); ?></p>
        <div class="es-toolbar">
            <?php if ($login_url === $register_url) : ?>
                <a class="es-primary" href="<?php echo esc_url($login_url); ?>">ورود یا ثبت‌نام با موبایل</a>
            <?php else : ?>
                <a class="es-primary" href="<?php echo esc_url($login_url); ?>">ورود به حساب</a>
                <a href="<?php echo esc_url($register_url); ?>">ثبت‌نام</a>
            <?php endif; ?>
        </div>
    </section>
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
        <label>موضوع درخواست
            <select name="topic" required>
                <option value="">یک موضوع انتخاب کنید</option>
                <?php foreach ($topics as $page => $label) : ?>
                    <option value="<?php echo esc_attr((string) $page); ?>"><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if (!$topics) : ?><p role="status">فهرست موضوع‌ها موقتاً در دسترس نیست.</p><?php endif; ?>
        <button type="submit" class="es-primary" <?php disabled(!$topics); ?>>ثبت و دریافت شمارهٔ پیگیری</button>
    </form>
</div>
