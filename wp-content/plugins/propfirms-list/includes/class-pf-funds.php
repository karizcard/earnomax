<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Funds {
    private const SOURCE = 'https://iranbroker.net/funds/';

    public static function render(): string {
        wp_enqueue_script('earnix-pf');
        $funds = Earnix_PF_Profiles::dataset('funds');
        $types = array_count_values(array_filter(array_column($funds, 'type')));
        arsort($types);
        $filters_id = wp_unique_id('pf-fund-filters-');
        $list_id = wp_unique_id('pf-fund-list-');
        $guide_id = wp_unique_id('pf-fund-guide-');
        ob_start();
        ?>
        <section class="pf-directory pf-funds" dir="rtl" lang="fa">
            <header class="pf-intro">
                <h1>صندوق‌های سرمایه‌گذاری ایران</h1>
                <p>صندوق‌های درآمد ثابت، سهامی و کالایی را پیدا کنید و مشخصات و مدیر صندوق‌ها را کنار هم ببینید.</p>
                <div class="pf-directory-links">
                    <a href="#<?php echo esc_attr($list_id); ?>">مشاهده صندوق‌ها</a>
                    <a href="#<?php echo esc_attr($guide_id); ?>">راهنمای مقایسه</a>
                </div>
            </header>
            <p class="pf-source">این فهرست شامل صندوق‌های قابل‌استخراج از نسخه‌های در دسترس <a href="<?php echo esc_url(self::SOURCE); ?>" target="_blank" rel="noopener">ایران‌بروکر</a> است. برای بازده، NAV و کارمزد به منابع پایین صفحه مراجعه کنید.</p>
            <?php Earnix_PF_Resources::broker_links(); ?>
            <div class="pf-layout">
                <aside class="pf-sidebar" aria-label="فیلترهای صندوق">
                    <h2 class="pf-filter-title">فیلترها</h2>
                    <button class="pf-filter-toggle" type="button" aria-controls="<?php echo esc_attr($filters_id); ?>" aria-expanded="false">فیلترها <span aria-hidden="true">⌄</span></button>
                    <div class="pf-filters" id="<?php echo esc_attr($filters_id); ?>">
                        <details class="pf-filter pf-tools" open>
                            <summary>نوع صندوق</summary>
                            <div class="pf-option-list">
                                <?php foreach ($types as $type => $count) : ?>
                                    <label><input type="checkbox" data-pf-group="fund-type" value="<?php echo esc_attr($type); ?>"><span><?php echo esc_html($type); ?> <small><?php echo esc_html(Earnix_PF_Render::fa($count)); ?></small></span></label>
                                <?php endforeach; ?>
                            </div>
                        </details>
                        <?php $trade_options = array_unique(array_filter(array_column($funds, 'trade'))); ?>
                        <?php if ($trade_options) : ?>
                            <details class="pf-filter pf-tools" open>
                                <summary>شیوه معامله ثبت‌شده</summary>
                                <?php foreach ($trade_options as $trade) : ?>
                                    <label><input type="checkbox" data-pf-group="fund-trade" value="<?php echo esc_attr($trade); ?>"><span><?php echo esc_html($trade); ?></span></label>
                                <?php endforeach; ?>
                            </details>
                        <?php endif; ?>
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
                        <span class="pf-count" aria-live="polite"><?php echo esc_html(Earnix_PF_Render::fa(count($funds))); ?> نتیجه</span>
                        <input class="pf-name-search" type="search" aria-label="جست‌وجوی نام یا مدیر صندوق" placeholder="نام یا مدیر صندوق">
                        <div class="pf-sort" role="group" aria-label="مرتب‌سازی">
                            <button type="button" data-pf-sort="featured" aria-pressed="true">ترتیب منبع</button>
                            <button type="button" data-pf-sort="popular" aria-pressed="false">پرطرفدارترین</button>
                            <button type="button" data-pf-sort="reviews" aria-pressed="false">بیشترین نظر</button>
                        </div>
                        <div class="pf-views" role="group" aria-label="نوع نمایش">
                            <button type="button" data-pf-view="list" aria-pressed="true" aria-label="نمای لیست">☰</button>
                            <button type="button" data-pf-view="grid" aria-pressed="false" aria-label="نمای شبکه">▦</button>
                        </div>
                    </div>
                    <div class="pf-comparison" tabindex="-1" hidden aria-live="polite"></div>
                    <div class="pf-cards">
                        <?php foreach ($funds as $order => $fund) self::card($fund, $order); ?>
                    </div>
                    <p class="pf-empty" <?php if ($funds) echo 'hidden'; ?>>صندوقی با این فیلترها پیدا نشد.</p>
                    <nav class="pf-pagination" aria-label="صفحه‌های فهرست صندوق‌ها" hidden></nav>
                </div>
            </div>
            <?php self::resources($funds, $list_id, $guide_id); ?>
        </section>
        <?php
        return ob_get_clean();
    }

    private static function card(array $fund, int $order): void {
        $review = Earnix_PF_Profiles::source_url($fund['review']);
        $title = $fund['name'];
        $type = $fund['type'] ?? '';
        $date = $fund['date'] ?? '';
        $manager = $fund['manager'] ?? '';
        $trade = $fund['trade'] ?? '';
        $rating = $fund['rating'] ?? '';
        ?>
        <article class="pf-card" data-order="<?php echo esc_attr($order); ?>"
            data-rating="<?php echo esc_attr($rating); ?>" data-reviews="<?php echo esc_attr($fund['reviews'] ?? ''); ?>"
            data-popular="<?php echo (int) !empty($fund['popular']); ?>"
            data-pf-fund-type="<?php echo esc_attr($type); ?>" data-fund-date="<?php echo esc_attr($date); ?>" data-fund-date-label="<?php echo esc_attr(earnix_solar_stored_label($date)); ?>"
            data-fund-manager="<?php echo esc_attr($manager); ?>" data-pf-fund-trade="<?php echo esc_attr($trade); ?>">
            <?php Earnix_PF_Logos::symbol($fund['review'], $title); ?>
            <div class="pf-info">
                <div>
                    <h2 class="pf-name">
                        <a href="<?php echo esc_url($review); ?>"><?php echo esc_html($title); ?></a>
                        <?php if (!empty($fund['popular'])) : ?><span class="pf-badge">پرطرفدار</span><?php endif; ?>
                    </h2>
                    <?php if (!empty($fund['latin'])) : ?><p class="pf-en" dir="ltr"><?php echo esc_html($fund['latin']); ?></p><?php endif; ?>
                </div>
                <div class="pf-card-details">
                    <?php foreach (['نوع صندوق' => $type, 'آغاز فعالیت' => earnix_solar_stored_label($date), 'مدیر صندوق' => $manager, 'شیوه معامله' => $trade] as $label => $value) : ?>
                        <?php if ($value !== '') : ?><span><small><?php echo esc_html($label); ?></small><bdi><?php echo esc_html($value); ?></bdi></span><?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="pf-side">
                <div class="pf-score">
                    <div class="pf-rating"><?php if ($rating !== '') : ?><span aria-hidden="true">★</span> <?php echo esc_html(Earnix_PF_Render::fa($rating)); ?><?php else : ?>بدون امتیاز<?php endif; ?></div>
                    <?php if (isset($fund['reviews'])) : ?><div class="pf-reviews"><?php echo esc_html(Earnix_PF_Render::fa($fund['reviews'])); ?> نظر</div><?php endif; ?>
                </div>
                <button class="pf-compare" type="button" aria-pressed="false" aria-label="<?php echo esc_attr('مقایسه ' . $title); ?>">＋ مقایسه</button>
                <div class="pf-actions">
                    <a href="<?php echo esc_url($review); ?>">بررسی صندوق</a>
                    <?php if (!empty($fund['website'])) : ?><a class="pf-external" href="<?php echo esc_url($fund['website']); ?>" target="_blank" rel="noopener" data-earnix-category="investment-funds" data-earnix-item="<?php echo esc_attr(basename(rtrim(wp_parse_url($fund['review'], PHP_URL_PATH) ?: '', '/'))); ?>">سایت صندوق</a><?php endif; ?>
                </div>
            </div>
        </article>
        <?php
    }

    private static function resources(array $funds, string $list_id, string $guide_id): void {
        $index = array_flip(array_column($funds, 'name'));
        ?>
        <div class="pf-resources">
            <div class="pf-promo-grid">
                <a class="pf-promo pf-promo--compare" href="#<?php echo esc_attr($list_id); ?>">
                    <h2>مقایسه صندوق‌ها</h2><p>نوع، مدیر و شیوه معامله را در یک جدول ببینید.</p><span>بازگشت به فهرست</span>
                </a>
                <a class="pf-promo pf-promo--guide" href="https://www.fipiran.com/" target="_blank" rel="noopener">
                    <h2>بازده و NAV صندوق‌ها</h2><p>داده‌های عملکرد و ارزش خالص دارایی را در فیپیران بررسی کنید.</p><span>مشاهده فیپیران</span>
                </a>
            </div>
            <section class="pf-resource-panel">
                <h2>مقایسه‌های آماده</h2>
                <div class="pf-quick-pairs">
                    <?php foreach ([['عیار', 'کهربا'], ['یاقوت', 'همای آگاه'], ['مثقال', 'طلای کیان']] as [$first, $second]) : ?>
                        <?php if (isset($index[$first], $index[$second])) : ?>
                            <button class="pf-pair" type="button" data-pf-quick-pair="<?php echo esc_attr($index[$first] . '|' . $index[$second]); ?>"><?php echo esc_html($first . ' و ' . $second); ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
            <section class="pf-resource-panel" id="<?php echo esc_attr($guide_id); ?>">
                <h2>برای مقایسه صندوق‌ها چه چیزهایی را بررسی کنیم؟</h2>
                <div class="pf-directory-guide">
                    <div><h3>بازده در بازه یکسان</h3><p>عملکرد صندوق‌های هم‌نوع را در دوره‌های یکسان مقایسه کنید و سهم سود نقدی را در بازده کل در نظر بگیرید.</p></div>
                    <div><h3>قیمت معامله و NAV</h3><p>برای صندوق‌های قابل معامله، قیمت بازار می‌تواند از ارزش خالص دارایی به ازای هر واحد فاصله بگیرد. تاریخ محاسبه NAV را هم بررسی کنید.</p></div>
                    <div><h3>هزینه و نقدشوندگی</h3><p>کارمزدها و شرایط خروج را در امیدنامه بخوانید. حجم معاملات برای ETF و زمان تسویه برای صندوق صدور و ابطال اهمیت دارد.</p></div>
                </div>
                <div class="pf-directory-sources">
                    <a href="https://codal.ir/" target="_blank" rel="noopener">گزارش‌ها و صورت‌های مالی در کدال</a>
                    <a href="<?php echo esc_url(self::SOURCE); ?>" target="_blank" rel="noopener">فهرست و بررسی صندوق‌ها در ایران‌بروکر</a>
                    <a href="https://iranbroker.com/fund" target="_blank" rel="noopener">نسخه دیگر فهرست ایران‌بروکر</a>
                </div>
            </section>
            <section class="pf-resource-panel pf-faq">
                <h2>پرسش‌های رایج</h2>
                <details><summary>تفاوت ETF با صندوق صدور و ابطال چیست؟</summary><p>واحدهای ETF با نماد بورسی در سامانه کارگزاری معامله می‌شوند. در صندوق صدور و ابطال، درخواست خرید یا خروج از طریق سازوکار اعلام‌شده در وب‌سایت و امیدنامه صندوق ثبت می‌شود.</p></details>
                <details><summary>آیا همه صندوق‌های درآمد ثابت سود نقدی می‌پردازند؟</summary><p>برخی سود دوره‌ای توزیع می‌کنند و در برخی دیگر بازده در ارزش واحدها منعکس می‌شود. روش پرداخت هر صندوق در امیدنامه آن درج می‌شود.</p></details>
                <details><summary>امتیاز کارت‌ها چه چیزی را نشان می‌دهد؟</summary><p>امتیاز و شمار نظرها از صفحه ایران‌بروکر آمده‌اند. بازده، NAV و کارمزد را در گزارش‌های تاریخ‌دار صندوق بررسی کنید.</p></details>
            </section>
        </div>
        <?php
    }
}
