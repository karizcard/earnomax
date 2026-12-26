<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Gold {
    private const SOURCE = 'https://iranbroker.net/gold_platforms/';

    public static function render(): string {
        wp_enqueue_script('earnix-pf');
        $platforms = Earnix_PF_Profiles::dataset('gold_platform');
        $filters_id = wp_unique_id('pf-gold-filters-');
        $list_id = wp_unique_id('pf-gold-list-');
        $guide_id = wp_unique_id('pf-gold-guide-');
        ob_start();
        ?>
        <section class="pf-directory pf-gold-platforms" dir="rtl" lang="fa">
            <header class="pf-intro">
                <h1>پلتفرم‌های خرید و فروش آنلاین طلا</h1>
                <p>کارمزد، حداقل خرید و شعب فیزیکی پلتفرم‌های طلا را در Earnomax کنار هم ببینید.</p>
                <div class="pf-directory-links">
                    <a href="#<?php echo esc_attr($list_id); ?>">مشاهده پلتفرم‌ها</a>
                    <a href="#<?php echo esc_attr($guide_id); ?>">راهنمای بررسی پلتفرم</a>
                </div>
            </header>
            <p class="pf-source">مشخصات، امتیاز و امکانات از <a href="<?php echo esc_url(self::SOURCE); ?>" target="_blank" rel="noopener">فهرست و بررسی‌های ایران‌بروکر</a> گردآوری شده‌اند. شرایط فعلی معامله، تحویل و اعتبار مجوزها را در منابع مربوط بررسی کنید.</p>
            <?php Earnix_PF_Resources::broker_links(); ?>
            <div class="pf-layout">
                <aside class="pf-sidebar" aria-label="فیلترهای پلتفرم طلا">
                    <h2 class="pf-filter-title">فیلترها</h2>
                    <button class="pf-filter-toggle" type="button" aria-controls="<?php echo esc_attr($filters_id); ?>" aria-expanded="false">فیلترها <span aria-hidden="true">⌄</span></button>
                    <div class="pf-filters" id="<?php echo esc_attr($filters_id); ?>">
                        <details class="pf-filter pf-tools" open>
                            <summary>خرید و مراجعه حضوری</summary>
                            <label><input type="checkbox" data-pf-service="lowMinimum"><span>حداقل خرید تا ۱۰۰ هزار تومان</span></label>
                            <label><input type="checkbox" data-pf-service="lowFee"><span>کارمزد تا ۰٫۵ درصد</span></label>
                            <label><input type="checkbox" data-pf-service="hasBranch"><span>دارای شعبه فیزیکی</span></label>
                        </details>
                        <?php self::options('نوع طلای گزارش‌شده', 'gold-product', array_column($platforms, 'products')); ?>
                        <?php self::options('امکانات گزارش‌شده', 'gold-feature', array_column($platforms, 'features')); ?>
                        <details class="pf-filter pf-tools" open>
                            <summary>وضعیت در منبع</summary>
                            <label><input type="checkbox" data-pf-service="listed"><span>پنهان کردن موارد غیرفعال</span></label>
                            <label><input type="checkbox" data-pf-service="popular"><span>پلتفرم‌های پرطرفدار</span></label>
                            <label><input type="checkbox" data-pf-service="trustmark"><span>اینماد گزارش‌شده</span></label>
                        </details>
                        <details class="pf-filter" open>
                            <summary>امتیاز در منبع</summary>
                            <div class="pf-chips" role="group" aria-label="حداقل امتیاز">
                                <?php foreach (['all' => 'همه', 2 => '۲+', 3 => '۳+', 4 => '۴+'] as $value => $label) : ?>
                                    <button type="button" data-pf-rating="<?php echo esc_attr($value); ?>" aria-pressed="<?php echo $value === 'all' ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </details>
                        <button class="pf-reset" type="button" hidden>پاک کردن فیلترها</button>
                    </div>
                </aside>
                <div class="pf-results" id="<?php echo esc_attr($list_id); ?>">
                    <div class="pf-toolbar">
                        <span class="pf-count" aria-live="polite"><?php echo esc_html(Earnix_PF_Render::fa(count($platforms))); ?> نتیجه</span>
                        <input class="pf-name-search" type="search" aria-label="جست‌وجوی نام پلتفرم" placeholder="نام پلتفرم">
                        <div class="pf-sort" role="group" aria-label="مرتب‌سازی">
                            <?php foreach (['featured' => 'ترتیب منبع', 'reviews' => 'بیشترین نظر', 'fee' => 'کمترین کارمزد', 'minimum' => 'کمترین مبلغ خرید'] as $sort => $label) : ?>
                                <button type="button" data-pf-sort="<?php echo esc_attr($sort); ?>" aria-pressed="<?php echo $sort === 'featured' ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="pf-views" role="group" aria-label="نوع نمایش">
                            <button type="button" data-pf-view="list" aria-pressed="true" aria-label="نمای لیست">☰</button>
                            <button type="button" data-pf-view="grid" aria-pressed="false" aria-label="نمای شبکه">▦</button>
                        </div>
                    </div>
                    <div class="pf-comparison" tabindex="-1" hidden aria-live="polite"></div>
                    <div class="pf-cards">
                        <?php foreach ($platforms as $order => $platform) self::card($platform, $order); ?>
                    </div>
                    <p class="pf-empty" <?php if ($platforms) echo 'hidden'; ?>>پلتفرمی با این فیلترها پیدا نشد.</p>
                    <nav class="pf-pagination" aria-label="صفحه‌های فهرست پلتفرم‌ها" hidden></nav>
                </div>
            </div>
            <?php self::resources($platforms, $list_id, $guide_id); ?>
        </section>
        <?php
        return ob_get_clean();
    }

    private static function options(string $label, string $group, array $values): void {
        $options = array_unique(array_merge([], ...$values));
        if (!$options) return;
        ?>
        <details class="pf-filter pf-tools">
            <summary><?php echo esc_html($label); ?></summary>
            <?php foreach ($options as $option) : ?>
                <label><input type="checkbox" data-pf-group="<?php echo esc_attr($group); ?>" value="<?php echo esc_attr($option); ?>"><span><?php echo esc_html($option); ?></span></label>
            <?php endforeach; ?>
        </details>
        <?php
    }

    private static function card(array $platform, int $order): void {
        $review = Earnix_PF_Profiles::source_url($platform['review']);
        $title = $platform['name'];
        $minimum = $platform['minimum'] ?? '';
        $fee = $platform['fee'] ?? '';
        $branches = $platform['branches'] ?? '';
        $minimum_value = $platform['minimum_value'] ?? null;
        $fee_value = $platform['fee_value'] ?? null;
        $inactive = !empty($platform['inactive']);
        $rating = $platform['rating'] ?? '';
        $products = $platform['products'] ?? [];
        $product_label = implode('، ', $products);
        ?>
        <article class="pf-card" data-order="<?php echo esc_attr($order); ?>"
            data-rating="<?php echo esc_attr($rating); ?>" data-reviews="<?php echo esc_attr($platform['reviews'] ?? ''); ?>"
            data-popular="<?php echo (int) !empty($platform['popular']); ?>" data-listed="<?php echo (int) !$inactive; ?>"
            data-low-minimum="<?php echo (int) ($minimum_value !== null && $minimum_value <= 100000); ?>"
            data-low-fee="<?php echo (int) ($fee_value !== null && $fee_value <= 0.5); ?>"
            data-has-branch="<?php echo (int) ((int) $branches > 0); ?>"
            data-trustmark="<?php echo (int) !empty($platform['trustmark']); ?>"
            data-pf-gold-product="<?php echo esc_attr(implode('|', $products)); ?>"
            data-pf-gold-feature="<?php echo esc_attr(implode('|', $platform['features'] ?? [])); ?>"
            data-gold-products="<?php echo esc_attr($product_label); ?>"
            data-gold-minimum="<?php echo esc_attr($minimum); ?>" data-gold-minimum-value="<?php echo esc_attr($minimum_value ?? ''); ?>"
            data-gold-fee="<?php echo esc_attr($fee); ?>" data-gold-fee-value="<?php echo esc_attr($fee_value ?? ''); ?>"
            data-gold-branches="<?php echo esc_attr($branches); ?>"
            data-gold-status="<?php echo $inactive ? 'غیرفعال' : ''; ?>">
            <?php Earnix_PF_Logos::symbol($platform['review'], $title); ?>
            <div class="pf-info">
                <div>
                    <h2 class="pf-name">
                        <a href="<?php echo esc_url($review); ?>"><?php echo esc_html($title); ?></a>
                        <?php if ($inactive) : ?><span class="pf-badge pf-badge-status">غیرفعال در منبع</span><?php endif; ?>
                        <?php if (!empty($platform['popular'])) : ?><span class="pf-badge">پرطرفدار</span><?php endif; ?>
                    </h2>
                    <?php if (!empty($platform['latin'])) : ?><p class="pf-en" dir="ltr"><?php echo esc_html($platform['latin']); ?></p><?php endif; ?>
                </div>
                <div class="pf-card-details">
                    <?php foreach (['حداقل خرید' => $minimum, 'کارمزد معاملات' => $fee, 'شعب فیزیکی' => $branches, 'نوع طلا' => $product_label] as $label => $value) : ?>
                        <?php if ($value !== '') : ?><span><small><?php echo esc_html($label); ?></small><bdi><?php echo esc_html(Earnix_PF_Render::fa($value)); ?></bdi></span><?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="pf-side">
                <div class="pf-score">
                    <div class="pf-rating"><?php if ($rating !== '') : ?><span aria-hidden="true">★</span> <?php echo esc_html(Earnix_PF_Render::fa($rating)); ?><?php else : ?>بدون امتیاز<?php endif; ?></div>
                    <?php if (isset($platform['reviews'])) : ?><div class="pf-reviews"><?php echo esc_html(Earnix_PF_Render::fa($platform['reviews'])); ?> نظر</div><?php endif; ?>
                </div>
                <button class="pf-compare" type="button" aria-pressed="false" aria-label="<?php echo esc_attr('مقایسه ' . $title); ?>">＋ مقایسه</button>
                <div class="pf-actions">
                    <a href="<?php echo esc_url($review); ?>">بررسی پلتفرم</a>
                    <?php if (!$inactive && !empty($platform['website'])) : ?><a class="pf-external" href="<?php echo esc_url($platform['website']); ?>" target="_blank" rel="noopener" data-earnix-category="gold-platforms" data-earnix-item="<?php echo esc_attr(basename(rtrim(wp_parse_url($platform['review'], PHP_URL_PATH) ?: '', '/'))); ?>">سایت پلتفرم</a><?php endif; ?>
                </div>
            </div>
        </article>
        <?php
    }

    private static function resources(array $platforms, string $list_id, string $guide_id): void {
        $index = array_flip(array_column($platforms, 'name'));
        ?>
        <div class="pf-resources">
            <div class="pf-promo-grid">
                <a class="pf-promo pf-promo--compare" href="#<?php echo esc_attr($list_id); ?>">
                    <h2>مقایسه پلتفرم‌های طلا</h2><p>حداقل خرید، کارمزد و تعداد شعب را در یک جدول ببینید.</p><span>بازگشت به فهرست</span>
                </a>
                <a class="pf-promo pf-promo--guide" href="<?php echo esc_url(home_url('/gold-prices/')); ?>">
                    <h2>قیمت طلا و سکه</h2><p>قیمت بازار را در Earnomax دنبال کنید.</p><span>مشاهده قیمت‌ها</span>
                </a>
            </div>
            <section class="pf-resource-panel">
                <h2>مقایسه‌های آماده</h2>
                <div class="pf-quick-pairs">
                    <?php foreach ([['طلاسی', 'ملی گلد'], ['وال گلد', 'طلاین'], ['میلی گلد', 'طلای دیجیتال دیجی کالا']] as [$first, $second]) : ?>
                        <?php if (isset($index[$first], $index[$second])) : ?>
                            <button class="pf-pair" type="button" data-pf-quick-pair="<?php echo esc_attr($index[$first] . '|' . $index[$second]); ?>"><?php echo esc_html($first . ' و ' . $second); ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
            <section class="pf-resource-panel" id="<?php echo esc_attr($guide_id); ?>">
                <h2>پیش از خرید آنلاین طلا چه مواردی را بررسی کنیم؟</h2>
                <div class="pf-directory-guide">
                    <div><h3>مجوز و هویت فروشنده</h3><p>نام صاحب مجوز و دامنهٔ فروشنده را در صفحهٔ استعلام تطبیق دهید. برای بررسی اینماد، روی نشان داخل سایت فروشنده بزنید.</p></div>
                    <div><h3>هزینهٔ کامل معامله</h3><p>قیمت خرید و فروش را در یک زمان مقایسه کنید و کارمزد، هزینهٔ تحویل و مبلغ نهایی را در پیش‌فاکتور ببینید.</p></div>
                    <div><h3>تحویل و تسویه</h3><p>حداقل وزن قابل تحویل، محل و هزینهٔ دریافت و زمان واریز وجه بعد از فروش را در شرایط پلتفرم بررسی کنید.</p></div>
                </div>
                <div class="pf-directory-sources">
                    <a href="https://mojavez.ir/" target="_blank" rel="noopener">درگاه ملی مجوزها</a>
                    <a href="https://enamad.ir/" target="_blank" rel="noopener">سامانه اینماد</a>
                </div>
            </section>
            <section class="pf-resource-panel pf-faq">
                <h2>پرسش‌های رایج</h2>
                <details><summary>چرا کارمزد بعضی پلتفرم‌ها در فهرست خالی است؟</summary><p>فقط کارمزد منتشرشده در فهرست ایران‌بروکر نمایش داده می‌شود. کارمزد نهایی خرید یا فروش را در پیش‌فاکتور پلتفرم ببینید.</p></details>
                <details><summary>حداقل خرید با حداقل تحویل فیزیکی چه فرقی دارد؟</summary><p>حداقل خرید به مبلغ یا وزن لازم برای یک سفارش آنلاین اشاره دارد. حداقل تحویل، وزنی است که پلتفرم برای دریافت طلای فیزیکی تعیین می‌کند.</p></details>
            </section>
        </div>
        <?php
    }
}
