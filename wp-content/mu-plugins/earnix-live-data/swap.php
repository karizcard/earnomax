<?php defined('ABSPATH') || exit; ?>

<div class="swap-workshop" data-receipt="swap">
    <section class="swap-inputs" aria-labelledby="swap-page-title">
        <p>هزینهٔ اجرای سفارش و نگهداری موقعیت</p><h1 id="swap-page-title">سوآپ و کمیسیون</h1><p>نرخ سوآپ را از مشخصات نماد و برای جهت موقعیت خود بردارید. اعداد پیش‌فرض یک نمونهٔ آموزشی دلاری‌اند.</p>
        <div class="swap-inputs__fields">
            <label>حجم موقعیت (لات)<input data-input="lots" type="text" inputmode="decimal" dir="ltr" value="0.2" disabled></label>
            <label>سوآپ شبانه برای یک لات<input data-input="swap" type="text" inputmode="decimal" dir="ltr" value="-4.5" disabled><small>بستانکاری مثبت، بدهی منفی. به ارز حساب.</small></label>
            <label>تعداد شب‌های مشمول<input data-input="nights" type="text" inputmode="numeric" dir="ltr" value="3" disabled><small>شب چندبرابر را طبق ضریب اعلام‌شده بشمارید.</small></label>
            <label>کمیسیون هر سمت برای یک لات<input data-input="fee" type="text" inputmode="decimal" dir="ltr" value="3.5" disabled></label>
        </div>
    </section>
    <section class="swap-receipt" aria-labelledby="swap-receipt-title">
        <p>برآورد به ارز حساب</p><h2 id="swap-receipt-title">صورت‌حساب موقعیت</h2>
        <dl><div><dt>کمیسیون رفت‌وبرگشت</dt><dd><output data-out="fee">۱٫۴۰</output></dd></div><div><dt>سوآپ خالص</dt><dd><output data-out="swap">−۲٫۷۰</output></dd></div></dl>
        <div class="swap-receipt__total"><span>هزینهٔ خالص</span><output data-out="result" role="status">۴٫۱۰</output></div>
        <p data-out="note">اسپرد و لغزش قیمت جداگانه محاسبه می‌شوند.</p>
    </section>
</div>

<div class="live-split-note">
    <article><h2>سوآپ را از کدام ستون بخوانم؟</h2><p>سوآپ لانگ و شورت می‌تواند متفاوت باشد. اگر ستون قرارداد بر حسب پوینت یا درصد سالانه است، ابتدا آن را طبق روش بروکر به مبلغ برای یک لات و یک شب تبدیل کنید.</p></article>
    <article><h2>کمیسیون یک طرف یا رفت‌وبرگشت؟</h2><p>این ابزار ورودی کمیسیون را برای یک سمت می‌گیرد و دو برابر می‌کند. اگر بروکر نرخ رفت‌وبرگشت را اعلام کرده، نصف آن را وارد کنید. حداقل کارمزد و نرخ پلکانی را جداگانه در نظر بگیرید.</p></article>
</div>
<?php earnix_live_sources([['راهنمای رسمی هزینهٔ نگهداری OANDA', 'https://www.oanda.com/us-en/trading/financing-fees/'], ['دیدن اسپرد بازار', earnix_live_url('spreads')]]); ?>
