<?php defined('ABSPATH') || exit; ?>
<div class="ex-auth-card" data-recovery-seconds="<?php echo esc_attr($recovery['remaining']); ?>">
    <h1>بازیابی رمز عبور</h1>
    <p>کد ۶ رقمی به شمارهٔ موبایل تأییدشدهٔ حساب پیامک می‌شود و دو دقیقه اعتبار دارد.</p>
    <?php if ($recovery['notice'] !== '') : ?>
        <p role="status"><?php echo esc_html($recovery['notice']); ?></p>
    <?php endif; ?>
    <?php if ($recovery['error'] !== '') : ?>
        <p class="ex-error-msg" role="alert"><?php echo esc_html($recovery['error']); ?></p>
    <?php endif; ?>
    <form class="ex-form" method="post" action="<?php echo esc_url(Earnix_Passwords::recovery_url()); ?>">
        <?php wp_nonce_field('earnix_password_recovery'); ?>
        <div class="ex-field">
            <label class="ex-label" for="earnix-recovery-request">نام کاربری یا ایمیل</label>
            <input class="ex-input" id="earnix-recovery-request" name="recovery_login" type="text" autocomplete="username" maxlength="254"
                value="<?php echo esc_attr($recovery['login']); ?>" required>
        </div>
        <button class="ex-btn ex-btn--primary ex-btn--block" name="recovery_action" value="request" type="submit"
            data-recovery-send<?php disabled(!Earnix_Recovery_SMS::configured()); ?>>ارسال کد پیامکی</button>
    </form>
    <p data-recovery-timer dir="rtl" hidden>اعتبار کد: <span dir="ltr"></span></p>
    <p data-recovery-expired role="status" hidden>زمان وارد کردن کد به پایان رسید. می‌توانید کد تازه بگیرید.</p>

    <details class="ex-auth-alt"<?php if ($recovery['notice'] !== '' || $recovery['error'] !== '' || $recovery['remaining'] > 0) echo ' open'; ?>>
        <summary>کد بازیابی را دارم</summary>
        <form class="ex-form" method="post" action="<?php echo esc_url(Earnix_Passwords::recovery_url()); ?>">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('earnix_password_recovery')); ?>">
            <div class="ex-field">
                <label class="ex-label" for="earnix-recovery-account">نام کاربری یا ایمیل</label>
                <input class="ex-input" id="earnix-recovery-account" name="recovery_login" type="text" autocomplete="username" maxlength="254"
                    value="<?php echo esc_attr($recovery['login']); ?>" required>
            </div>
            <div class="ex-field">
                <label class="ex-label" for="earnix-recovery-code">کد یک‌بارمصرف پیامک</label>
                <input class="ex-input ex-input--ltr" id="earnix-recovery-code" name="recovery_code" type="text" autocomplete="one-time-code" inputmode="numeric" dir="ltr"
                    pattern="[0-9۰-۹٠-٩]{6}" maxlength="6" required>
            </div>
            <div class="ex-field">
                <label class="ex-label" for="earnix-recovery-new">رمز عبور جدید</label>
                <input class="ex-input" id="earnix-recovery-new" name="new_password" type="password" autocomplete="new-password" minlength="<?php echo esc_attr(Earnix_Passwords::RECOVERY_MIN_LENGTH); ?>" maxlength="256" required>
            </div>
            <div class="ex-field">
                <label class="ex-label" for="earnix-recovery-confirm">تکرار رمز جدید</label>
                <input class="ex-input" id="earnix-recovery-confirm" name="confirm_password" type="password" autocomplete="new-password" minlength="<?php echo esc_attr(Earnix_Passwords::RECOVERY_MIN_LENGTH); ?>" maxlength="256" required>
            </div>
            <button class="ex-btn ex-btn--primary ex-btn--block" name="recovery_action" value="reset" type="submit">ذخیرهٔ رمز جدید</button>
        </form>
    </details>
    <p class="earnix-login-recovery"><a class="ex-link" href="<?php echo esc_url(add_query_arg('login_method', 'password', Earnix_Local_OTP::login_url())); ?>">بازگشت به فرم ورود</a></p>
</div>
