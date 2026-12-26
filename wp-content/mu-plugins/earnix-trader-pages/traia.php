<?php defined('ABSPATH') || exit; ?>

<section class="trader-hero" aria-labelledby="trader-title">
    <div class="trader-hero__copy">
        <p class="trader-hero__label"><?php $earnix_icon('lightbulb'); ?> راهنمای ارنومکس برای ترایا</p>
        <h1 id="trader-title">پشت هر معامله، یک تصمیم هست.</h1>
        <p>ترایا فضای کاری جداگانه‌ای برای ژورنال، چک‌لیست و تحلیل رفتار معاملاتی حساب‌های متاتریدر است. اینجا می‌توانید با کاربردش آشنا شوید و یک نمونهٔ سادهٔ ژورنال را امتحان کنید.</p>
        <div class="trader-hero__actions">
            <a class="trader-button" href="https://traia.ir/">رفتن به وب‌سایت رسمی ترایا</a>
            <a class="trader-button trader-button--outline" href="#traia-workflow">مسیر ثبت و مرور معامله</a>
        </div>
    </div>
    <section class="traia-journal" data-traia-demo aria-labelledby="traia-demo-title">
        <div class="traia-journal__heading">
            <div><p>نمونهٔ آموزشی ارنومکس</p><h2 id="traia-demo-title">مرور یک معامله</h2></div>
            <span class="traia-journal__icon"><?php $earnix_icon('book-alt'); ?></span>
        </div>
        <p class="traia-journal__description">نسبت نتیجهٔ معامله به ریسک اولیه را با رقم‌های فرضی ببینید.</p>
        <div class="traia-journal__inputs">
            <label>ریسک اولیه (دلار)<input data-traia-risk type="number" inputmode="decimal" min="0.01" step="0.01" value="50" dir="ltr" disabled></label>
            <label>سود یا زیان خالص (دلار)<input data-traia-result type="number" inputmode="decimal" step="0.01" value="75" dir="ltr" disabled></label>
        </div>
        <div class="traia-journal__output">
            <div><strong>نتیجه به واحد ریسک</strong><p data-traia-caption>سود خالص تقسیم بر ریسک اولیه</p></div>
            <output data-traia-output dir="ltr">+۱٫۵ R</output>
        </div>
        <p class="traia-journal__note">ورودی‌ها در همین صفحه محاسبه می‌شوند.</p>
    </section>
</section>

<section class="trader-section traia-flow" id="traia-workflow" aria-labelledby="traia-workflow-title">
    <div class="trader-section__heading"><h2 id="traia-workflow-title">از برنامه تا مرور</h2><p>در ژورنال معاملاتی، دلیل تصمیم و نحوهٔ اجرای آن را کنار نتیجه ثبت کنید.</p></div>
    <ol class="traia-flow__steps">
        <li><span>پیش از ورود</span><h3>طرح را مشخص کنید</h3><p>دلیل ورود، شرط باطل شدن ایده، ریسک اولیه و رویداد مهم نزدیک را یادداشت کنید.</p></li>
        <li><span>بعد از خروج</span><h3>اجرای واقعی را ثبت کنید</h3><p>قیمت خروج، هزینه‌ها و سود یا زیان خالص را ثبت کنید. اگر از برنامه فاصله گرفتید، دلیل را هم بنویسید.</p></li>
        <li><span>در مرور دوره‌ای</span><h3>یک الگوی تکراری پیدا کنید</h3><p>معامله‌های مشابه را کنار هم ببینید و تصمیم بگیرید کدام بخش از چک‌لیست نیاز به بازنگری دارد.</p></li>
    </ol>
</section>

<section class="trader-band" aria-labelledby="traia-official-title">
    <div><h2 id="traia-official-title">حساب متاتریدر دارید؟</h2><p>برای امکانات اتصال به MT4 یا MT5، قابلیت‌های ژورنال، جزئیات دسترسی به حساب و شرایط استفاده، راهنمای رسمی ارائه‌دهنده را بخوانید.</p></div>
    <a class="trader-button trader-button--light" href="https://traia.ir/">بررسی امکانات و شروع در ترایا</a>
</section>
