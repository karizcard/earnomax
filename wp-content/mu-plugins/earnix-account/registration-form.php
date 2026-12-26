<?php
defined('ABSPATH') || exit;

$fields = [
    'reg-first' => ['نام', 'text', 'given-name', 80],
    'reg-last' => ['نام خانوادگی', 'text', 'family-name', 80],
    'reg-username' => ['نام کاربری', 'text', 'username', 60],
    'reg-mobile' => ['شماره موبایل', 'tel', 'tel', 35],
    'reg-email' => ['ایمیل', 'email', 'email', 100],
];
$render_field = static function (string $id) use ($fields, $state): void {
    [$label, $type, $autocomplete, $max] = $fields[$id];
    $error = $state['errors'][$id] ?? '';
    $is_email = $type === 'email';
    $is_username = $id === 'reg-username';
    $ltr = $type !== 'text' || $is_username;
    ?>
    <div class="ex-field">
        <label class="ex-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?><span class="ex-req" aria-hidden="true">*</span></label>
        <div class="ex-input-wrap">
            <input id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($id); ?>" type="<?php echo esc_attr($type); ?>"
                class="ex-input<?php if ($ltr) echo ' ex-input--ltr'; ?>" autocomplete="<?php echo esc_attr($autocomplete); ?>"
                maxlength="<?php echo (int) $max; ?>" value="<?php echo esc_attr($state['values'][$id]); ?>"
                aria-describedby="<?php echo esc_attr($id . '-err' . ($is_email || $is_username ? ' ' . $id . '-help' : '')); ?>"
                <?php if ($ltr) echo ' dir="ltr"'; ?>
                <?php if ($is_username) echo ' minlength="3" autocapitalize="none" spellcheck="false"'; ?>
                <?php if ($type === 'tel') echo ' inputmode="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹"'; ?>
                <?php if ($is_email) echo ' placeholder="name@example.com"'; ?>
                <?php if ($error !== '') echo ' aria-invalid="true"'; ?> required>
        </div>
        <?php if ($is_email) : ?><p class="ex-help" id="reg-email-help">نشانی ایمیل برای ورود به حساب استفاده می‌شود.</p><?php endif; ?>
        <?php if ($is_username) : ?><p class="ex-help" id="reg-username-help">۳ تا ۶۰ نویسه، بدون فاصله. از حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط استفاده کنید.</p><?php endif; ?>
        <p class="ex-error-msg" id="<?php echo esc_attr($id . '-err'); ?>"><?php echo esc_html($error); ?></p>
    </div>
    <?php
};
?>
<div class="ex-auth-card ex-auth-card--wide">
    <h1>ایجاد حساب کاربری</h1>
    <p class="ex-auth-sub">تنها چند اطلاعات ضروری برای ساخت حساب Earnomax لازم است.</p>
    <?php if (is_user_logged_in()) : ?>
        <p>شما وارد حساب خود شده‌اید. <a class="ex-link" href="<?php echo esc_url(Earnix_Account::url()); ?>">رفتن به پنل کاربری</a></p>
    <?php elseif (!$state['available']) : ?>
        <p class="ex-notice ex-notice--warning">ثبت‌نام در حال حاضر در دسترس نیست.</p>
    <?php else : ?>
        <form class="ex-form" id="earnix-registration" method="post" action="<?php echo esc_url(home_url('/register/')); ?>" aria-label="فرم ثبت‌نام">
            <?php Earnix_Registration::nonce(); ?>
            <?php if ($state['message'] !== '') : ?>
                <p class="ex-notice ex-notice--error" role="alert"><?php echo esc_html($state['message']); ?></p>
            <?php endif; ?>
            <div class="ex-row-2"><?php $render_field('reg-first'); $render_field('reg-last'); ?></div>
            <?php $render_field('reg-username'); $render_field('reg-mobile'); $render_field('reg-email'); ?>
            <?php foreach (['reg-password' => 'رمز عبور', 'reg-password2' => 'تکرار رمز عبور'] as $id => $label) :
                $error = $state['errors'][$id] ?? '';
                $first = $id === 'reg-password';
                ?>
                <div class="ex-field">
                    <label class="ex-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?><span class="ex-req" aria-hidden="true">*</span></label>
                    <div class="ex-input-wrap ex-input-wrap--pw">
                        <input id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($id); ?>" type="password"
                            class="ex-input ex-input--ltr" aria-describedby="<?php echo esc_attr($id . '-err' . ($first ? ' reg-password-help' : '')); ?>"
                            autocomplete="new-password" minlength="8" maxlength="256" dir="ltr" <?php if ($error !== '') echo 'aria-invalid="true"'; ?> required>
                        <button class="ex-pw-toggle" type="button" aria-controls="<?php echo esc_attr($id); ?>" aria-pressed="false" aria-label="نمایش رمز عبور" hidden>
                            <svg class="ex-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="ex-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.5 7 10 7a9.6 9.6 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                        </button>
                    </div>
                    <?php if ($first) : ?>
                        <div class="ex-strength" id="reg-password-help" data-level="0">
                            <div class="ex-strength__bar" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                            <span class="ex-strength__text" aria-live="polite">قدرت رمز عبور: —</span>
                            <ul class="ex-rules">
                                <li data-rule="length">حداقل ۸ نویسه</li><li data-rule="letter">شامل حرف</li>
                                <li data-rule="digit">شامل عدد</li><li data-rule="symbol">نماد برای رمز قوی‌تر</li>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <p class="ex-error-msg" id="<?php echo esc_attr($id . '-err'); ?>"><?php echo esc_html($error); ?></p>
                </div>
            <?php endforeach; ?>
            <div class="ex-field">
                <label class="ex-check" for="reg-terms">
                    <input id="reg-terms" name="reg-terms" type="checkbox" value="1" aria-describedby="reg-terms-err"
                        <?php checked($state['terms']); ?> <?php if (isset($state['errors']['reg-terms'])) echo 'aria-invalid="true"'; ?> required>
                    <span><a class="ex-link" href="<?php echo esc_url(home_url('/terms/')); ?>" target="_blank" rel="noopener">شرایط استفاده</a> و
                        <a class="ex-link" href="<?php echo esc_url(home_url('/privacy-policy/')); ?>" target="_blank" rel="noopener">سیاست حریم خصوصی</a> را مطالعه کرده‌ام و می‌پذیرم.</span>
                </label>
                <p class="ex-error-msg" id="reg-terms-err"><?php echo esc_html($state['errors']['reg-terms'] ?? ''); ?></p>
            </div>
            <?php do_action('register_form'); ?>
            <button class="ex-btn ex-btn--primary ex-btn--block" type="submit">ایجاد حساب کاربری</button>
        </form>
        <p class="ex-auth-alt">قبلاً ثبت‌نام کرده‌اید؟ <a class="ex-link" href="<?php echo esc_url(add_query_arg('login_method', 'password', home_url('/login/'))); ?>">وارد شوید</a></p>
    <?php endif; ?>
</div>
