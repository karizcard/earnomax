<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Render {
    private const RANGES = [
        'founded_year' => ['سال تأسیس', 1],
        'max_balance' => ['حداکثر بالانس حساب', 1],
        'daily_drawdown' => ['دراودان روزانه مجاز', 0.1],
        'max_drawdown' => ['دراودان کلی مجاز', 0.1],
    ];
    private const TOOLS = ['فارکس', 'ارز دیجیتال', 'کالا', 'فلزات', 'شاخص‌ها', 'سهام', 'اوراق'];
    private const BROKER_RANGES = [
        'founded_year' => ['سال تأسیس', 1],
        'min_deposit' => ['حداقل واریز (دلار)', 1],
    ];
    private const EXCHANGE_RANGES = [
        'founded_year' => ['سال تأسیس', 1],
        'exchange_maker_fee' => ['کارمزد میکر (درصد)', 0.0001],
    ];
    private const STOCK_RANGES = [
        'founded_year' => ['سال تأسیس (شمسی)', 1],
        'stock_branches' => ['تعداد شعب فیزیکی', 1],
    ];
    private const STOCK_GROUPS = [
        'stock_opening' => 'زمان افتتاح حساب',
        'stock_features' => 'امکانات و خدمات',
        'stock_licenses' => 'مجوزهای گزارش‌شده',
        'stock_portfolio' => 'صندوق و سبدگردانی',
    ];

    private static function payments(?string $value): array {
        return preg_split('/\s*[,،|]\s*/u', trim($value ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function tools(?string $value): array {
        $values = preg_split('/\s*[,،|]\s*/u', $value ?? '', -1, PREG_SPLIT_NO_EMPTY);
        $aliases = ['ارزدیجیتال' => 'ارز دیجیتال', 'شاخص ها' => 'شاخص‌ها', 'شاخصها' => 'شاخص‌ها', 'اوراق قرضه' => 'اوراق'];
        return array_values(array_intersect(self::TOOLS, array_map(static function ($item) use ($aliases) {
            $item = trim($item);
            return $aliases[$item] ?? $item;
        }, $values)));
    }

    public static function fa($value): string {
        return strtr((string) $value, array_combine(range(0, 9), preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY)) + ['.' => '٫']);
    }

    public static function render($attributes = [], $content = null, string $tag = 'propfirms_list'): string {
        wp_enqueue_script('earnix-pf');
        $broker = $tag === 'earnix_brokers';
        $exchange = $tag === 'earnix_exchanges';
        $stock = $tag === 'earnix_stock_brokers';
        $default_category = $stock ? 'stock-broker-directory' : ($exchange ? 'crypto-exchange-directory' : ($broker ? 'broker-directory' : Earnix_PF_Meta::category()));
        $noun = $stock ? 'کارگزاری' : ($exchange ? 'صرافی' : ($broker ? 'بروکر' : 'پراپ'));
        $attributes = shortcode_atts(['category' => $default_category, 'source' => ''], $attributes, $tag);
        $category = sanitize_title($attributes['category']) ?: $default_category;
        $ranges = $stock ? self::STOCK_RANGES : ($exchange ? self::EXCHANGE_RANGES : ($broker ? self::BROKER_RANGES : self::RANGES));
        $query = new WP_Query([
            'post_type' => 'post',
            'post_status' => 'publish',
            'category_name' => $category,
            'posts_per_page' => -1,
            'ignore_sticky_posts' => true,
            'no_found_rows' => true,
        ]);
        $firms = [];
        foreach ($query->posts as $post) {
            $id = $post->ID;
            $firm = ['title' => get_the_title($post), 'url' => get_permalink($post), 'id' => $id];
            foreach (Earnix_PF_Meta::FIELDS as $key => $definition) {
                $firm[$key] = Earnix_PF_Meta::read($id, $key);
            }
            $firm['source_status'] = get_post_meta($id, '_earnix_pf_source_status', true);
            $firm['source_url'] = get_post_meta($id, '_earnix_pf_source_url', true);
            $menu_logo = Earnix_PF_Logos::menu($firm['source_url']);
            $firm['logo'] = Earnix_PF_Logos::local($firm['source_url'], $post->post_name)
                ?: (get_the_post_thumbnail_url($id, 'medium') ?: $firm['logo_url'] ?: $menu_logo);
            $firm['logo_fallback'] = $firm['logo'] === $menu_logo ? '' : $menu_logo;
            $firm['order'] = $firm['featured_order'] ?: PHP_INT_MAX;
            $firm['tools'] = $exchange ? self::payments($firm['exchange_markets']) : ($broker ? self::payments($firm['payment_methods']) : self::tools($firm['trading_tools']));
            if ($stock) $firm['tools'] = array_values(array_unique(array_merge(self::payments($firm['stock_platform']), self::payments($firm['stock_platforms']))));
            $firm['platforms'] = self::payments($exchange ? $firm['exchange_features'] : ($broker ? $firm['broker_platforms'] : null));
            $firms[] = $firm;
        }
        usort($firms, static function ($a, $b) {
            return ($a['order'] <=> $b['order']) ?: ($b['id'] <=> $a['id']);
        });
        $available_tools = array_merge([], ...array_column($firms, 'tools'));
        $tool_options = ($broker || $exchange || $stock) ? array_values(array_unique($available_tools)) : self::TOOLS;
        $platforms = array_unique(array_merge([], ...array_column($firms, 'platforms')));
        $featured = array_slice(array_filter($firms, static function ($firm) {
            return $firm['is_sponsored'] && $firm['logo'];
        }), 0, 5);
        if (!$featured && $attributes['source']) {
            $featured = array_slice(array_filter($firms, static function ($firm) {
                return !$firm['source_status'];
            }), 0, 5);
        }
        $id = wp_unique_id('pf-filters-');
        $list_id = wp_unique_id('pf-list-');
        ob_start();
        ?>
        <section class="pf-directory<?php echo $stock ? ' pf-stocks' : ($exchange ? ' pf-exchanges' : ($broker ? ' pf-brokers' : '')); ?>" dir="rtl" lang="fa">
            <header class="pf-intro">
                <?php if ($stock) : ?>
                    <h1>فهرست کارگزاری‌های بورس ایران</h1>
                    <p>سامانه‌های معاملاتی، تعداد شعب و خدمات کارگزاری‌ها را پیش از انتخاب کنار هم ببینید.</p>
                <?php elseif ($exchange) : ?>
                    <h1>فهرست صرافی‌های ارز دیجیتال</h1>
                    <p>بازارهای معاملاتی، کارمزد میکر و امتیاز کاربران صرافی‌های ایرانی و خارجی را در Earnomax مقایسه کنید.</p>
                <?php elseif ($broker) : ?>
                    <h1>فهرست بروکرهای فارکس</h1>
                    <p>امتیاز کاربران، حداقل واریز و روش‌های پرداخت بروکرها را در Earnomax کنار هم ببینید.</p>
                <?php else : ?>
                    <h1>فهرست پراپ‌فرم‌های ایرانی و خارجی</h1>
                    <p>امتیاز کاربران، شرایط ارزیابی و خدمات پراپ‌فرم‌ها را در Earnomax مقایسه کنید.</p>
                <?php endif; ?>
            </header>
            <?php if ($stock && $attributes['source']) : ?>
                <p class="pf-source">اطلاعات از <a href="<?php echo esc_url($attributes['source']); ?>" rel="nofollow noopener" target="_blank">فهرست ایران‌بروکر</a> و <a href="https://iranbroker.com/bourse" rel="nofollow noopener" target="_blank">نسخهٔ دیگر آن</a> گردآوری شده است. امتیاز، تعداد شعب و جزئیات هر کارگزاری در صورت گزارش در منبع نمایش داده می‌شود.</p>
            <?php elseif ($attributes['source']) : ?>
                <p class="pf-source">امتیازها و اطلاعات کارت‌ها از نسخه‌های در دسترس <a href="<?php echo esc_url($attributes['source']); ?>" rel="nofollow noopener" target="_blank">فهرست ایران‌بروکر</a> گردآوری شده‌اند.</p>
            <?php endif; ?>
            <?php if (!Earnix_PF_Resources::broker_links() && $featured) : ?>
                <div class="pf-featured" aria-label="<?php echo esc_attr('نمایه‌های ' . $noun); ?>">
                    <?php foreach ($featured as $firm) : ?>
                        <a href="<?php echo esc_url($firm['url']); ?>">
                            <?php if ($firm['logo']) : ?>
                                <?php self::image($firm); ?>
                            <?php else : ?>
                                <strong><?php echo esc_html($firm['title']); ?></strong>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="pf-layout">
                <aside class="pf-sidebar" aria-label="فیلترها">
                    <h2 class="pf-filter-title">فیلترها</h2>
                    <button class="pf-filter-toggle" type="button" aria-controls="<?php echo esc_attr($id); ?>" aria-expanded="false">فیلترها <span aria-hidden="true">⌄</span></button>
                    <div class="pf-filters" id="<?php echo esc_attr($id); ?>">
                        <details class="pf-filter" open>
                            <summary>بر اساس امتیاز</summary>
                            <div class="pf-chips" role="group" aria-label="حداقل امتیاز">
                                <?php foreach (['all' => 'همه', 3 => '۳+', 4 => '۴+', '4.5' => '۴٫۵+'] as $value => $label) : ?>
                                    <button type="button" data-pf-rating="<?php echo esc_attr($value); ?>" aria-pressed="<?php echo $value === 'all' ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?><?php if ($value !== 'all') : ?> <span aria-hidden="true">★</span><?php endif; ?></button>
                                <?php endforeach; ?>
                            </div>
                        </details>
                        <details class="pf-filter" open>
                            <summary><?php echo $stock ? 'فیلترهای کاربردی' : 'خدمات به ایران'; ?></summary>
                            <?php if ($stock) : ?>
                                <label><input type="checkbox" data-pf-service="popular"> کارگزاری‌های پرطرفدار</label>
                            <?php else : ?>
                            <label><input type="checkbox" data-pf-service="iran" <?php disabled(($broker || $exchange) && !in_array(true, array_column($firms, 'serves_iran'), true)); ?>> ارائه خدمات به معامله‌گران ایرانی</label>
                            <?php if ($exchange) : ?>
                                <label><input type="checkbox" data-pf-service="popular"> صرافی‌های پرطرفدار</label>
                            <?php else : ?>
                                <label><input type="checkbox" data-pf-service="persian" <?php disabled($broker && !in_array(true, array_column($firms, 'persian_support'), true)); ?>> پشتیبانی فارسی</label>
                            <?php endif; ?>
                            <?php if ($broker) : ?>
                                <label><input type="checkbox" data-pf-service="popular"> بروکرهای پرطرفدار</label>
                                <label><input type="checkbox" data-pf-service="ecn" <?php disabled(!in_array(true, array_column($firms, 'broker_ecn'), true)); ?>> حساب ECN گزارش‌شده</label>
                            <?php endif; ?>
                            <?php endif; ?>
                        </details>
                        <?php if ($platforms) : ?>
                            <details class="pf-filter pf-tools">
                                <summary><?php echo $exchange ? 'امکانات صرافی' : 'پلتفرم‌های معاملاتی'; ?></summary>
                                <?php foreach ($platforms as $platform) : ?>
                                    <label><input type="checkbox" data-pf-platform="<?php echo esc_attr($platform); ?>"> <span><?php echo esc_html($platform); ?></span></label>
                                <?php endforeach; ?>
                            </details>
                        <?php endif; ?>
                        <?php if ($exchange) : ?>
                            <?php self::filter_options('صرافی داخلی یا خارجی', 'region', array_column($firms, 'exchange_region')); ?>
                            <?php self::filter_options('نوع صرافی', 'type', array_column($firms, 'exchange_type')); ?>
                            <?php self::filter_options('شبکه‌های گزارش‌شده', 'network', array_merge([], ...array_map(static function ($item) {
                                return self::payments($item['exchange_networks']);
                            }, $firms))); ?>
                            <?php self::filter_options('امنیت و اعتبار', 'security', array_merge([], ...array_map(static function ($item) {
                                return self::payments($item['exchange_security']);
                            }, $firms))); ?>
                            <?php self::filter_options('احراز هویت', 'kyc', array_column($firms, 'exchange_kyc')); ?>
                            <?php self::filter_options('ارزهای پایه', 'base', array_merge([], ...array_map(static function ($item) {
                                return self::payments($item['exchange_base']);
                            }, $firms))); ?>
                        <?php endif; ?>
                        <?php if ($stock) : ?>
                            <?php foreach (self::STOCK_GROUPS as $field => $label) self::filter_options($label, $field, array_merge([], ...array_map([self::class, 'payments'], array_column($firms, $field)))); ?>
                        <?php endif; ?>
                        <?php foreach ($ranges as $key => [$label, $step]) self::range($firms, $key, $label, $step); ?>
                        <details class="pf-filter pf-tools" open>
                            <summary>
                                <?php if ($stock) : ?><span>سامانه معاملاتی</span>
                                <?php elseif ($exchange) : ?><span>بازارهای معاملاتی</span>
                                <?php elseif ($broker) : ?><span>روش‌های واریز و برداشت</span>
                                <?php else : ?><span>ابزارهای معاملاتی <span class="pf-tools-hint" aria-hidden="true" title="ابزارهای قابل معامله در هر پراپ‌فرم">ⓘ</span></span><?php endif; ?>
                            </summary>
                            <?php if ($stock) : ?>
                                <input class="pf-option-search" type="search" aria-label="جست‌وجوی سامانه معاملاتی" placeholder="جست‌وجوی سامانه">
                                <div class="pf-option-list"><?php self::tool_options($tool_options, $available_tools); ?></div>
                            <?php else : ?>
                            <?php self::tool_options(array_slice($tool_options, 0, 6), $available_tools); ?>
                            <?php if (count($tool_options) > 6) : ?>
                                <details class="pf-tools-more">
                                    <summary><span class="pf-tools-show">موارد بیشتر</span><span class="pf-tools-hide">موارد کمتر</span></summary>
                                    <?php self::tool_options(array_slice($tool_options, 6), $available_tools); ?>
                                </details>
                            <?php endif; ?>
                            <?php endif; ?>
                        </details>
                        <button class="pf-reset" type="button" hidden>پاک کردن فیلترها</button>
                    </div>
                </aside>
                <div class="pf-results" id="<?php echo esc_attr($list_id); ?>">
                    <div class="pf-toolbar">
                        <span class="pf-count" aria-live="polite"><?php echo esc_html(self::fa(count($firms))); ?> نتیجه</span>
                        <?php if ($broker || $exchange || $stock) : ?>
                            <input class="pf-name-search" type="search" aria-label="<?php echo esc_attr('جست‌وجوی نام ' . $noun); ?>" placeholder="<?php echo esc_attr('جست‌وجوی نام ' . $noun); ?>">
                        <?php endif; ?>
                        <div class="pf-sort" role="group" aria-label="مرتب‌سازی">
                            <button type="button" data-pf-sort="featured" aria-pressed="true"><?php echo $attributes['source'] ? 'ترتیب منبع' : 'پیشنهاد Earnomax'; ?></button>
                            <button type="button" data-pf-sort="popular" aria-pressed="false">پرطرفدارترین</button>
                            <button type="button" data-pf-sort="reviews" aria-pressed="false">بیشترین نظر</button>
                        </div>
                        <div class="pf-views" role="group" aria-label="نوع نمایش">
                            <button type="button" data-pf-view="list" aria-pressed="true" aria-label="نمای لیست">☰</button>
                            <button type="button" data-pf-view="grid" aria-pressed="false" aria-label="نمای شبکه">▦</button>
                        </div>
                    </div>
                    <div class="pf-comparison" hidden aria-live="polite"></div>
                    <div class="pf-cards">
                        <?php foreach ($firms as $index => $firm) self::card($firm, $index, $ranges, $broker, $exchange, $noun, $stock); ?>
                    </div>
                    <p class="pf-empty" <?php echo $firms ? 'hidden' : ''; ?>>نتیجه‌ای برای نمایش پیدا نشد.</p>
                    <nav class="pf-pagination" aria-label="صفحه‌های فهرست" hidden></nav>
                </div>
            </div>
            <?php if ($broker || $exchange || $stock || is_page('prop-firms')) Earnix_PF_Resources::render($firms, $list_id, $broker, $exchange, $stock); ?>
            <?php if (!Earnix_PF_Resources::is_institution_directory()) : ?>
                <?php $chat = get_option('earnix_pf_chat', ''); ?>
                <?php if ($chat) : ?>
                    <a class="pf-chat" href="<?php echo esc_url($chat); ?>" aria-label="گفت‌وگو">💬</a>
                <?php else : ?>
                    <span class="pf-chat" aria-hidden="true">💬</span>
                <?php endif; ?>
            <?php endif; ?>
            <?php echo Earnix_PF_Schema::html($firms); // JSON is encoded with HTML-safe flags. ?>
        </section>
        <?php
        return ob_get_clean();
    }

    private static function tool_options(array $tools, array $available): void {
        foreach ($tools as $tool) : ?>
            <label>
                <input type="checkbox" data-pf-tool="<?php echo esc_attr($tool); ?>" <?php disabled(!in_array($tool, $available, true)); ?>>
                <span><?php echo esc_html($tool); ?></span>
            </label>
        <?php endforeach;
    }

    private static function filter_options(string $label, string $group, array $options): void {
        $options = array_values(array_unique(array_filter($options)));
        if (!$options) return;
        ?>
        <details class="pf-filter pf-tools"<?php echo $group === 'region' ? ' open' : ''; ?>>
            <summary><?php echo esc_html($label); ?></summary>
            <?php foreach ($options as $option) : ?>
                <label><input type="checkbox" data-pf-group="<?php echo esc_attr($group); ?>" value="<?php echo esc_attr($option); ?>"> <span><?php echo esc_html($option); ?></span></label>
            <?php endforeach; ?>
        </details>
        <?php
    }

    private static function range(array $firms, string $key, string $label, float $step): void {
        $values = array_values(array_filter(array_column($firms, $key), 'is_numeric'));
        ?>
        <details class="pf-filter" open>
            <summary><?php echo esc_html($label); ?></summary>
            <?php if (!$values) : ?>
                <p class="pf-range-empty">داده‌ای برای این فیلتر ثبت نشده است.</p>
            <?php else :
                $min = min($values);
                $max = max($values);
                ?>
                <div class="pf-range" data-pf-range="<?php echo esc_attr($key); ?>">
                    <div class="pf-range-values">
                        <span>از <b data-pf-low-value><?php echo esc_html(self::fa($min)); ?></b></span>
                        <span>تا <b data-pf-high-value><?php echo esc_html(self::fa($max)); ?></b></span>
                    </div>
                    <div class="pf-range-track">
                        <?php foreach (['low' => [$min, 'حداقل'], 'high' => [$max, 'حداکثر']] as $edge => [$value, $caption]) : ?>
                            <input type="range" data-pf-edge="<?php echo esc_attr($edge); ?>"
                                aria-label="<?php echo esc_attr($label . '، ' . $caption . ' بازه'); ?>"
                                min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>"
                                step="<?php echo esc_attr($step); ?>" value="<?php echo esc_attr($value); ?>"
                                <?php disabled($min === $max); ?>>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </details>
        <?php
    }

    private static function card(array $firm, int $index, array $ranges, bool $broker, bool $exchange, string $noun, bool $stock): void {
        ?>
        <article class="pf-card" data-order="<?php echo esc_attr($index); ?>" data-rating="<?php echo esc_attr((string) $firm['rating']); ?>"
            data-reviews="<?php echo esc_attr((string) $firm['reviews_count']); ?>" data-popular="<?php echo (int) $firm['is_popular']; ?>"
            data-iran="<?php echo (int) $firm['serves_iran']; ?>" data-persian="<?php echo (int) $firm['persian_support']; ?>" data-year="<?php echo esc_attr((string) $firm['founded_year']); ?>" data-year-label="<?php echo esc_attr(earnix_solar_stored_label((string) $firm['founded_year'])); ?>"
            <?php foreach ($ranges as $key => $definition) : ?>
                data-pf-<?php echo esc_attr($key); ?>="<?php echo esc_attr((string) $firm[$key]); ?>"
            <?php endforeach; ?>
            data-pf-tools="<?php echo esc_attr(implode('|', $firm['tools'])); ?>"
            <?php if ($stock) : ?>
                data-pf-stock-date="<?php echo esc_attr((string) $firm['stock_founded_date']); ?>" data-pf-stock-date-label="<?php echo esc_attr(earnix_solar_stored_label((string) $firm['stock_founded_date'])); ?>"
                data-pf-stock-platform="<?php echo esc_attr((string) $firm['stock_platform']); ?>"
                <?php foreach (self::STOCK_GROUPS as $field => $label) : ?>
                    data-pf-<?php echo esc_attr($field); ?>="<?php echo esc_attr(implode('|', self::payments($firm[$field]))); ?>"
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($broker || $exchange) : ?>data-pf-platforms="<?php echo esc_attr(implode('|', $firm['platforms'])); ?>"<?php endif; ?>
            <?php if ($broker) : ?>data-ecn="<?php echo (int) $firm['broker_ecn']; ?>"<?php endif; ?>
            <?php if ($exchange) : ?>
                data-pf-region="<?php echo esc_attr((string) $firm['exchange_region']); ?>"
                data-pf-type="<?php echo esc_attr((string) $firm['exchange_type']); ?>"
                data-pf-network="<?php echo esc_attr(implode('|', self::payments($firm['exchange_networks']))); ?>"
                data-pf-security="<?php echo esc_attr(implode('|', self::payments($firm['exchange_security']))); ?>"
                data-pf-kyc="<?php echo esc_attr((string) $firm['exchange_kyc']); ?>"
                data-pf-base="<?php echo esc_attr(implode('|', self::payments($firm['exchange_base']))); ?>"
            <?php endif; ?>>
            <?php if ($firm['logo']) : ?>
                <a class="pf-logo" href="<?php echo esc_url($firm['url']); ?>"><?php self::image($firm); ?></a>
            <?php elseif ($firm['source_url'] && $firm['en_name']) : ?>
                <span class="pf-logo pf-wordmark" aria-hidden="true" dir="ltr"><?php echo esc_html($firm['en_name']); ?></span>
            <?php endif; ?>
            <div class="pf-info">
                <div>
                    <h2 class="pf-name"><a href="<?php echo esc_url($firm['url']); ?>"><?php echo esc_html($firm['title']); ?></a>
                        <?php if ($firm['is_popular']) : ?><span class="pf-badge">پرطرفدار</span><?php endif; ?>
                        <?php if ($firm['source_status']) : ?><span class="pf-badge pf-badge-status"><?php echo esc_html($firm['source_status']); ?></span><?php endif; ?>
                    </h2>
                    <?php if ($firm['en_name']) : ?><p class="pf-en" dir="ltr"><?php echo esc_html($firm['en_name']); ?></p><?php endif; ?>
                </div>
                <div class="pf-meta">
                    <?php if ($stock && $firm['stock_founded_date']) : ?>
                        <span>تأسیس: <bdi><?php echo esc_html(earnix_solar_stored_label($firm['stock_founded_date'])); ?></bdi></span>
                    <?php elseif ($firm['founded_year']) : ?><span>سال تأسیس: <?php echo esc_html(earnix_solar_stored_label((string) $firm['founded_year'])); ?></span><?php endif; ?>
                    <?php if ($stock) : ?>
                        <?php if ($firm['stock_branches'] !== null) : ?><span>شعب فیزیکی: <?php echo esc_html(self::fa($firm['stock_branches'])); ?></span><?php endif; ?>
                        <?php if ($firm['stock_platform']) : ?><span>سامانه اختصاصی: <?php echo esc_html($firm['stock_platform']); ?></span><?php endif; ?>
                    <?php elseif ($exchange) : ?>
                        <?php if ($firm['exchange_region']) : ?><span><?php echo esc_html('صرافی ' . $firm['exchange_region']); ?></span><?php endif; ?>
                        <?php if ($firm['exchange_maker_fee'] !== null) : ?><span>کارمزد میکر: <?php echo esc_html(self::fa($firm['exchange_maker_fee'])); ?>٪</span><?php endif; ?>
                        <?php if ($firm['exchange_markets']) : ?><span>بازار: <?php echo esc_html($firm['exchange_markets']); ?></span><?php endif; ?>
                    <?php elseif ($broker) : ?>
                        <?php if ($firm['min_deposit'] !== null) : ?><span>حداقل واریز: <?php echo esc_html(self::fa($firm['min_deposit'])); ?> دلار</span><?php endif; ?>
                        <?php if ($firm['payment_methods']) : ?><span>واریز و برداشت: <?php echo esc_html($firm['payment_methods']); ?></span><?php endif; ?>
                    <?php else : ?>
                        <?php if ($firm['max_drawdown'] !== null) : ?><span>دراودان مجاز: <?php echo esc_html(self::fa($firm['max_drawdown'])); ?> درصد</span><?php endif; ?>
                        <?php if ($firm['eval_steps']) : ?><span>مراحل ارزیابی: <?php echo esc_html(self::fa($firm['eval_steps'])); ?></span><?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="pf-side">
                <div class="pf-score">
                    <?php if ($firm['rating'] !== null) : ?><div class="pf-rating"><span aria-hidden="true">★</span> <?php echo esc_html(self::fa($firm['rating'])); ?></div><?php endif; ?>
                    <?php if ($firm['reviews_count'] !== null) : ?><div class="pf-reviews"><?php echo esc_html(self::fa($firm['reviews_count'])); ?> نظر</div><?php endif; ?>
                </div>
                <button class="pf-compare" type="button" aria-pressed="false">＋ مقایسه</button>
                <div class="pf-actions">
                    <a href="<?php echo esc_url($firm['url']); ?>"><?php echo esc_html('بررسی ' . $noun); ?></a>
                    <?php if ($firm['website_url']) : ?><a class="pf-external" href="<?php echo esc_url($firm['website_url']); ?>" target="_blank" rel="nofollow noopener" data-earnix-category="<?php echo esc_attr($stock ? 'stock-brokers' : ($exchange ? 'crypto-exchanges' : ($broker ? 'brokers' : 'prop-firms'))); ?>" data-earnix-item="<?php echo esc_attr((string) $firm['id']); ?>"><?php echo esc_html('سایت ' . $noun); ?> <span aria-hidden="true">↗</span></a><?php endif; ?>
                </div>
            </div>
        </article>
        <?php
    }

    public static function image(array $firm): void {
        ?>
        <img src="<?php echo esc_url($firm['logo']); ?>" alt="<?php echo esc_attr($firm['title']); ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" data-pf-logo
            <?php if (!empty($firm['logo_fallback'])) : ?>data-pf-logo-fallback="<?php echo esc_url($firm['logo_fallback']); ?>"<?php endif; ?>>
        <strong hidden><?php echo esc_html($firm['en_name'] ?: $firm['title']); ?></strong>
        <?php
    }
}
