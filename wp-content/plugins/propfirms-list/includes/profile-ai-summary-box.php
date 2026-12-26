<?php

defined('ABSPATH') || exit;
?>
    <aside class="ep-ai-summary" aria-labelledby="ep-ai-summary-title">
        <span class="ep-ai-summary-mark" aria-hidden="true">
            <svg width="23" height="23" viewBox="0 0 24 24" fill="currentColor" focusable="false">
                <path d="M10.5 3.5c.8 4.7 2.2 6.1 7 7-4.8.9-6.2 2.3-7 7-.8-4.7-2.2-6.1-7-7 4.8-.9 6.2-2.3 7-7Z"/>
                <path d="M18.5 2.5c.4 2.2 1.1 2.9 3.3 3.3-2.2.4-2.9 1.1-3.3 3.3-.4-2.2-1.1-2.9-3.3-3.3 2.2-.4 2.9-1.1 3.3-3.3Zm.8 11.8c.4 2.1 1 2.7 3.1 3.1-2.1.4-2.7 1-3.1 3.1-.4-2.1-1-2.7-3.1-3.1 2.1-.4 2.7-1 3.1-3.1Z" opacity=".78"/>
            </svg>
        </span>
        <div class="ep-ai-summary-main">
            <header>
                <h3 id="ep-ai-summary-title">تحلیل هوش مصنوعی دیدگاه‌ها</h3>
                <?php if ($ai_summary) : ?>
                    <span>بر پایهٔ <?php echo esc_html($format($ai_summary['sample'])); ?> دیدگاه تأییدشده</span>
                <?php else : ?>
                    <span>خلاصهٔ دیدگاه‌های تأییدشده با هوش مصنوعی</span>
                <?php endif; ?>
            </header>
            <?php if ($ai_summary) : ?>
                <div class="ep-ai-summary-text"><?php echo wpautop(esc_html($ai_summary['summary'])); ?></div>
                <?php if (!empty($ai_summary['context'])) : ?>
                    <details>
                        <summary>اطلاعات تکمیلی از نمایهٔ مؤسسه</summary>
                        <div class="ep-ai-summary-context"><?php echo wpautop(esc_html($ai_summary['context'])); ?></div>
                    </details>
                <?php endif; ?>
                <time datetime="<?php echo esc_attr(wp_date(DATE_ATOM, $ai_summary['updated'])); ?>">به‌روزرسانی <?php echo esc_html(earnix_solar_timestamp($ai_summary['updated'])); ?></time>
            <?php else : ?>
                <p class="ep-ai-summary-empty"><?php echo $market ? 'خلاصه پس از ثبت و بررسی دیدگاه‌های تأییدشده در دسترس قرار می‌گیرد.' : 'هنوز خلاصه‌ای برای این مؤسسه منتشر نشده است.'; ?></p>
            <?php endif; ?>
        </div>
    </aside>
