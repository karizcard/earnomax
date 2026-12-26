<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/components.php';

$institution_hub = earnix_tools_current();
$categories = require __DIR__ . '/institution-categories.php';

$questions = [
    ['چطور اعتبار یک مؤسسهٔ مالی را بررسی کنیم؟', 'نام حقوقی و شمارهٔ مجوز را از قرارداد بردارید و در سامانهٔ ناظر همان حوزه جست‌وجو کنید. دامنه، اطلاعات تماس، وضعیت مجوز و نوع فعالیت مجاز را هم با اطلاعات رسمی تطبیق دهید.'],
    ['فرق بروکر و پراپ‌فرم چیست؟', 'بروکر دسترسی به معاملات را فراهم می‌کند. پراپ‌فرم معمولاً برنامهٔ ارزیابی معامله‌گر ارائه می‌کند و قواعد حساب و پرداخت پاداش را در شرایط همان طرح توضیح می‌دهد. قبل از خرید، نوع حساب و قوانین افت سرمایه را بخوانید.'],
    ['صندوق طلا با خرید طلا در یک پلتفرم چه تفاوتی دارد؟', 'در صندوق طلا واحد سرمایه‌گذاری می‌خرید و جزئیات دارایی‌ها را در مدارک صندوق می‌بینید. در پلتفرم طلا، قرارداد ارائه‌دهنده شرایط مالکیت، نگهداری و تحویل فیزیکی را مشخص می‌کند.'],
];

get_header();
?>
<main id="content" class="earnix-tools institution-hub" dir="rtl">
    <div class="earnix-tools__shell">
        <header class="earnix-tools__hero institution-hub__hero">
            <div class="earnix-tools__hero-copy">
                <h1><?php echo esc_html($institution_hub['name']); ?></h1>
                <p class="earnix-tools__hero-intro"><?php echo esc_html($institution_hub['intro']); ?></p>
                <div class="earnix-tools__actions">
                    <a class="earnix-tools__action" href="#institution-categories">مشاهدهٔ دسته‌بندی‌ها</a>
                    <a class="earnix-tools__action earnix-tools__action--quiet" href="#institution-checks">معیارهای بررسی</a>
                </div>
            </div>
            <aside class="institution-hub__verify" aria-labelledby="institution-verify-title">
                <h2 id="institution-verify-title">پیش از افتتاح حساب</h2>
                <p>نام شرکت طرف قرارداد و نوع خدمت مجاز را از مرجع ناظر همان بازار بررسی کنید.</p>
                <a href="<?php echo esc_url(earnix_tools_url('regulators')); ?>">مراجع رسمی استعلام مجوز</a>
            </aside>
        </header>

        <section class="institution-hub__section" id="institution-categories" aria-labelledby="institution-categories-title">
            <h2 id="institution-categories-title">فهرست مؤسسات بر اساس نوع خدمت</h2>
            <ul class="institution-hub__grid" role="list">
                <?php foreach ($categories as [$slug, $title, $image, $description]) : ?>
                    <li>
                        <a class="institution-hub__card" href="<?php echo esc_url(earnix_tools_url($slug)); ?>">
                            <img src="<?php echo esc_url(plugins_url('propfirms-list/assets/images/profiles/' . $image)); ?>" alt="" loading="lazy" decoding="async">
                            <div><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($description); ?></p></div>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section id="institution-checks" class="institution-hub__section institution-hub__checks" aria-labelledby="institution-checks-title">
            <h2 id="institution-checks-title">برای مقایسهٔ مؤسسات مالی چه چیزهایی را بررسی کنیم؟</h2>
            <dl class="institution-hub__grid">
                <div><dt>هویت و مجوز</dt><dd>نام دقیق شرکت، دامنهٔ رسمی و فعالیت مجاز را با اطلاعات نهاد ناظر تطبیق دهید. در فارکس ممکن است برند و شرکت طرف قرارداد نام‌های متفاوتی داشته باشند.</dd></div>
                <div><dt>هزینهٔ واقعی استفاده</dt><dd>برای مبلغ و حجم یکسان، مجموع کارمزد معامله، اسپرد، تبدیل ارز و برداشت را حساب کنید. برای پراپ‌فرم، هزینهٔ چالش و شرایط بازپرداخت آن را هم بخوانید.</dd></div>
                <div><dt>دسترسی و خروج</dt><dd>پذیرش محل اقامت، مدارک احراز هویت، سقف و زمان برداشت و مسیر ثبت شکایت را قبل از پرداخت از شرایط رسمی ارائه‌دهنده پیدا کنید.</dd></div>
            </dl>
            <?php earnix_tools_source_links([
                ['راهنمای مقایسهٔ مؤسسات مالی', 'معیارهای مقایسه برای خدمات مختلف', earnix_tools_url('compare-financial-institutions')],
                ['هشدارهای کلاهبرداری', 'نشانه‌های جعل هویت و پیشنهادهای مشکوک', earnix_tools_url('scam-alerts')],
                ['سیاست تحریریهٔ ارنومکس', 'روش انتشار، بررسی منابع و گزارش خطا', earnix_tools_url('editorial-policy')],
            ]); ?>
        </section>

        <section class="institution-hub__section earnix-tools__faq" aria-labelledby="institution-faq-title">
            <h2 id="institution-faq-title">پرسش‌های متداول دربارهٔ مؤسسات مالی</h2>
            <?php foreach ($questions as [$question, $answer]) : ?>
                <details><summary><?php echo esc_html($question); ?></summary><p><?php echo esc_html($answer); ?></p></details>
            <?php endforeach; ?>
        </section>
    </div>
</main>
<?php get_footer(); ?>
