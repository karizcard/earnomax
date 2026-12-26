<?php
defined('ABSPATH') || exit;

$checks = [
    ['pressure', 'برای واریز یا تصمیم‌گیری عجله ایجاد می‌کنند.'],
    ['guarantee', 'سود ثابت یا بدون ریسک وعده می‌دهند.'],
    ['credential', 'رمز، کد یک‌بارمصرف یا عبارت بازیابی می‌خواهند.'],
    ['withdrawal', 'برای آزادکردن برداشت، پرداخت جداگانه می‌خواهند.'],
    ['identity', 'نام و دامنه با اطلاعات مرجع رسمی نمی‌خواند.'],
];
?>
<header class="alert-mast">
    <div><p class="editorial-kicker">راهنمای ایمنی مالی</p><h1>هشدار کلاهبرداری</h1><p>قبل از کلیک، واریز یا ارسال اطلاعات، پیام و پیشنهاد مشکوک را از روی نشانه‌های قابل بررسی بسنجید.</p></div>
    <div class="alert-mast__triage"><strong>اگر اطلاعات یا پول فرستاده‌اید</strong><p>از مسیر رسمی با بانک، صرافی یا ارائه‌دهندهٔ حساب تماس بگیرید. رسید و پیام‌ها را نگه دارید و پرداخت دیگری انجام ندهید.</p><a href="#alert-next">دیدن مسیر پیگیری</a></div>
</header>

<section class="alert-workbench" data-alert-check aria-labelledby="alert-check-title">
    <div><h2 id="alert-check-title">در پیام چه دیدید؟</h2><p>موردهایی را که در پیشنهاد یا گفت‌وگو دیدید انتخاب کنید. این فرم ورودی متنی ندارد.</p>
        <fieldset><legend class="editorial-sr">نشانه‌های مشکوک</legend>
            <?php foreach ($checks as [$key, $text]) : ?><label><input type="checkbox" value="<?php echo esc_attr($key); ?>" disabled><span><?php echo esc_html($text); ?></span></label><?php endforeach; ?>
        </fieldset>
    </div>
    <aside class="alert-workbench__result" aria-live="polite"><p>اقدام بعدی</p><h3 data-alert-title>از کانال مستقل بررسی کنید</h3><p data-alert-text>نام مؤسسه، دامنه و شمارهٔ تماس را از وب‌سایت رسمی یا سامانهٔ نهاد ناظر پیدا کنید.</p><a href="<?php echo esc_url(earnix_editorial_url('regulators')); ?>">استعلام از مراجع رسمی</a></aside>
</section>

<section class="alert-actions" id="alert-next" aria-labelledby="alert-next-title">
    <h2 id="alert-next-title">برای پیگیری چه چیزی لازم است؟</h2>
    <ol><li><strong>ارتباط را از مسیر رسمی ادامه دهید.</strong> شماره یا لینک ارسال‌شده در همان پیام را مبنا قرار ندهید.</li><li><strong>مدرک را نگه دارید.</strong> زمان، نشانی سایت، رسید و متن پیام را یک‌جا ثبت کنید.</li><li><strong>اطلاعات خصوصی را بپوشانید.</strong> پیش از اشتراک تصویر، شماره حساب، توکن ورود و شناسهٔ شخصی را حذف کنید.</li></ol>
    <div><a href="<?php echo esc_url(earnix_editorial_url('contact')); ?>">گزارش برای بررسی تحریریهٔ ارنومکس</a> <a href="https://consumer.ftc.gov/articles/investment-scams">راهنمای تشخیص پیشنهاد جعلی</a></div>
</section>

<?php earnix_editorial_posts('scam-alerts', 'هشدارهای منتشرشدهٔ ارنومکس'); ?>
<?php
if (class_exists('\Elementor\Plugin')) {
    $existing = \Elementor\Plugin::$instance->frontend->get_builder_content(get_queried_object_id(), true);
    if ($existing) : ?>
        <section class="alert-existing" aria-label="راهنمای امنیت و پرسش‌های متداول ارنومکس">
            <?php echo preg_replace('/<(\/?)h1\b/i', '<$1h2', $existing); // Elementor-rendered page content. ?>
        </section>
    <?php endif;
}
