<?php
defined('ABSPATH') || exit;
$planning = Earnix_Local_OTP::screen() === Earnix_Account::FINANCIAL_PLANNING;
$heading = 'کد تأیید را وارد کنید';
if ($phone === '') {
    $heading = $planning ? 'ورود یا ثبت‌نام' : 'ورود به حساب';
}
?>
<div class="ex-auth-card">
    <h1><?php echo esc_html($heading); ?></h1>
    <?php if ($otp_enabled && $phone === '') : ?>
        <p class="ex-auth-sub">برای ورود، شماره موبایل خود را وارد کنید.</p>
    <?php elseif ($phone !== '') : ?>
        <p class="ex-auth-sub">شماره موبایل <strong dir="ltr"><?php echo esc_html($phone); ?></strong></p>
    <?php endif; ?>
    <?php Earnix_Login::method_links($action, false); ?>
    <p class="ex-notice ex-notice--warning" id="earnix-otp-notice">
        <?php if (!$otp_enabled) : ?>
            ورود با کد یک‌بارمصرف در این نسخه فعال نیست. می‌توانید با نام کاربری و رمز عبور وارد شوید.
        <?php else : ?>
            <?php echo $phone === '' ? 'ورود آزمایشی محلی است و پیامکی ارسال نمی‌شود.' : 'هر کد ۶ رقمی برای ورود به حساب آزمایشی پذیرفته می‌شود.'; ?>
        <?php endif; ?>
    </p>
    <form class="ex-form" id="earnix-otp-form" method="post" action="<?php echo esc_url($action); ?>" aria-label="ورود با کد یک‌بارمصرف">
        <?php if ($otp_enabled) wp_nonce_field('earnix_local_otp'); ?>
        <?php if ($phone === '') : ?>
            <div class="ex-field" id="earnix-phone-step">
                <label class="ex-label" for="earnix-phone">شماره موبایل</label>
                <input class="ex-input ex-input--ltr" id="earnix-phone" name="phone" type="tel" inputmode="tel"
                    autocomplete="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹" dir="ltr"<?php if ($otp_enabled) : ?> aria-describedby="earnix-otp-error" required<?php else : ?> aria-describedby="earnix-otp-notice" disabled<?php endif; ?>>
            </div>
            <button class="ex-btn ex-btn--primary ex-btn--block" name="earnix_otp_step" value="phone" type="submit"<?php disabled(!$otp_enabled); ?>>دریافت کد تأیید</button>
        <?php else : ?>
            <div class="ex-field" id="earnix-code-step">
                <label class="ex-label" for="earnix-code">کد تأیید</label>
                <input class="ex-input ex-input--ltr" id="earnix-code" name="code" type="text" inputmode="numeric"
                    autocomplete="one-time-code" maxlength="6" placeholder="کد ۶ رقمی" dir="ltr"
                    aria-describedby="earnix-otp-error" required autofocus>
            </div>
            <button class="ex-btn ex-btn--primary ex-btn--block" name="earnix_otp_step" value="code" type="submit">تأیید و ورود</button>
            <button class="ex-link" id="earnix-edit-phone" name="earnix_otp_step" value="edit" type="submit" formnovalidate>ویرایش شماره موبایل</button>
        <?php endif; ?>
        <p class="ex-error-msg" id="earnix-otp-error" <?php if ($error !== '') echo 'role="alert"'; ?>><?php echo esc_html($error); ?></p>
    </form>
    <?php if (!$planning) : ?>
        <p class="ex-auth-alt">حساب کاربری ندارید؟ <a class="ex-link" href="<?php echo esc_url(home_url('/register/')); ?>">ثبت‌نام کنید</a></p>
    <?php endif; ?>
</div>
