<?php
defined('ABSPATH') || exit;

$theme_modes = ['light' => 'روشن', 'dark' => 'تیره', 'system' => 'مطابق دستگاه'];
$zone = Earnix_Account_Settings::calendar_zone($user->ID);
?>
<div class="earnix-settings-stack">
    <section class="earnix-account-card earnix-settings-card" aria-labelledby="earnix-appearance-heading">
        <h2 id="earnix-appearance-heading">ظاهر سایت</h2>
        <p>رنگ‌بندی برای همین مرورگر ذخیره می‌شود.</p>
        <fieldset class="earnix-settings-themes">
            <legend class="screen-reader-text">حالت نمایش</legend>
            <?php foreach ($theme_modes as $value => $label) : ?>
                <label class="earnix-settings-theme-choice">
                    <input type="radio" name="earnix_theme" value="<?php echo esc_attr($value); ?>" data-earnix-theme-preference <?php checked($value, 'light'); ?>>
                    <span class="earnix-settings-theme-card">
                        <span class="earnix-settings-theme-swatch earnix-settings-theme-swatch--<?php echo esc_attr($value); ?>" aria-hidden="true"></span>
                        <span><?php echo esc_html($label); ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <noscript><p>برای تغییر ظاهر سایت، جاوااسکریپت را فعال کنید.</p></noscript>
    </section>
    <section class="earnix-account-card earnix-settings-card" aria-labelledby="earnix-calendar-heading">
        <h2 id="earnix-calendar-heading">منطقهٔ زمانی تقویم</h2>
        <p>ساعت رویدادهای تقویم اقتصادی ارنومکس با این منطقهٔ زمانی نمایش داده می‌شود.</p>
        <?php if ($status === 'calendar_saved' || $status === 'calendar_error') : ?>
            <p class="earnix-account-feedback" role="<?php echo $status === 'calendar_saved' ? 'status' : 'alert'; ?>">
                <?php echo $status === 'calendar_saved' ? 'منطقهٔ زمانی ذخیره شد.' : 'ذخیرهٔ منطقهٔ زمانی انجام نشد.'; ?>
            </p>
        <?php endif; ?>
        <form class="earnix-settings-inline-form" method="post" action="<?php echo esc_url(Earnix_Account_Settings::url('display')); ?>">
            <?php wp_nonce_field('earnix_account_display'); ?>
            <label for="earnix-calendar-zone">منطقهٔ زمانی
                <select id="earnix-calendar-zone" name="calendar_zone">
                    <?php foreach (Earnix_Account_Settings::calendar_zones() as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected($zone, $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="earnix-account-primary" type="submit">ذخیره منطقهٔ زمانی</button>
            <a href="<?php echo esc_url(home_url('/economic-calendar/')); ?>">مشاهده تقویم</a>
        </form>
    </section>
</div>
