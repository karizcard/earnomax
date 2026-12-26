<?php
defined('ABSPATH') || exit;
?>
<dialog id="earnix-click-dialog" dir="rtl" lang="fa" aria-labelledby="earnix-click-dialog-title">
    <form method="dialog">
        <div class="earnix-click-dialog-head">
            <h2 id="earnix-click-dialog-title">ادامه به سایت مؤسسه</h2>
            <button type="button" data-close aria-label="بستن">×</button>
        </div>
        <p data-status role="status" hidden></p>
        <fieldset data-fields>
            <label>نام و نام خانوادگی<input type="text" name="person_name" autocomplete="name" maxlength="120" required></label>
            <label>شماره موبایل<input type="tel" name="mobile" dir="ltr" inputmode="tel" autocomplete="tel" placeholder="۰۹xxxxxxxxx" maxlength="22" required></label>
            <p>با انتخاب «ثبت و ادامه»، رضایت می‌دهید ارنومکس نام و شماره موبایل شما را همراه این کلیک برای گزارش بازدید ذخیره و استفاده کند. ثبت فرم برای بازدیدهای بعدی در همین تب به خاطر سپرده می‌شود.
                <?php if ($privacy_url) : ?><a href="<?php echo esc_url($privacy_url); ?>" target="_blank" rel="noopener">حریم خصوصی</a><?php endif; ?>
            </p>
            <button type="submit" class="earnix-click-submit">ثبت و ادامه</button>
            <button type="button" data-skip hidden>ادامه بدون ثبت</button>
        </fieldset>
    </form>
</dialog>
