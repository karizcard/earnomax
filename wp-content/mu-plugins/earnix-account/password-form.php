<?php defined('ABSPATH') || exit; ?>
<div class="ex-auth-card">
    <h1>ورود با رمز عبور</h1>
    <?php if (($_GET['registered'] ?? '') === '1') : ?>
        <p class="ex-notice ex-notice--success" role="status">حساب شما ایجاد شد. با نام کاربری یا ایمیل و رمز عبور وارد شوید.</p>
    <?php endif; ?>
    <?php if (($_GET['password_updated'] ?? '') === '1') : ?>
        <p role="status">رمز عبور تغییر کرد. با رمز جدید وارد شوید.</p>
    <?php endif; ?>
    <?php Earnix_Login::method_links($login_url, true); ?>
    <?php
    $password_fields = static function (string $content): string {
        $content .= '<input type="hidden" name="earnix_password_screen" value="' . esc_attr(Earnix_Local_OTP::screen()) . '">';
        if (($_GET['earnix_login_error'] ?? '') === 'credentials') {
            $content .= '<p class="ex-error-msg" role="alert">نام کاربری، ایمیل یا رمز عبور اشتباه است.</p>';
        }
        return $content;
    };
    add_filter('login_form_middle', $password_fields);
    wp_login_form([
        'form_id' => 'earnix-password-form',
        'id_username' => 'earnix-login-username',
        'id_password' => 'earnix-login-password',
        'id_submit' => 'earnix-login-submit',
        'label_username' => 'نام کاربری یا ایمیل',
        'label_password' => 'رمز عبور',
        'label_log_in' => 'ورود به حساب',
        'required_username' => true,
        'required_password' => true,
        'remember' => false,
        'redirect' => $redirect,
    ]);
    remove_filter('login_form_middle', $password_fields);
    ?>
    <p class="earnix-login-recovery"><a class="ex-link" href="<?php echo esc_url(Earnix_Passwords::recovery_url()); ?>">رمز عبور را فراموش کرده‌ام</a></p>
    <?php $registration_url = Earnix_Login::registration_url(); ?>
    <?php if ($registration_url !== '') : ?>
        <p class="ex-auth-alt">حساب کاربری ندارید؟ <a class="ex-link" href="<?php echo esc_url($registration_url); ?>">ثبت‌نام کنید</a></p>
    <?php endif; ?>
</div>
