<?php
defined('ABSPATH') || exit;

$settings = ($_GET['earnix_account'] ?? '') === 'settings';
$support_available = class_exists(\Earnix\Support\Ui::class);
$support = $support_available && ($_GET['earnix_account'] ?? '') === 'support';
$user = wp_get_current_user();
$status = $_GET['account_status'] ?? '';
$phone = Earnix_Local_OTP::masked_phone($user->ID);
$test_account = Earnix_Local_OTP::is_test_user($user->ID);
$joined = strtotime($user->user_registered . ' UTC');
$logout_url = wp_logout_url(home_url('/'));
$settings_url = Earnix_Account::url('settings');
$photo_messages = [
    'photo_saved' => 'عکس پروفایل ذخیره شد.',
    'photo_removed' => 'عکس پروفایل حذف شد.',
    'photo_invalid' => 'یک عکس JPG، PNG یا WebP انتخاب کنید.',
    'photo_size' => 'حجم یا ابعاد عکس بیش از حد مجاز است. عکس کوچک‌تری انتخاب کنید.',
    'photo_error' => 'تغییر عکس پروفایل انجام نشد. دوباره تلاش کنید.',
];
$photo_message = is_string($status) ? ($photo_messages[$status] ?? '') : '';

$links = [
    ['label' => 'میز بازار', 'description' => 'قیمت‌ها و نمای بازار را دنبال کنید.', 'icon' => 'chart-line', 'url' => home_url('/live-data/')],
    ['label' => 'ابزارهای مالی', 'description' => 'به ماشین‌حساب‌های معاملاتی دسترسی داشته باشید.', 'icon' => 'calculator', 'url' => home_url('/financial-tools/')],
];

get_header();
?>
<main id="content" class="earnix-account-page" dir="rtl">
    <div class="earnix-account-shell">
        <aside class="earnix-account-sidebar">
            <div class="earnix-account-identity">
                <?php Earnix_Account_Avatar::render($user); ?>
                <div>
                    <strong><?php echo esc_html($user->display_name); ?></strong>
                    <small><?php echo $test_account ? 'حساب آزمایشی' : 'حساب ارنیکس'; ?></small>
                </div>
            </div>
            <nav class="earnix-account-tabs" aria-label="حساب کاربری">
                <a href="<?php echo esc_url(Earnix_Account::url()); ?>" <?php if (!$settings && !$support) echo 'aria-current="page"'; ?>>
                    <span class="dashicons dashicons-dashboard" aria-hidden="true"></span> پنل کاربری
                </a>
                <a href="<?php echo esc_url($settings_url); ?>" <?php if ($settings) echo 'aria-current="page"'; ?>>
                    <span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> تنظیمات حساب
                </a>
                <?php if ($support_available) : ?>
                    <a href="<?php echo esc_url(Earnix_Account::url('support')); ?>" <?php if ($support) echo 'aria-current="page"'; ?>>
                        <span class="dashicons dashicons-sos" aria-hidden="true"></span> پشتیبانی
                    </a>
                <?php endif; ?>
                <a class="earnix-account-exit" href="<?php echo esc_url($logout_url); ?>">
                    <span class="dashicons dashicons-exit" aria-hidden="true"></span> خروج از حساب
                </a>
            </nav>
        </aside>

        <div class="earnix-account-content">
            <?php if ($support) : ?>
                <?php \Earnix\Support\Ui::account(); ?>
            <?php elseif ($settings) : ?>
                <?php $section = Earnix_Account_Settings::section(); ?>
                <header class="earnix-account-heading">
                    <h1>تنظیمات حساب</h1>
                </header>
                <nav class="earnix-settings-nav" aria-label="بخش‌های تنظیمات">
                    <?php foreach (Earnix_Account_Settings::sections() as $key => [$label, $icon]) : ?>
                        <a href="<?php echo esc_url(Earnix_Account_Settings::url($key)); ?>" <?php if ($section === $key) echo 'aria-current="page"'; ?>>
                            <span class="dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span>
                            <?php echo esc_html($label); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <?php if ($section !== 'profile') : ?>
                    <?php require __DIR__ . '/settings-' . $section . '.php'; ?>
                <?php else : ?>
                    <div class="earnix-account-settings-grid">
                        <section class="earnix-account-card earnix-account-editor" aria-labelledby="earnix-profile-heading">
                            <h2 id="earnix-profile-heading">ویرایش پروفایل</h2>
                            <?php if ($status === 'saved') : ?>
                                <p class="earnix-account-feedback" role="status">اطلاعات پروفایل ذخیره شد.</p>
                            <?php elseif ($status === 'invalid' || $status === 'error') : ?>
                                <p class="earnix-account-feedback" role="alert"><?php echo $status === 'invalid' ? 'نام نمایشی را وارد کنید. هر فیلد حداکثر ۱۰۰ نویسه می‌پذیرد.' : 'ذخیرهٔ اطلاعات پروفایل انجام نشد.'; ?></p>
                            <?php endif; ?>
                            <form method="post" action="<?php echo esc_url($settings_url); ?>">
                                <?php wp_nonce_field('earnix_account_settings'); ?>
                                <div class="earnix-settings-name-fields">
                                    <div>
                                        <label for="earnix-first-name">نام</label>
                                        <input id="earnix-first-name" name="first_name" type="text" autocomplete="given-name" dir="auto"
                                            value="<?php echo esc_attr($user->first_name); ?>" maxlength="100">
                                    </div>
                                    <div>
                                        <label for="earnix-last-name">نام خانوادگی</label>
                                        <input id="earnix-last-name" name="last_name" type="text" autocomplete="family-name" dir="auto"
                                            value="<?php echo esc_attr($user->last_name); ?>" maxlength="100">
                                    </div>
                                </div>
                                <label for="earnix-display-name">نام نمایشی</label>
                                <input id="earnix-display-name" name="display_name" type="text" autocomplete="nickname" dir="auto"
                                    value="<?php echo esc_attr($user->display_name); ?>" aria-describedby="earnix-name-help" maxlength="100" required>
                                <p id="earnix-name-help">این نام در پنل نمایش داده می‌شود. اگر عکسی نداشته باشید، آواتار از حرف اول نام ساخته می‌شود.</p>
                                <div class="earnix-account-form-actions">
                                    <button class="earnix-account-primary" type="submit">ذخیره تغییرات</button>
                                    <a href="<?php echo esc_url(Earnix_Account::url()); ?>">بازگشت به پنل</a>
                                </div>
                            </form>
                        </section>
                        <section class="earnix-account-card earnix-account-preview" aria-labelledby="earnix-preview-heading">
                            <h2 id="earnix-preview-heading">عکس پروفایل</h2>
                            <div class="earnix-account-preview-portrait">
                                <?php Earnix_Account_Avatar::render($user, true); ?>
                            </div>
                            <strong dir="auto" data-earnix-preview-name><?php echo esc_html($user->display_name); ?></strong>
                            <?php if ($photo_message !== '') : ?>
                                <p class="earnix-account-feedback" role="<?php echo in_array($status, ['photo_saved', 'photo_removed'], true) ? 'status' : 'alert'; ?>"><?php echo esc_html($photo_message); ?></p>
                            <?php endif; ?>
                            <form class="earnix-account-photo-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url($settings_url); ?>">
                                <?php wp_nonce_field('earnix_account_photo', '_earnix_photo_nonce'); ?>
                                <label for="earnix-profile-photo">انتخاب عکس</label>
                                <input id="earnix-profile-photo" name="earnix_profile_photo" type="file"
                                    accept="image/jpeg,image/png,image/webp" aria-describedby="earnix-photo-help">
                                <p id="earnix-photo-help">JPG، PNG یا WebP، حداکثر ۵ مگابایت</p>
                                <div class="earnix-account-form-actions">
                                    <button class="earnix-account-primary" type="submit" name="earnix_photo_action" value="save">ذخیره عکس</button>
                                    <?php if (Earnix_Account_Avatar::has_photo($user->ID)) : ?>
                                        <button class="earnix-account-remove-photo" type="submit" name="earnix_photo_action" value="remove">حذف عکس</button>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </section>
                    </div>
                <?php endif; ?>
            <?php else : ?>
                <header class="earnix-account-hero">
                    <div class="earnix-account-hero-copy">
                        <h1>پنل کاربری</h1>
                        <p><bdi><?php echo esc_html($user->display_name); ?></bdi>، خوش آمدید.</p>
                        <a class="earnix-account-hero-action" href="<?php echo esc_url($settings_url); ?>">
                            <span class="dashicons dashicons-edit" aria-hidden="true"></span> ویرایش پروفایل
                        </a>
                    </div>
                    <div class="earnix-account-hero-art" aria-hidden="true">
                        <div class="earnix-account-hero-portrait">
                            <?php Earnix_Account_Avatar::render($user); ?>
                        </div>
                    </div>
                </header>
                <div class="earnix-account-grid">
                    <section class="earnix-account-card" aria-labelledby="earnix-profile-heading">
                        <h2 id="earnix-profile-heading">اطلاعات حساب</h2>
                        <dl class="earnix-account-profile">
                            <div><dt>نام نمایشی</dt><dd><?php echo esc_html($user->display_name); ?></dd></div>
                            <?php if ($phone !== '') : ?>
                                <div><dt>شماره آزمایشی</dt><dd><bdi dir="ltr"><?php echo esc_html($phone); ?></bdi></dd></div>
                            <?php endif; ?>
                            <?php if ($user->user_email !== '') : ?>
                                <div><dt>ایمیل</dt><dd><bdi><?php echo esc_html($user->user_email); ?></bdi></dd></div>
                            <?php endif; ?>
                            <?php if ($joined !== false) : ?>
                                <div><dt>تاریخ عضویت</dt><dd><?php echo esc_html(wp_date(get_option('date_format'), $joined)); ?></dd></div>
                            <?php endif; ?>
                        </dl>
                    </section>
                    <section class="earnix-account-quick" aria-labelledby="earnix-shortcuts-heading">
                        <h2 id="earnix-shortcuts-heading">دسترسی سریع</h2>
                        <ul class="earnix-account-shortcuts">
                            <?php foreach ($links as $link) : ?>
                                <li><a href="<?php echo esc_url($link['url']); ?>">
                                    <span class="earnix-account-shortcut-icon dashicons dashicons-<?php echo esc_attr($link['icon']); ?>" aria-hidden="true"></span>
                                    <span>
                                        <strong><?php echo esc_html($link['label']); ?></strong>
                                        <small><?php echo esc_html($link['description']); ?></small>
                                    </span>
                                    <span class="earnix-account-shortcut-arrow dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>
                                </a></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php get_footer(); ?>
