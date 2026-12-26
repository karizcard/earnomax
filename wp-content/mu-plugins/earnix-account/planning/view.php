<?php
defined('ABSPATH') || exit;
$plan_steps = earnix_plan_form();
$step_labels = ['وضعیت مالی', 'هدف و مدت', 'ریسک‌پذیری', 'سرمایه', 'پرتفوی', 'مرور و رضایت'];
$step_digits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
?>
<section class="earnix-plan" dir="rtl" data-earnix-plan>
    <script type="application/json" data-plan-config><?php echo wp_json_encode([
        'url' => rest_url('earnix/v1/financial-planning'), 'nonce' => wp_create_nonce('wp_rest'),
        'steps' => $plan_steps, 'markets' => EARNIX_PLAN_MARKETS,
        'portfolioUrl' => Earnix_Account::url(Earnix_Account::PORTFOLIO),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

    <div class="earnix-plan-hero" data-plan-view="start">
        <div class="earnix-plan-hero-copy">
            <h1 tabindex="-1">برنامه‌ریزی مالی من</h1>
            <p>با توجه به بودجه، هدف و ریسک‌پذیری‌تان ببینید کدام بازار با شرایط شما متناسب‌تر است و چرا.</p>
            <div class="earnix-plan-actions">
                <button class="earnix-plan-primary" type="button" data-plan-new disabled><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>ارزیابی جدید</button>
                <button class="earnix-plan-secondary" type="button" data-plan-start hidden>ادامهٔ پیش‌نویس</button>
                <button class="earnix-plan-secondary" type="button" data-plan-last hidden>مشاهدهٔ نتیجه</button>
            </div>
            <p class="earnix-plan-private"><span class="dashicons dashicons-lock" aria-hidden="true"></span> پیش‌نویس در حساب خودتان ذخیره می‌شود.</p>
        </div>
        <div class="earnix-plan-art" aria-hidden="true"><div class="earnix-plan-orbit"><span class="dashicons dashicons-chart-pie"></span><i></i><i></i><i></i></div></div>
    </div>

    <div class="earnix-plan-card earnix-plan-wizard" data-plan-view="form" hidden>
        <div class="earnix-plan-progress" aria-label="پیشرفت ارزیابی">
            <ol class="earnix-plan-stepper" role="list" aria-label="مراحل ارزیابی">
                <?php foreach ($plan_steps as $index => [$title]) : ?>
                    <li class="earnix-plan-step" data-plan-step aria-label="<?php echo esc_attr($title); ?>"<?php if ($index === 0) : ?> aria-current="step"<?php endif; ?>>
                        <span class="earnix-plan-step-number" aria-hidden="true"><?php echo esc_html(str_replace(range(0, 9), $step_digits, (string) ($index + 1))); ?></span>
                        <span class="earnix-plan-step-label"><?php echo esc_html($step_labels[$index] ?? $title); ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <progress max="<?php echo esc_attr(count($plan_steps)); ?>" value="1" aria-label="پیشرفت فرم"></progress>
        </div>
        <form data-plan-form novalidate>
            <div data-plan-fields></div>
            <div class="earnix-plan-actions earnix-plan-form-actions">
                <button class="earnix-plan-primary" type="submit" data-plan-next>ادامه</button>
                <button class="earnix-plan-secondary" type="button" data-plan-back>بازگشت</button>
                <button class="earnix-plan-text-button" type="button" data-plan-save>ذخیرهٔ پیش‌نویس</button>
            </div>
        </form>
    </div>

    <div class="earnix-plan-card earnix-plan-loading" data-plan-view="loading" hidden>
        <div class="earnix-plan-loader" aria-hidden="true"><span class="dashicons dashicons-chart-line"></span></div>
        <h2 tabindex="-1">در حال تحلیل شرایط شما</h2>
        <p>آمادگی مالی، ریسک‌پذیری و داده‌های بازار بررسی می‌شوند.</p>
    </div>

    <div class="earnix-plan-card earnix-plan-loading earnix-plan-saved-loading" data-plan-view="saved-loading" hidden>
        <div class="earnix-plan-saved-orbit" aria-hidden="true"><div class="earnix-plan-saved-bars"><i></i><i></i><i></i></div></div>
        <div role="status" aria-atomic="true">
            <h2 tabindex="-1" data-plan-saved-title>در حال باز کردن نتیجهٔ ارزیابی</h2>
            <p data-plan-saved-message>نتیجهٔ ذخیره‌شده در حال دریافت است.</p>
        </div>
    </div>

    <div class="earnix-plan-result" data-plan-view="result" hidden>
        <div data-plan-result></div>
        <div class="earnix-plan-actions">
            <button type="button" class="earnix-plan-primary" data-plan-edit>ویرایش اطلاعات و تحلیل دوباره</button>
        </div>
        <p class="earnix-plan-disclaimer">این تحلیل آموزشی است و تضمین سود نیست.</p>
    </div>

    <div class="earnix-plan-feedback" data-plan-feedback hidden>
        <p data-plan-message role="status" aria-live="polite"></p>
        <button type="button" class="earnix-plan-secondary" data-plan-retry hidden>تلاش دوباره</button>
    </div>
    <noscript><p class="earnix-plan-card">برای تکمیل ارزیابی، JavaScript را در مرورگرتان فعال کنید.</p></noscript>
</section>
