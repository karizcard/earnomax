<?php
defined('ABSPATH') || exit;

$viewer = wp_get_current_user();
$experience_page = Earnix_PF_Experiences::page_number($_GET['experience_page'] ?? '');
$experience_sort = Earnix_PF_Experiences::sort($_GET['experience_sort'] ?? '');
$reply_param = $_GET['experience_reply'] ?? '';
$reply_to = $viewer->exists() && is_string($reply_param) && ctype_digit($reply_param) ? (int) $reply_param : 0;
require __DIR__ . '/profile-experience-context.php';
$experience_hint = [
    'broker' => 'اجرای سفارش، واریز و برداشت یا پاسخ‌گویی پشتیبانی چطور بود؟',
    'exchange' => 'احراز هویت، واریز و برداشت یا پشتیبانی چطور بود؟',
    'bourse' => 'ثبت سفارش، کار با سامانه یا برداشت وجه چطور بود؟',
    'prop' => 'از قوانین چالش، ارزیابی یا دریافت سود چه تجربه‌ای داشتید؟',
    'funds' => 'خرید و فروش واحدها یا زمان تسویه چطور بود؟',
    'gold_platform' => 'خرید و فروش، تسویه یا تحویل فیزیکی چطور بود؟',
][$profile['type']];
$notice = $viewer->exists() ? Earnix_PF_Experiences::message($_GET['experience_status'] ?? '') : '';
?>
<section id="ep-comments" class="ep-card ep-section ep-experiences" aria-labelledby="ep-experiences-title">
    <header class="ep-experiences-heading">
        <span class="ep-experiences-icon dashicons dashicons-testimonial" aria-hidden="true"></span>
        <div>
            <h2 id="ep-experiences-title">تجربه کاربران ارنومکس</h2>
            <p>دیدگاه‌ها دربارهٔ <?php echo esc_html($profile['title']); ?></p>
        </div>
        <a class="ep-experiences-action" href="#ep-write-experience">تجربه‌تان را بنویسید</a>
    </header>

    <?php Earnix_PF_AI_Summary::render(Earnix_PF_AI_Summary::displayed($profile), $format); ?>

    <p class="ep-experience-notice" data-ep-experience-status role="status"<?php if ($notice === '') echo ' hidden'; ?>><?php echo esc_html($notice); ?></p>

    <?php require __DIR__ . '/profile-experience-list.php'; ?>

    <div id="ep-write-experience" class="ep-experience-compose">
        <h3>تجربه شما</h3>
        <?php if ($viewer->exists()) :
            $viewer_name = Earnix_PF_Experiences::public_name($viewer->display_name);
            $viewer_photo = class_exists(Earnix_Account_Avatar::class) ? Earnix_Account_Avatar::photo_url($viewer->ID) : '';
            ?>
            <form method="post" action="<?php echo esc_url($profile['url']); ?>">
                <div class="ep-experience-person">
                    <?php $render_identity($viewer_name, $viewer_photo); ?>
                    <strong><bdi><?php echo esc_html($viewer_name); ?></bdi></strong>
                </div>
                <fieldset class="ep-experience-rating">
                    <legend>امتیاز شما از ۵</legend>
                    <div class="ep-experience-star-options">
                        <?php for ($star = 1; $star <= 5; ++$star) : ?>
                            <label title="<?php echo esc_attr($format($star) . ' از ۵'); ?>">
                                <input type="radio" name="experience_rating" value="<?php echo esc_attr($star); ?>" required aria-label="<?php echo esc_attr($format($star) . ' از ۵'); ?>">
                                <span aria-hidden="true">★</span>
                            </label>
                        <?php endfor; ?>
                    </div>
                </fieldset>
                <label for="ep-experience-input"><?php echo esc_html($experience_hint); ?></label>
                <textarea id="ep-experience-input" name="earnix_experience" rows="4" maxlength="<?php echo esc_attr(Earnix_PF_Experiences::max_length()); ?>" required aria-describedby="ep-experience-policy"></textarea>
                <div class="ep-experience-form-footer">
                    <button class="ep-experiences-action" type="submit">ارسال دیدگاه</button>
                    <small id="ep-experience-policy">نام نمایشی و تصویر پروفایل شما پس از تأیید کنار دیدگاه دیده می‌شود.</small>
                </div>
                <?php $form_context(); ?>
            </form>
        <?php else : ?>
            <p><?php echo esc_html($experience_hint); ?> برای ثبت تجربه وارد حساب ارنومکس شوید.</p>
            <a class="ep-experiences-action" href="<?php echo esc_url(wp_login_url($profile['url'] . '#ep-write-experience')); ?>">ورود برای ثبت دیدگاه</a>
        <?php endif; ?>
    </div>

    <?php if ($has_source_reviews) : ?>
        <p class="ep-experience-source">
            <?php if ($rating !== null) : ?>امتیاز در منبع <?php echo esc_html($format($rating)); ?> از ۵<?php endif; ?>
            <?php if ($reviews !== null) : ?><span><?php echo esc_html($format($reviews)); ?> دیدگاه در منبع</span><?php endif; ?>
            <?php if ($profile['source']) : ?><a href="<?php echo esc_url($profile['source']); ?>">مشاهدهٔ منبع</a><?php endif; ?>
        </p>
    <?php endif; ?>
</section>
