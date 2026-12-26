<?php
defined('ABSPATH') || exit;

$manager = WP_Session_Tokens::get_instance($user->ID);
$token = wp_get_session_token();
$session = $token === '' ? null : $manager->get($token);
$other_count = max(0, count($manager->get_all()) - ($session ? 1 : 0));
?>
<div class="earnix-settings-stack">
    <?php if (!$test_account) : ?>
        <section id="earnix-password-settings" class="earnix-account-card earnix-settings-card earnix-account-editor" aria-labelledby="earnix-password-heading">
            <h2 id="earnix-password-heading">تغییر رمز عبور</h2>
            <?php $password_error = $_GET['password_error'] ?? ''; ?>
            <?php $password_message = is_string($password_error) ? Earnix_Passwords::message($password_error) : ''; ?>
            <?php if ($password_message !== '') : ?>
                <p class="earnix-account-feedback" role="alert"><?php echo esc_html($password_message); ?></p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(Earnix_Account_Settings::url('security')); ?>">
                <?php wp_nonce_field('earnix_change_password'); ?>
                <div>
                    <label for="earnix-current-password">رمز عبور فعلی</label>
                    <input id="earnix-current-password" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <div>
                    <label for="earnix-new-password">رمز عبور جدید</label>
                    <input id="earnix-new-password" type="password" name="new_password" autocomplete="new-password" minlength="15" maxlength="256" aria-describedby="earnix-password-help" required>
                </div>
                <div>
                    <label for="earnix-confirm-password">تکرار رمز جدید</label>
                    <input id="earnix-confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="15" maxlength="256" required>
                </div>
                <p id="earnix-password-help">حداقل ۱۵ نویسه وارد کنید. پس از تغییر رمز، لازم است دوباره وارد شوید.</p>
                <input type="hidden" name="earnix_change_password" value="1">
                <div class="earnix-account-form-actions"><button class="earnix-account-primary" type="submit">ذخیرهٔ رمز جدید</button></div>
            </form>
        </section>
        <?php require __DIR__ . '/recovery-phone-settings.php'; ?>
    <?php endif; ?>
    <section class="earnix-account-card earnix-settings-card" aria-labelledby="earnix-sessions-heading">
        <h2 id="earnix-sessions-heading">نشست‌های ورود</h2>
        <?php if ($status === 'sessions_closed' || $status === 'sessions_error') : ?>
            <p class="earnix-account-feedback" role="<?php echo $status === 'sessions_closed' ? 'status' : 'alert'; ?>">
                <?php echo $status === 'sessions_closed' ? 'از سایر نشست‌ها خارج شدید.' : 'خروج از سایر نشست‌ها انجام نشد.'; ?>
            </p>
        <?php endif; ?>
        <dl class="earnix-account-profile">
            <?php if (!empty($session['login'])) : ?>
                <div><dt>زمان ورود در این مرورگر</dt><dd><?php echo esc_html(earnix_solar_timestamp($session['login']) . '، ' . Earnix_Goal_Calendar::digits(wp_date(get_option('time_format'), $session['login']))); ?></dd></div>
            <?php endif; ?>
            <div><dt>سایر نشست‌های فعال</dt><dd><?php echo esc_html(number_format_i18n($other_count)); ?></dd></div>
        </dl>
        <?php if ($session && $other_count > 0) : ?>
            <form method="post" class="earnix-settings-session-form" action="<?php echo esc_url(Earnix_Account_Settings::url('security')); ?>">
                <?php wp_nonce_field('earnix_account_sessions'); ?>
                <p>با ادامه، مرورگرها و دستگاه‌های دیگر از حساب خارج می‌شوند و این نشست فعال می‌ماند.</p>
                <button class="earnix-account-remove-photo" type="submit">خروج از سایر نشست‌ها</button>
            </form>
        <?php endif; ?>
    </section>
    <section class="earnix-account-card earnix-settings-card" aria-labelledby="earnix-contact-heading">
        <h2 id="earnix-contact-heading">اطلاعات ورود و تماس</h2>
        <dl class="earnix-account-profile">
            <div><dt>نام کاربری برای ورود</dt><dd><bdi dir="ltr"><?php echo esc_html($user->user_login); ?></bdi></dd></div>
            <div><dt>ایمیل ثبت‌شده</dt><dd><bdi><?php echo esc_html($user->user_email ?: 'ثبت نشده'); ?></bdi></dd></div>
            <?php if ($phone !== '') : ?>
                <div><dt>شماره آزمایشی</dt><dd><bdi dir="ltr"><?php echo esc_html($phone); ?></bdi></dd></div>
            <?php endif; ?>
        </dl>
    </section>
</div>
