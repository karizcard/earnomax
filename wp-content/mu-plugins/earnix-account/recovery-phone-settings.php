<?php
defined('ABSPATH') || exit;

$mobile = Earnix_Recovery_SMS::masked_phone($user->ID);
$phone_status = $_GET['recovery_phone_status'] ?? '';
$feedback = match ($phone_status) {
    'saved' => 'شمارهٔ بازیابی تأیید و ذخیره شد.',
    'sent' => 'کد ارسال شد و دو دقیقه اعتبار دارد. همان شماره، رمز فعلی و کد را وارد کنید.',
    'current' => 'رمز فعلی درست نیست یا تعداد تلاش‌ها بیش از حد مجاز است.',
    'phone' => 'شمارهٔ موبایل معتبر ایران وارد کنید.',
    'code' => 'کد معتبر نیست یا اعتبار آن تمام شده است.',
    'limited' => 'درخواست‌های زیادی ثبت شده است. کمی صبر کنید و دوباره تلاش کنید.',
    'unavailable', 'error' => 'تأیید شماره انجام نشد. دوباره تلاش کنید.',
    default => '',
};
?>
<section id="earnix-recovery-phone" class="earnix-account-card earnix-settings-card earnix-account-editor" aria-labelledby="earnix-recovery-phone-heading">
    <h2 id="earnix-recovery-phone-heading">موبایل بازیابی رمز</h2>
    <p><?php echo $mobile === '' ? 'شمارهٔ تأییدشده‌ای برای بازیابی ثبت نشده است.' : 'شمارهٔ تأییدشده: <bdi dir="ltr">' . esc_html($mobile) . '</bdi>'; ?></p>
    <?php if ($feedback !== '') : ?>
        <p class="earnix-account-feedback" role="<?php echo in_array($phone_status, ['saved', 'sent'], true) ? 'status' : 'alert'; ?>"><?php echo esc_html($feedback); ?></p>
    <?php endif; ?>
    <?php if (!Earnix_Recovery_SMS::configured()) : ?>
        <p>سرویس ارسال پیامک در حال حاضر در دسترس نیست.</p>
    <?php else : ?>
        <form method="post" action="<?php echo esc_url(Earnix_Account_Settings::url('security')); ?>">
            <?php wp_nonce_field('earnix_recovery_phone', 'earnix_phone_nonce'); ?>
            <div>
                <label for="earnix-recovery-mobile">شمارهٔ موبایل</label>
                <input id="earnix-recovery-mobile" name="recovery_phone" type="tel" autocomplete="tel" dir="ltr" maxlength="24" required>
            </div>
            <div>
                <label for="earnix-recovery-current">رمز فعلی حساب</label>
                <input id="earnix-recovery-current" name="recovery_current" type="password" autocomplete="current-password" required>
            </div>
            <div>
                <label for="earnix-mobile-verify-code">کد تأیید پیامک</label>
                <input id="earnix-mobile-verify-code" name="recovery_phone_code" type="text" inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="6">
            </div>
            <div class="earnix-account-form-actions">
                <button class="earnix-account-primary" type="submit" name="earnix_recovery_phone" value="request">ارسال کد</button>
                <button class="earnix-account-primary" type="submit" name="earnix_recovery_phone" value="verify">تأیید و ذخیرهٔ شماره</button>
            </div>
        </form>
    <?php endif; ?>
</section>
