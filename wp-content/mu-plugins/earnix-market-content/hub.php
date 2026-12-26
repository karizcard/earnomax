<?php defined('ABSPATH') || exit; ?>

<section class="editorial-cover" aria-labelledby="market-cover-title">
    <div class="editorial-cover__story"><p class="editorial-kicker">تحریریهٔ ارنومکس</p><h1 id="market-cover-title">محتوای بازار</h1><p class="editorial-cover__line">از عددِ خبر تا معنای آن</p><p><?php echo esc_html($desk['intro']); ?></p><a class="editorial-button" href="<?php echo esc_url(earnix_editorial_url('market-analysis')); ?>">یک سناریو را بررسی کنید</a></div>
    <img src="<?php echo esc_url(earnix_editorial_photo('editorial-cover.webp')); ?>" width="1200" height="800" alt="" fetchpriority="high">
</section>

<section class="editorial-hub-map" aria-labelledby="editorial-map-title">
    <h2 id="editorial-map-title">از کجا شروع کنیم؟</h2>
    <div>
        <a href="<?php echo esc_url(earnix_editorial_url('financial-news')); ?>"><?php earnix_editorial_icon('megaphone'); ?><strong>چه اتفاقی افتاده؟</strong><span>مرور فارسی و اطلاعیه‌های رسمی</span></a>
        <a href="<?php echo esc_url(earnix_editorial_url('magazine')); ?>"><?php earnix_editorial_icon('book'); ?><strong>چطور بهتر بخوانم؟</strong><span>راهنماهای معامله، هزینه و ریسک</span></a>
        <a href="<?php echo esc_url(earnix_editorial_url('market-analysis')); ?>"><?php earnix_editorial_icon('chart-line'); ?><strong>کدام فرضیه را بسنجیم؟</strong><span>سناریوهای قابل‌آزمون برای چهار بازار</span></a>
        <a href="<?php echo esc_url(earnix_editorial_url('scam-alerts')); ?>"><?php earnix_editorial_icon('shield'); ?><strong>کدام نشانه جدی است؟</strong><span>بررسی پیام و پیشنهاد مشکوک</span></a>
        <a href="<?php echo esc_url(earnix_editorial_url('regulators')); ?>"><?php earnix_editorial_icon('bank'); ?><strong>مجوز را کجا بررسی کنم؟</strong><span>مسیر استعلام از مراجع رسمی</span></a>
    </div>
</section>

<aside class="editorial-readline"><div><h2>خبر را با سه سؤال بخوانید</h2><p>چه نهادی آن را منتشر کرده؟ مربوط به کدام تاریخ و دورهٔ آماری است؟ چه شاهدی برداشت اولیه را تغییر می‌دهد؟</p></div><a href="<?php echo esc_url(earnix_editorial_url('editorial-policy')); ?>">سیاست تحریریهٔ ارنومکس</a></aside>
