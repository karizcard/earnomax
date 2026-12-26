<?php
defined('ABSPATH') || exit;

$goal = Earnix_Goals::read($user->ID);
$today = wp_date('Y-m-d');
$solar_today = Earnix_Goal_Calendar::from_gregorian($today);
$minimum_deadline = Earnix_Goal_Calendar::minimum_deadline($solar_today);
$minimum_label = Earnix_Goal_Calendar::digits(str_replace('-', '/', $minimum_deadline));
$month = substr($solar_today, 0, 7);
$entries = Earnix_Goals::entries($goal);
$deadline = $goal ? Earnix_Goal_Calendar::from_gregorian($goal['deadline']) : '';
$first_year = min((int) substr($solar_today, 0, 4), (int) substr($deadline ?: $solar_today, 0, 4));
$math = $goal ? Earnix_Goals::math($goal, $today) : [];
$report = Earnix_Goals::report($user->ID);
$report_period = !$report ? '' : (($report['calendar'] ?? '') === 'solar'
    ? $report['period'] : Earnix_Goal_Calendar::legacy_period($report['period']));
$status = $_GET['goal_status'] ?? '';
$feedback = match ($status) {
    'saved' => 'هدف مالی ذخیره شد.',
    'recorded' => 'پس‌انداز این ماه ثبت شد.',
    'invalid' => 'عنوان، مبلغ‌ها و تاریخ هدف را بررسی کنید.',
    'early_deadline' => 'مهلت جدید باید دست‌کم یک ماه شمسی بعد از امروز باشد.',
    'error' => 'ذخیره انجام نشد. صفحه را تازه کنید و دوباره امتحان کنید.',
    default => '',
};
$toman = static fn(int $amount): string => number_format_i18n($amount) . ' تومان';
$money_field = static fn(?int $amount): string => $amount === null ? '' : number_format($amount, 0, '.', ',');
?>
<div class="earnix-smart">
    <header class="earnix-account-heading">
        <h1>همراه مالی من</h1>
        <p>هدف پس‌اندازت رو دنبال کن و ببین با تغییر مبلغ ماهانه یا مهلت، مسیرت چطور تغییر می‌کنه.</p>
    </header>
    <?php if ($feedback !== '') : ?>
        <p class="earnix-account-feedback" role="<?php echo in_array($status, ['saved', 'recorded'], true) ? 'status' : 'alert'; ?>"><?php echo esc_html($feedback); ?></p>
    <?php endif; ?>

    <?php if ($goal) : ?>
        <section class="earnix-account-card earnix-smart-card" aria-labelledby="earnix-goal-current">
            <h2 id="earnix-goal-current"><?php echo esc_html($goal['title']); ?></h2>
            <p><?php echo esc_html($toman($math['current']) . ' از ' . $toman($goal['target'])); ?></p>
            <progress max="100" value="<?php echo esc_attr($math['percent']); ?>" aria-label="درصد پیشرفت هدف"></progress>
            <dl class="earnix-smart-metrics">
                <div><dt>مانده تا هدف</dt><dd><?php echo esc_html($toman($math['remaining'])); ?></dd></div>
                <div><dt>زمان تقریبی با برنامهٔ فعلی</dt><dd><?php echo esc_html($math['months'] === null ? 'مبلغ ماهانه وارد نشده' : number_format_i18n($math['months']) . ' ماه'); ?></dd></div>
                <div><dt>پس‌انداز ماهانه برای مهلت هدف</dt><dd><?php echo esc_html($math['needed'] === null ? 'مهلت هدف گذشته است' : $toman($math['needed'])); ?></dd></div>
            </dl>
        </section>

        <div class="earnix-smart-grid">
            <section class="earnix-account-card earnix-smart-card" aria-labelledby="earnix-record-title">
                <h2 id="earnix-record-title">ثبت پیشرفت ماهانه</h2>
                <form method="post" class="earnix-smart-form" action="<?php echo esc_url(Earnix_Goals::url()); ?>">
                    <?php wp_nonce_field('earnix_goals'); ?>
                    <label for="earnix-goal-contribution">پس‌انداز این ماه به تومان</label>
                    <input id="earnix-goal-contribution" name="goal_contribution" inputmode="numeric" maxlength="20" required data-goal-money value="<?php echo esc_attr($money_field($entries[$month] ?? null)); ?>">
                    <small>اگر دوباره ثبت کنید، مبلغ همین ماه به‌روز می‌شود.</small>
                    <button class="earnix-account-primary" name="goal_action" value="contribution">ثبت مبلغ این ماه</button>
                </form>
            </section>

            <section class="earnix-account-card earnix-smart-card" data-goal-scenario data-goal-remaining="<?php echo esc_attr($math['remaining']); ?>" aria-labelledby="earnix-scenario-title">
                <h2 id="earnix-scenario-title">اگر برنامه‌ام رو عوض کنم چه می‌شه؟</h2>
                <div class="earnix-smart-form">
                    <label for="earnix-scenario-amount">مبلغ ماهانهٔ آزمایشی به تومان</label>
                    <input id="earnix-scenario-amount" type="text" inputmode="numeric" data-goal-money data-max="<?php echo esc_attr(Earnix_Goals::LIMIT); ?>" value="<?php echo esc_attr($money_field($goal['monthly'])); ?>" data-goal-scenario-amount>
                    <label for="earnix-scenario-months">مهلت آزمایشی به ماه</label>
                    <input id="earnix-scenario-months" type="number" step="1" min="0" max="1200" value="<?php echo esc_attr(min(1200, $math['periods'])); ?>" data-goal-scenario-months>
                    <output aria-live="polite" data-goal-scenario-output></output>
                    <small>برآورد با مبلغ هدف ثابت و بدون فرض سود یا تورم انجام می‌شود.</small>
                </div>
            </section>
        </div>

        <section class="earnix-account-card earnix-smart-card" aria-labelledby="earnix-goal-report">
            <h2 id="earnix-goal-report">مرور ماهانه</h2>
            <?php if ($report) : ?>
                <p><?php echo esc_html(Earnix_Goal_Calendar::month_label($report_period)); ?> · <?php echo esc_html($report['amount'] === null ? 'پس‌اندازی برای این ماه ثبت نشد' : $toman($report['amount'])); ?></p>
                <p><?php echo esc_html($report['description']); ?></p>
                <?php if ($report['tip'] !== '') : ?><p><strong>پیشنهاد همراه مالی</strong> <?php echo esc_html(earnix_goal_tip_labels()[$report['tip']] ?? ''); ?></p><?php endif; ?>
            <?php else : ?>
                <p><?php echo $goal['opt_in'] ? 'پس از پایان ماه شمسی، گزارش اینجا نمایش داده می‌شود.' : 'برای دریافت مرور ماهانه، گزینهٔ آن را در تنظیمات هدف فعال کنید.'; ?></p>
            <?php endif; ?>
            <?php if ($entries) : ?>
                <details>
                    <summary>مبلغ‌های ثبت‌شده</summary>
                    <ul><?php krsort($entries); foreach (array_slice($entries, 0, 12, true) as $period => $amount) : ?>
                        <li><?php echo esc_html(Earnix_Goal_Calendar::month_label($period) . ' · ' . $toman($amount)); ?></li>
                    <?php endforeach; ?></ul>
                </details>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="earnix-account-card earnix-smart-card" aria-labelledby="earnix-goal-settings">
        <h2 id="earnix-goal-settings"><?php echo $goal ? 'تنظیمات هدف' : 'هدف اولت رو بساز'; ?></h2>
        <form method="post" class="earnix-smart-form" action="<?php echo esc_url(Earnix_Goals::url()); ?>">
            <?php wp_nonce_field('earnix_goals'); ?>
            <label for="earnix-goal-title">عنوان هدف</label>
            <input id="earnix-goal-title" name="goal_title" maxlength="80" required value="<?php echo esc_attr($goal['title'] ?? ''); ?>">
            <div class="earnix-smart-grid earnix-smart-grid--form">
                <?php foreach (['target'=>'مبلغ هدف', 'start'=>'پس‌انداز اولیه', 'monthly'=>'پس‌انداز ماهانهٔ برنامه‌ریزی‌شده'] as $name => $label) : ?>
                    <div class="earnix-smart-form"><label for="earnix-goal-<?php echo esc_attr($name); ?>"><?php echo esc_html($label . ' به تومان'); ?></label>
                        <input id="earnix-goal-<?php echo esc_attr($name); ?>" name="goal_<?php echo esc_attr($name); ?>" inputmode="numeric" maxlength="20" required data-goal-money value="<?php echo esc_attr($money_field($goal[$name] ?? ($name === 'target' ? null : 0))); ?>">
                    </div>
                <?php endforeach; ?>
                <div class="earnix-smart-form"><label for="earnix-goal-date">مهلت هدف (شمسی)</label>
                    <div class="earnix-goal-date" data-goal-date dir="rtl"
                        data-today="<?php echo esc_attr($solar_today); ?>" data-minimum="<?php echo esc_attr($minimum_deadline); ?>"
                        data-first-year="<?php echo esc_attr($first_year); ?>"
                        data-years="<?php echo esc_attr(Earnix_Goal_Calendar::picker_years($first_year)); ?>">
                        <input id="earnix-goal-date" type="text" name="goal_deadline_solar" dir="ltr" inputmode="numeric"
                            autocomplete="off" maxlength="10" required aria-describedby="earnix-goal-date-hint"
                            value="<?php echo esc_attr(Earnix_Goal_Calendar::digits(str_replace('-', '/', $deadline))); ?>" placeholder="۱۴۰۶/۰۱/۱۵">
                        <details class="earnix-goal-calendar" hidden>
                            <summary aria-label="باز کردن تقویم شمسی">
                                <span class="earnix-goal-calendar-icon" aria-hidden="true"></span>
                            </summary>
                            <div class="earnix-goal-calendar-panel" role="group" aria-label="تقویم شمسی">
                                <div class="earnix-goal-calendar-nav">
                                    <button type="button" data-prev aria-label="ماه قبل">›</button>
                                    <select aria-label="ماه">
                                        <?php foreach (Earnix_Goal_Calendar::MONTHS as $index => $label) : ?>
                                            <option value="<?php echo esc_attr($index + 1); ?>"><?php echo esc_html($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" inputmode="numeric" maxlength="4" aria-label="سال">
                                    <button type="button" data-next aria-label="ماه بعد">‹</button>
                                </div>
                                <div class="earnix-goal-calendar-week" aria-hidden="true">
                                    <?php foreach (['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'] as $label) : ?>
                                        <span><?php echo esc_html($label); ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <div class="earnix-goal-calendar-days" data-days></div>
                                <button type="button" class="earnix-goal-calendar-today" data-today-button>نمایش امروز</button>
                            </div>
                        </details>
                    </div>
                    <small id="earnix-goal-date-hint">زودترین تاریخ برای مهلت جدید <bdi dir="ltr"><?php echo esc_html($minimum_label); ?></bdi> است.</small>
                </div>
            </div>
            <label class="earnix-smart-checkbox">
                <input type="checkbox" name="goal_opt_in" value="1"<?php checked(!empty($goal['opt_in'])); ?>>
                مرور و اعلان ماهانهٔ داخل پنل
            </label>
            <small>بعد از پایان هر ماه شمسی، خلاصهٔ پیشرفت هدفتان را در پنل می‌بینید. برای تهیهٔ پیشنهاد هوشمند، فقط وضعیت کلی پیشرفت ارسال می‌شود و مبلغ‌ها و مشخصات حساب در ارنومکس می‌مانند.</small>
            <button class="earnix-account-primary" name="goal_action" value="setup">ذخیرهٔ هدف</button>
        </form>
    </section>
</div>
