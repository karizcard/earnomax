<?php defined('ABSPATH') || exit; ?>

<div class="register-desk">
    <header><p class="editorial-kicker">راهنمای استعلام</p><h1>نهادهای ناظر</h1><p>مرجع درست را بر اساس نام حقوقی طرف قرارداد و حوزهٔ قضایی پیدا کنید؛ بعد مجوز، نوع فعالیت و دامنه را تطبیق دهید.</p></header>
    <section class="register-directory" data-register-directory aria-labelledby="register-title">
        <div class="register-directory__head"><h2 id="register-title">مراجع رسمی</h2><p role="status" data-register-count></p></div>
        <div class="register-directory__filters" hidden data-register-filters>
            <label>جست‌وجو<input type="search" placeholder="مثلاً FCA یا آمریکا"></label>
            <label>حوزهٔ قضایی<select><option value="all">همهٔ حوزه‌ها</option><option value="uk">بریتانیا</option><option value="us">آمریکا</option><option value="au">استرالیا</option><option value="cy">قبرس</option></select></label>
        </div>
        <ul><?php foreach (earnix_editorial_registers() as [$code, $place, $region, $scope, $href]) : ?><li data-register-row="<?php echo esc_attr($region); ?>"><div><bdi><?php echo esc_html($code); ?></bdi><span><?php echo esc_html($place); ?></span></div><p><?php echo esc_html($scope); ?></p><a href="<?php echo esc_url($href); ?>">باز کردن مرجع رسمی <?php echo esc_html($code); ?></a></li><?php endforeach; ?></ul>
    </section>
    <aside class="register-checksheet"><h2>سه تطبیق قبل از اعتماد</h2><dl><div><dt>شخصیت حقوقی</dt><dd>نام داخل قرارداد و شماره مجوز را با نتیجهٔ مرجع مقایسه کنید.</dd></div><div><dt>نوع فعالیت</dt><dd>بررسی کنید مجوز همان خدمتی را پوشش دهد که برای شما ارائه می‌شود.</dd></div><div><dt>نشانی و دامنه</dt><dd>از اطلاعات تماس ثبت‌شده در مرجع کمک بگیرید و هشدار شرکت‌های مشابه را هم ببینید.</dd></div></dl><a href="<?php echo esc_url(earnix_editorial_url('scam-alerts')); ?>">نشانه‌های جعل هویت مالی</a></aside>
</div>
<aside class="editorial-readline"><div><h2>دامنهٔ مجوز را بخوانید</h2><p>ممکن است یک گروه مالی چند شرکت ثبت‌شده داشته باشد. مقررات و مسیر شکایت به شرکت طرف قرارداد، نوع فعالیت و حوزهٔ قضایی بستگی دارد.</p></div><a href="<?php echo esc_url(earnix_editorial_url('compare-financial-institutions')); ?>">فهرست مقایسهٔ مؤسسات</a></aside>
