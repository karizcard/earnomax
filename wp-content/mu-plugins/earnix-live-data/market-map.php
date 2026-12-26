<?php

defined('ABSPATH') || exit;

$stocks = $desk['map'] === 'stocks';
$weight_label = $stocks ? 'ارزش معاملات' : 'ارزش بازار';
$logged_in = is_user_logged_in();
$hero_art = $stocks ? 'bull-bear-hero.webp' : 'crypto-tokens-hero.webp';
?>
<header class="live-map-heading live-map-heading--<?php echo $stocks ? 'stocks' : 'crypto'; ?>">
    <div class="live-map-heading-copy">
        <h1><?php echo esc_html($desk['name']); ?></h1>
        <p><?php echo esc_html($desk['intro']); ?></p>
        <nav class="live-map-market-nav" aria-label="انتخاب نقشهٔ بازار">
            <a href="<?php echo esc_url(earnix_live_url('iran-stock-market-map')); ?>"<?php if ($stocks) : ?> aria-current="page"<?php endif; ?>>
                <?php earnix_live_icon('chart-bar'); ?> بورس ایران
            </a>
            <a href="<?php echo esc_url(earnix_live_url('crypto-market-map')); ?>"<?php if (!$stocks) : ?> aria-current="page"<?php endif; ?>>
                <?php earnix_live_icon('chart-area'); ?> ارز دیجیتال
            </a>
        </nav>
    </div>
    <div class="live-map-heading-rail">
        <?php if ($stocks) : ?>
            <div class="live-map-heading-art live-map-stock-art" data-map-stock-art aria-hidden="true">
                <div>
                    <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . $hero_art); ?>"
                        alt="" width="720" height="260" decoding="async">
                    <img class="live-map-stock-art-pulse" src="<?php echo esc_url(plugin_dir_url(__FILE__) . $hero_art); ?>"
                        alt="" width="720" height="260" decoding="async">
                </div>
            </div>
        <?php else : ?>
            <img class="live-map-heading-art" src="<?php echo esc_url(plugin_dir_url(__FILE__) . $hero_art); ?>"
                alt="" width="720" height="260" decoding="async">
        <?php endif; ?>
        <?php if ($logged_in) : ?>
            <dl class="live-map-heading-stats" aria-label="آمار نمادهای روی نقشه">
                <?php if ($stocks) : ?>
                    <div class="live-map-heading-index"><dt>شاخص کل بورس تهران</dt><dd data-map-tehran-index>—</dd></div>
                <?php endif; ?>
                <div><dt>نماد روی نقشه</dt><dd data-map-hero-count="total">—</dd></div>
                <div><dt>افزایشی</dt><dd data-map-hero-count="gain">—</dd></div>
                <div><dt>کاهشی</dt><dd data-map-hero-count="loss">—</dd></div>
            </dl>
        <?php endif; ?>
    </div>
</header>

<?php if (!$logged_in) : ?>
    <section class="live-map-panel live-map-locked" aria-labelledby="live-map-locked-title">
        <h2 id="live-map-locked-title"><?php earnix_live_icon('lock'); ?> ویژهٔ اعضا</h2>
        <p>برای مشاهدهٔ نقشهٔ بازار وارد حساب کاربری‌تان شوید.</p>
        <div class="live-map-links">
            <a href="<?php echo esc_url(Earnix_Local_OTP::login_url($desk['slug'])); ?>">ورود به حساب</a>
            <a href="<?php echo esc_url(home_url('/register/')); ?>">عضویت در ارنومکس</a>
        </div>
    </section>
<?php else : ?>
    <section class="live-map-panel" aria-label="نقشهٔ حرارتی بازار" data-market-map
        <?php if ($stocks) : ?>data-market-sectors
        data-stock-board-endpoint="<?php echo esc_url(admin_url('admin-post.php')); ?>"<?php endif; ?>
        data-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/' . $desk['map'])); ?>"
        <?php if (!$stocks) : ?>data-coverage-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/crypto/coverage')); ?>"<?php endif; ?>
        data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
        data-unit="<?php echo $stocks ? 'ریال' : 'دلار'; ?>">
        <div class="live-map-toolbar">
            <div class="live-map-legend" aria-label="راهنمای رنگ">
                <span data-tone="loss">کاهش</span><span data-tone="flat">بدون تغییر</span><span data-tone="gain">افزایش</span>
            </div>
            <div class="live-map-controls">
                <label for="earnix-market-map-limit" data-map-limit-control hidden>تعداد نماد
                    <select id="earnix-market-map-limit" data-map-limit>
                        <option value="50">۵۰</option>
                        <option value="100">۱۰۰</option>
                        <option value="250" selected>۲۵۰</option>
                        <option value="500">۵۰۰</option>
                        <?php if (!$stocks) : ?>
                            <option value="1000">۱٬۰۰۰</option>
                            <option value="2500">۲٬۵۰۰</option>
                            <option value="5000">۵٬۰۰۰</option>
                        <?php endif; ?>
                        <option value="all"><?php echo $stocks ? 'همهٔ نمادهای قابل‌رسم' : 'همهٔ نتیجه‌های فیلتر'; ?></option>
                    </select>
                </label>
                <button type="button" data-map-reload>به‌روزرسانی</button>
            </div>
        </div>
        <?php if (!$stocks) : ?>
            <div class="live-map-coverage-filters">
                <label for="earnix-map-coverage-query">جست‌وجو در نقشه
                    <input id="earnix-map-coverage-query" data-map-coverage-search type="search" maxlength="80" placeholder="نام یا نماد رمزارز">
                </label>
                <label for="earnix-map-coverage-direction">تغییر ۲۴ ساعته
                    <select id="earnix-map-coverage-direction" data-map-coverage-direction>
                        <option value="all">همه</option>
                        <option value="gain">افزایشی</option>
                        <option value="loss">کاهشی</option>
                        <option value="flat">بدون تغییر</option>
                    </select>
                </label>
                <label for="earnix-map-coverage-order">ترتیب انتخاب نمادها
                    <select id="earnix-map-coverage-order" data-map-coverage-order>
                        <option value="cap">ارزش بازار</option>
                        <option value="gain">بیشترین رشد</option>
                        <option value="loss">بیشترین افت</option>
                    </select>
                </label>
            </div>
            <p class="live-map-status" data-map-coverage-status role="status" hidden></p>
        <?php endif; ?>
        <p class="live-map-status" role="status" data-map-status></p>
        <noscript><p>برای نمایش نقشه، جاوااسکریپت مرورگر را فعال کنید.</p></noscript>
        <div class="live-map-loading" data-map-loading role="status" hidden>
            <span class="screen-reader-text">در حال دریافت دادهٔ نقشه</span>
            <span class="live-map-loading-indicator" aria-hidden="true"><i></i><i></i><i></i></span>
            <div class="live-map-loading-grid" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div>
        </div>
        <div class="live-map-grid" aria-label="<?php echo $stocks ? 'گروه‌های صنعت و ' : ''; ?>نمادهای برتر بر اساس <?php echo esc_attr($weight_label); ?>" data-map-grid hidden></div>
        <section class="live-map-detail" aria-label="جزئیات نماد انتخاب‌شده" data-map-detail hidden>
            <div><h2 data-map-symbol></h2><p data-map-name></p></div>
            <dl>
                <div><dt><?php echo $stocks ? 'قیمت آخرین معامله' : 'قیمت'; ?></dt><dd data-map-price></dd></div>
                <div><dt><?php echo esc_html($weight_label); ?></dt><dd data-map-weight></dd></div>
                <div><dt><?php echo $stocks ? 'تغییر آخرین معامله نسبت به روز قبل' : 'تغییر ۲۴ ساعته'; ?></dt><dd data-map-change></dd></div>
            </dl>
            <a data-map-link>مشاهدهٔ نماد</a>
        </section>
        <footer class="live-map-foot">
            <p><output data-map-count hidden></output>اندازهٔ خانه‌ها بر اساس <?php echo esc_html($weight_label); ?> مقیاس‌بندی شده است.</p>
        </footer>
        <section class="live-map-analysis" aria-labelledby="earnix-market-analysis-title" data-map-analysis
            data-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/' . $desk['map'] . '/analysis')); ?>">
            <header><h2 id="earnix-market-analysis-title"><?php earnix_live_market_analysis_icon(); ?> <span data-map-analysis-title>تحلیل هوش مصنوعی بازار امروز</span></h2>
                <small data-map-analysis-meta hidden></small>
            </header>
            <p class="live-map-analysis-status" role="status" data-map-analysis-status>در انتظار دادهٔ بازار…</p>
            <div class="live-map-analysis-skeleton" data-map-analysis-skeleton aria-hidden="true" hidden><span></span><span></span><span></span></div>
            <p class="live-map-analysis-facts" data-map-analysis-facts hidden></p>
            <ul data-map-analysis-lines hidden></ul>
            <?php if (function_exists('earnix_smart_market_sources')) earnix_smart_market_sources($desk['map']); ?>
        </section>
        <section class="live-map-directory" aria-labelledby="earnix-market-directory-title"
            <?php if ($stocks) : ?>data-stock-columns<?php endif; ?>
            <?php if (!$stocks) : ?>data-coin-icons
            data-exchanges-url="<?php echo esc_url(home_url('/crypto-exchanges/')); ?>"
            data-watchlist-key="earnix.crypto-watchlist.<?php echo (int) get_current_user_id(); ?>"<?php endif; ?>
            data-map-directory data-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/' . $desk['map'] . '/symbols')); ?>">
            <header class="live-map-toolbar live-map-directory-head">
                <h2 id="earnix-market-directory-title"><?php earnix_live_icon('list-view'); ?> همهٔ نمادهای بازار</h2>
                <button type="button" data-map-show-page hidden>نمایش این صفحه روی نقشه</button>
            </header>
            <?php if (!$stocks) : ?>
                <section class="live-map-summary" aria-label="خلاصهٔ بازار رمزارزها" data-map-summary
                    data-endpoint="<?php echo esc_url(rest_url('earnix/v1/market-map/crypto/summary')); ?>">
                    <article class="live-map-summary-card">
                        <h3>بازار در یک نگاه</h3>
                        <dl class="live-map-summary-metrics">
                            <div><dt>رمزارزهای فعال</dt><dd data-map-coin-count>—</dd></div>
                            <div><dt>صرافی‌ها</dt><dd data-map-exchange-count>—</dd></div>
                            <div><dt>بیشترین رشد ۲۴ساعته در نقشه</dt><dd data-map-top-gain data-tone="gain">—</dd></div>
                            <div><dt>بیشترین افت ۲۴ساعته در نقشه</dt><dd data-map-top-loss data-tone="loss">—</dd></div>
                        </dl>
                    </article>
                    <article class="live-map-summary-card">
                        <h3>ارزش بازار جهانی</h3>
                        <strong data-map-global-cap>—</strong>
                        <small data-map-global-change></small>
                        <div data-map-cap-trend></div>
                    </article>
                    <article class="live-map-summary-card">
                        <h3>شاخص آلت‌سیزن</h3>
                        <strong data-map-alt-value>—</strong>
                        <meter data-map-alt-meter min="0" max="100" low="25" high="75" hidden aria-label="شاخص آلت‌سیزن"></meter>
                        <div class="live-map-summary-scale"><span>بیت‌سیزن</span><span>آلت‌سیزن</span></div>
                    </article>
                    <article class="live-map-summary-card">
                        <h3>نرخ تتر</h3>
                        <strong data-map-tether-rate>—</strong>
                        <small data-map-tether-time></small>
                        <div data-map-tether-trend></div>
                    </article>
                </section>
                <section class="live-cap-chart" aria-labelledby="earnix-cap-chart-title" data-map-cap-ranking hidden>
                    <header class="live-cap-heading">
                        <div>
                            <h3 id="earnix-cap-chart-title">رتبهٔ رمزارزها بر اساس ارزش بازار</h3>
                            <small>دلار آمریکا · مقیاس لگاریتمی</small>
                        </div>
                        <div class="live-cap-meta">
                            <span data-map-cap-dominance hidden>سهم بیت‌کوین <strong></strong></span>
                            <time data-map-cap-date hidden></time>
                        </div>
                    </header>
                    <ol class="live-cap-rows" aria-labelledby="earnix-cap-chart-title" data-map-cap-rows></ol>
                    <div class="live-cap-axis" aria-hidden="true"><div data-map-cap-axis></div></div>
                </section>
            <?php endif; ?>
            <div class="live-map-toolbar live-map-directory-tools">
                <form class="live-map-search" data-map-search>
                    <label class="screen-reader-text" for="earnix-market-query">نام یا نماد</label>
                    <input id="earnix-market-query" data-map-query type="search" maxlength="80" placeholder="نام یا نماد را جست‌وجو کنید">
                    <button type="submit"><?php earnix_live_icon('search'); ?> جست‌وجو</button>
                </form>
                <div class="live-map-directory-meta" role="status">
                    <output data-map-directory-count hidden></output>
                    <small data-map-directory-status></small>
                </div>
            </div>
            <div class="live-table-wrap" data-map-table hidden tabindex="0" role="region" aria-labelledby="earnix-market-directory-title">
                <table>
                    <thead><tr>
                        <?php if ($stocks) : ?>
                            <th scope="col">نماد</th><th scope="col">نام</th>
                            <th scope="col">آخرین معامله</th>
                            <th scope="col">قیمت پایانی</th>
                            <th scope="col">تغییر پایانی</th>
                            <th scope="col" data-stock-source="tsetmc">پایانی دیروز</th>
                            <th scope="col" data-stock-source="tsetmc">اولین قیمت</th>
                            <th scope="col" data-stock-source="tsetmc">کمترین تا بیشترین روز</th>
                            <th scope="col">حجم معاملات</th>
                            <th scope="col">تعداد معاملات</th>
                            <th scope="col">ارزش معاملات</th>
                            <th scope="col">ارزش بازار</th>
                            <th scope="col" data-stock-source="bourseeye" hidden>خالص پول حقیقی</th>
                        <?php else : ?>
                            <th scope="col"><span class="screen-reader-text">تحت نظر</span></th>
                            <th scope="col"><abbr title="رتبهٔ بازار">#</abbr></th>
                            <th scope="col">نام ارز</th>
                            <th scope="col">قیمت</th>
                            <th scope="col">روزانه ٪</th>
                            <th scope="col">معاملات روزانه</th>
                            <th scope="col">ارزش بازار</th>
                            <th scope="col">هفتگی ٪</th>
                            <th scope="col">ماهانه ٪</th>
                            <th scope="col">نمودار هفتگی</th>
                            <th scope="col">امکانات</th>
                        <?php endif; ?>
                    </tr></thead>
                    <tbody data-map-directory-rows></tbody>
                </table>
            </div>
            <nav class="live-map-pagination" aria-label="صفحه‌های فهرست نمادها" data-map-pagination hidden>
                <button type="button" data-map-previous>قبلی</button>
                <span data-map-page-label></span>
                <button type="button" data-map-next>بعدی</button>
            </nav>
        </section>
    </section>
    <section class="live-map-panel live-map-community ep-card ep-experiences live-map-community--<?php echo esc_attr($desk['map']); ?>" aria-labelledby="live-map-community-title">
        <header class="ep-experiences-heading">
            <span class="ep-experiences-icon dashicons dashicons-testimonial" aria-hidden="true"></span>
            <div>
                <h2 id="live-map-community-title">دیدگاه کاربران</h2>
                <p>دیدگاه‌ها دربارهٔ <?php echo esc_html($desk['name']); ?></p>
            </div>
            <?php if (comments_open()) : ?><a class="ep-experiences-action" href="#respond">دیدگاهتان را بنویسید</a><?php endif; ?>
        </header>
        <?php
        $post_id = get_queried_object_id();
        if (class_exists(Earnix_PF_AI_Summary::class)) {
            $format = static fn($value): string => is_int($value) ? number_format_i18n($value) : (string) $value;
            Earnix_PF_AI_Summary::render(Earnix_PF_AI_Summary::for_post($post_id), $format, true);
        }
        $community_template = static fn(): string => __DIR__ . '/market-map-comments.php';
        add_filter('comments_template', $community_template);
        comments_template();
        remove_filter('comments_template', $community_template);
        ?>
    </section>
<?php endif; ?>

<section class="live-map-panel live-map-guide" aria-labelledby="live-map-guide-title">
    <?php if ($stocks) : ?>
        <h2 id="live-map-guide-title">چطور نقشه بازار بورس ایران را بخوانیم؟</h2>
        <p>در این نقشه، هر خانه یک نماد از بورس تهران یا فرابورس است و نمادها بر اساس صنعت گروه‌بندی می‌شوند. خانهٔ بزرگ‌تر یعنی ارزش معاملات آن نماد بیشتر بوده است. سبز و قرمز به‌ترتیب رشد و افت قیمت آخرین معامله نسبت به قیمت پایانی روز قبل را نشان می‌دهند و خاکستری یعنی تغییر ناچیز است یا درصد تغییر در دسترس نیست.</p>
        <h3>قیمت پایانی و آخرین معامله چه فرقی دارند؟</h3>
        <p>آخرین قیمت، نرخ آخرین معاملهٔ نماد و مبنای رنگ نقشه است. قیمت پایانی بر مبنای معاملات روز محاسبه می‌شود. برای مثال، خانهٔ بزرگ و قرمز یعنی ارزش معاملات نماد بالا بوده و قیمت آخرین معامله از قیمت پایانی روز قبل کمتر است.</p>
        <p>برای تشخیص تازگی اطلاعات، زمان ثبت یا دریافت داده را کنار نقشه بررسی کنید. خارج از ساعات معاملات، نقشه آخرین وضعیت موجود را نشان می‌دهد.</p>
    <?php else : ?>
        <h2 id="live-map-guide-title">چطور نقشه بازار ارز دیجیتال را بخوانیم؟</h2>
        <p>در نقشه حرارتی رمزارزها، هر خانه یک ارز دیجیتال مانند بیت‌کوین یا اتریوم است. اندازهٔ خانه از ارزش بازار رمزارز می‌آید و رنگ آن تغییر قیمت در ۲۴ ساعت گذشته را نشان می‌دهد. سبز نشانهٔ رشد، قرمز نشانهٔ افت و خاکستری نشانهٔ تغییر ناچیز است.</p>
        <h3>ارزش بازار چه فرقی با حجم معاملات دارد؟</h3>
        <p>ارزش بازار از ضرب قیمت فعلی در تعداد واحدهای در گردش به دست می‌آید. حجم معاملات نشان می‌دهد در یک بازهٔ زمانی چقدر از آن ارز معامله شده است. مثلاً یک خانهٔ بزرگ و قرمز به رمزارزی با ارزش بازار بالا و بازده منفی ۲۴ساعته اشاره دارد.</p>
        <p>برای مقایسهٔ قیمت و تاریخچهٔ بیت‌کوین، صفحهٔ <a href="<?php echo esc_url(earnix_live_url('crypto-prices')); ?>">قیمت ارز دیجیتال</a> را ببینید.</p>
    <?php endif; ?>
</section>
