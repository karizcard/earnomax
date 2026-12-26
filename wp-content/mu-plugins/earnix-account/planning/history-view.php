<?php
defined('ABSPATH') || exit;

$history_user = get_current_user_id();
$history_url = Earnix_Account::url(Earnix_Account::ASSESSMENT_HISTORY);
$planning_url = Earnix_Account::url(Earnix_Account::FINANCIAL_PLANNING);
$history_page = max(1, earnix_plan_id($_GET['assessment_page'] ?? 0));
$migration = earnix_plan_migrate($history_user);
$query_args = ['posts_per_page' => 12, 'paged' => $history_page];
$history = is_wp_error($migration) ? null : earnix_plan_lookup($history_user, $query_args);
if ($history && $history_page > 1 && !$history->have_posts()) {
    $history_page = 1;
    $history = earnix_plan_lookup($history_user, ['paged' => 1] + $query_args);
}
$history_status = $_GET['assessment_status'] ?? '';
$history_notice = match ($history_status) {
    'deleted' => 'ارزیابی حذف شد.',
    'error' => 'حذف ارزیابی انجام نشد. دوباره تلاش کنید.',
    default => '',
};
$persian_digits = static fn($value) => strtr((string) $value, array_combine(range(0, 9), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']));
$history_timezone = new DateTimeZone('Asia/Tehran');
[, , $goal_fields] = earnix_plan_form()[1];
$goal_labels = $goal_fields['goal'][2];
$market_icons = [
    'gold' => 'money-alt', 'currency' => 'translation', 'stocks' => 'chart-line',
    'fixed_income' => 'chart-bar', 'deposit' => 'bank', 'property' => 'admin-home', 'crypto' => 'chart-area',
];
?>
<section class="earnix-plan earnix-plan-history" dir="rtl" data-earnix-plan-history>
    <header class="earnix-plan-card earnix-plan-history-header">
        <span class="earnix-plan-history-emblem dashicons dashicons-backup" aria-hidden="true"></span>
        <div>
            <h1>تاریخچهٔ ارزیابی من</h1>
            <p>نتیجه‌ها و پیش‌نویس‌های ارزیابی‌تان را اینجا پیدا کنید.</p>
        </div>
        <a class="earnix-plan-secondary" href="<?php echo esc_url($planning_url); ?>">برنامه‌ریزی مالی من <span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></a>
    </header>

    <?php if ($history_notice) : ?>
        <p class="earnix-plan-feedback<?php echo $history_status === 'error' ? ' is-error' : ''; ?>" role="status"><?php echo esc_html($history_notice); ?></p>
    <?php endif; ?>

    <?php if (!$history || !$history->have_posts()) : ?>
        <div class="earnix-plan-card earnix-plan-history-empty">
            <span class="earnix-plan-history-emblem dashicons dashicons-<?php echo $history ? 'list-view' : 'warning'; ?>" aria-hidden="true"></span>
            <h2><?php echo $history ? 'هنوز ارزیابی‌ای ثبت نکرده‌اید' : 'تاریخچه فعلاً در دسترس نیست'; ?></h2>
            <?php if ($history) : ?>
                <p>از صفحهٔ برنامه‌ریزی مالی، یک ارزیابی جدید شروع کنید.</p>
            <?php else : ?>
                <a class="earnix-plan-secondary" href="<?php echo esc_url($history_url); ?>">تلاش دوباره</a>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="earnix-plan-card earnix-plan-history-list">
            <div class="earnix-plan-history-table" role="region" aria-label="جدول تاریخچهٔ ارزیابی‌ها" tabindex="0">
                <table>
                    <caption class="screen-reader-text">فهرست ارزیابی‌ها، از تازه‌ترین</caption>
                    <thead>
                        <tr>
                            <th scope="col">عنوان ارزیابی</th>
                            <th scope="col">وضعیت</th>
                            <th scope="col">پیشنهاد</th>
                            <th scope="col">تاریخ ثبت</th>
                            <th scope="col">آخرین به‌روزرسانی</th>
                            <th scope="col">عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($history->posts as $assessment) :
                        $saved = earnix_plan_state($assessment);
                        $report = $saved['result']['data'] ?? null;
                        $market = $report['primary'] ?? '';
                        $paused = ($report['readiness'] ?? '') === 'pause';
                        $tone = isset($market_icons[$market]) ? $market : (!$report ? 'draft' : ($paused ? 'pause' : 'limited'));
                        $recommendation_icon = $market_icons[$market] ?? ($paused ? 'shield' : 'info-outline');
                        $recommendation = EARNIX_PLAN_MARKETS[$market] ?? (
                            $paused ? 'اولویت با آمادگی مالی' : 'بازار اول تعیین نشده'
                        );
                        $draft_profile = $saved['draft']['profile'] ?? null;
                        $result_profile = $saved['result']['profile'] ?? null;
                        $profile = $draft_profile ?? $result_profile ?? [];
                        $pending = $report && $draft_profile !== null && $draft_profile !== $result_profile;
                        $status = !$report ? 'draft' : ($pending ? 'pending' : 'ready');
                        $status_label = match ($status) {
                            'draft' => 'پیش‌نویس',
                            'pending' => 'ویرایش در انتظار تحلیل',
                            'ready' => 'آمادهٔ مشاهده',
                        };
                        $title = $goal_labels[$profile['goal'] ?? ''] ?? 'ارزیابی مالی';
                        $summary = [];
                        if (isset($profile['capital'])) {
                            $summary[] = $persian_digits(number_format_i18n($profile['capital'])) . ' تومان';
                        }
                        if (isset($profile['months'])) {
                            $summary[] = $persian_digits($profile['months']) . ' ماه';
                        }
                        $assessment_url = add_query_arg('assessment', $assessment->ID, $planning_url);
                        $result_url = add_query_arg('result', 1, $assessment_url);
                        $timestamp = get_post_timestamp($assessment);
                        $modified = get_post_timestamp($assessment, 'modified') ?: $timestamp;
                        ?>
                        <tr data-history-tone="<?php echo esc_attr($tone); ?>">
                            <td>
                                <strong><?php echo esc_html($title); ?></strong>
                                <?php if ($summary) : ?><small class="earnix-plan-history-detail"><?php echo esc_html(implode(' · ', $summary)); ?></small><?php endif; ?>
                            </td>
                            <td><span class="earnix-plan-history-status" data-status="<?php echo esc_attr($status); ?>"><?php echo esc_html($status_label); ?></span></td>
                            <td>
                                <?php if ($report) : ?>
                                    <div class="earnix-plan-history-offer">
                                        <span class="earnix-plan-history-market-icon dashicons dashicons-<?php echo esc_attr($recommendation_icon); ?>" aria-hidden="true"></span>
                                        <a class="earnix-plan-history-recommendation" href="<?php echo esc_url($result_url); ?>"><?php echo esc_html($recommendation); ?></a>
                                    </div>
                                <?php else : ?>
                                    <span class="earnix-plan-history-detail">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($timestamp) : ?>
                                    <time datetime="<?php echo esc_attr(gmdate(DATE_ATOM, $timestamp)); ?>"><?php echo esc_html(earnix_solar_timestamp($timestamp, $history_timezone)); ?></time>
                                <?php else : ?>—<?php endif; ?>
                            </td>
                            <td>
                                <?php if ($modified) : ?>
                                    <time datetime="<?php echo esc_attr(gmdate(DATE_ATOM, $modified)); ?>">
                                        <?php echo esc_html(earnix_solar_timestamp($modified, $history_timezone)); ?>
                                        <small class="earnix-plan-history-detail"><?php echo esc_html($persian_digits(wp_date('H:i', $modified, $history_timezone))); ?></small>
                                    </time>
                                <?php else : ?>—<?php endif; ?>
                            </td>
                            <td>
                                <div class="earnix-plan-history-actions">
                                    <?php if ($report) : ?>
                                        <a href="<?php echo esc_url($result_url); ?>" class="earnix-plan-history-icon" data-plan-open title="مشاهدهٔ نتیجه" aria-label="مشاهدهٔ نتیجه"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></a>
                                    <?php endif; ?>
                                    <?php $edit_label = $status === 'ready' ? 'ویرایش ارزیابی' : 'ادامهٔ ارزیابی'; ?>
                                    <a href="<?php echo esc_url(add_query_arg('edit', 1, $assessment_url)); ?>" class="earnix-plan-history-icon" data-plan-open title="<?php echo esc_attr($edit_label); ?>" aria-label="<?php echo esc_attr($edit_label); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></a>
                                    <form method="post" action="<?php echo esc_url($history_url); ?>" data-plan-delete-form>
                                        <?php wp_nonce_field('earnix_plan_delete_' . $assessment->ID, '_earnix_plan_nonce', false); ?>
                                        <input type="hidden" name="earnix_plan_delete" value="<?php echo esc_attr($assessment->ID); ?>">
                                        <button type="button" class="earnix-plan-history-icon earnix-plan-history-delete" title="حذف ارزیابی" aria-label="حذف ارزیابی" data-plan-delete disabled><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($history->max_num_pages > 1) : ?>
                <nav class="earnix-plan-history-pagination" aria-label="صفحه‌های تاریخچه">
                    <?php if ($history_page > 1) : ?><a class="earnix-plan-secondary" href="<?php echo esc_url(add_query_arg('assessment_page', $history_page - 1, $history_url)); ?>">قبلی</a><?php endif; ?>
                    <span><?php echo esc_html(sprintf('صفحهٔ %s از %s', $persian_digits($history_page), $persian_digits($history->max_num_pages))); ?></span>
                    <?php if ($history_page < $history->max_num_pages) : ?><a class="earnix-plan-secondary" href="<?php echo esc_url(add_query_arg('assessment_page', $history_page + 1, $history_url)); ?>">بعدی</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
        <dialog class="earnix-plan-card earnix-plan-history-dialog" aria-labelledby="earnix-plan-delete-heading" aria-describedby="earnix-plan-delete-message" data-plan-delete-dialog>
            <form method="dialog">
                <h2 id="earnix-plan-delete-heading">این ارزیابی حذف شود؟</h2>
                <p id="earnix-plan-delete-message">پاسخ‌ها و نتیجهٔ این ارزیابی از تاریخچه‌تان برداشته می‌شوند.</p>
                <div class="earnix-plan-actions">
                    <button class="earnix-plan-secondary" value="cancel" autofocus>انصراف</button>
                    <button class="earnix-plan-history-confirm" value="delete">حذف ارزیابی</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</section>
