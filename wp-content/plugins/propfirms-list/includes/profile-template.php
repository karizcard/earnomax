<?php
defined('ABSPATH') || exit;

$profile = Earnix_PF_Profiles::current();
$data = $profile['data'];
$research = $profile['research'];
$reference = $profile['reference'];
$related = Earnix_PF_Profiles::related($profile);
$widget = (require __DIR__ . '/profile-widgets.php')[$profile['type']];
$banner = plugins_url('assets/images/profiles/' . $widget['image'] . '.webp', dirname(__DIR__) . '/propfirms-list.php');
$presets = match ($profile['type']) {
    'exchange' => ['rate' => $data['exchange_maker_fee'] ?? null],
    'prop' => ['daily' => $data['daily_drawdown'] ?? null, 'overall' => $data['max_drawdown'] ?? null],
    'gold_platform' => ['rate' => $data['fee_value'] ?? null],
    default => [],
};
$presets = array_filter($presets, static fn($value): bool => is_numeric($value) && $value >= 0 && $value <= 100);
$groups = (require __DIR__ . '/profile-fields.php')[$profile['type']];
$notes = $research['sections'] ?? [];
$accounts = $research['accounts'] ?? [];
$account_specs = $research['account_specs'] ?? [];
$panels = $research['panels'] ?? [];
$faq = $research['faq'] ?? [];
$updates = $research['updates'] ?? [];
$latin = $data['en_name'] ?? $data['latin'] ?? '';
$rating = $data['rating'] ?? null;
$reviews = $data['reviews_count'] ?? $data['reviews'] ?? null;
$website = $data['website_url'] ?? $data['website'] ?? '';
$has_source_reviews = $rating !== null || ($reviews !== null && $reviews > 0);
$status = $data['status'] ?? (!empty($data['inactive']) ? 'در فهرست به‌عنوان غیرفعال گزارش شده' : '');
$format = static function ($value, string $suffix = ''): string {
    if (is_array($value)) return implode('، ', $value);
    if (is_bool($value)) return $value ? 'بله' : 'خیر';
    if ($suffix === ' دلار' && is_numeric($value)) $value = number_format((float) $value, 0, '٫', '٬');
    return preg_replace_callback('/(?<![A-Za-z0-9@])[0-9]+(?:\.[0-9]+)?(?![A-Za-z0-9@])/', static function (array $match): string {
        return Earnix_PF_Render::fa($match[0]);
    }, (string) $value) . $suffix;
};
$specs = [];
foreach ($groups as $heading => $fields) {
    foreach ($fields as $key => $field) {
        if (!isset($data[$key]) || $data[$key] === []) continue;
        [$label, $suffix] = is_array($field) ? $field : [$field, ''];
        $specs[$heading][$label] = in_array($key, ['founded_year', 'stock_founded_date', 'date'], true)
            ? earnix_solar_stored_label((string) $data[$key]) : $format($data[$key], $suffix);
    }
}
$highlights = array_merge(...array_values($specs ?: [[]]));
$reference_groups = $reference['groups'] ?? [];
$reference_accounts = $reference['accounts'] ?? [];
$comparison = count($account_specs) >= 2 ? $account_specs : $reference_accounts;
$fact_count = array_sum(array_map('count', $reference_groups)) + array_sum(array_map('count', $reference_accounts));
$sections = ['specs' => 'مشخصات'];
if ($accounts) $sections['accounts'] = 'حساب‌های معاملاتی';
if (count($comparison) >= 2) $sections['account-compare'] = 'مقایسه دو حساب';
if ($fact_count) $sections['reference'] = 'داده‌های تفصیلی';
foreach ($panels as $slug => [$heading]) $sections[$slug] = $heading;
if ($notes) $sections['analysis'] = 'نقد و بررسی';
if ($updates) $sections['updates'] = 'خبرها و به‌روزرسانی‌ها';
if ($faq) $sections['faq'] = 'پرسش‌های متداول';
$sections['estimator'] = $widget['title'];
$sections['checklist'] = 'پیش از انتخاب';
$sections['comments'] = 'تجربه کاربران';
if ($related) $sections['related'] = 'نمایه‌های هم‌دسته';
$main_sections = array_intersect_key($sections, array_flip(['specs', 'accounts', 'account-compare', 'reference', 'estimator']));
$more_sections = array_diff_key($sections, $main_sections);
$primary_section = $accounts ? 'accounts' : ($fact_count ? 'reference' : 'specs');
$has_legacy_content = !$specs && $profile['post'] && trim($profile['post']->post_content) !== '';
$checklist = [
    'broker' => [
        'نام شرکت طرف قرارداد، شرایط پذیرش برای محل اقامت و مجوز همان شرکت را بررسی کنید.',
        'هزینه رفت‌وبرگشت معامله را از مجموع اسپرد، کمیسیون و سواپ بسنجید.',
        'حداقل مبلغ واریز و برداشت، مدارک لازم و شبکه‌های پرداخت را در پنل همان حساب ببینید.',
    ],
    'exchange' => [
        'کارمزد سفارش‌گذار و سفارش‌بردار را برای جفت‌ارزی که معامله می‌کنید مقایسه کنید.',
        'پیش از انتقال، شبکه مقصد، حداقل برداشت و نیاز به تگ یا ممو را تطبیق دهید.',
        'شرایط احراز هویت و محدودیت برداشت را برای کشور محل اقامتتان بررسی کنید.',
    ],
    'bourse' => [
        'دسترسی به بازار موردنیازتان و شرایط فعال‌سازی آن را از کارگزاری بپرسید.',
        'سامانه وب و موبایل، مسیر پشتیبانی و زمان برداشت وجه را مقایسه کنید.',
        'وضعیت مجوز مربوط به همان خدمت را از فهرست نهاد ناظر استعلام کنید.',
    ],
    'prop' => [
        'مبنای افت سرمایه را در قوانین پلن پیدا کنید و مشخص کنید حد افت ثابت است یا دنبال‌کننده.',
        'هدف سود، حداقل روزهای معامله و محدودیت معاملات خبری یا نگهداری پوزیشن را بررسی کنید.',
        'سهم سود، موعد نخستین پرداخت و شرایط مسدودشدن حساب را در قرارداد همان پلن بخوانید.',
    ],
    'funds' => [
        'ترکیب دارایی‌ها، هزینه مدیریت و بازده دوره‌های یکسان را در گزارش‌های تاریخ‌دار مقایسه کنید.',
        'برای صندوق قابل معامله، قیمت تابلو را کنار ارزش خالص دارایی هر واحد (NAV) بگذارید.',
        'برای صندوق صدور و ابطال، زمان پرداخت وجه و شیوه قیمت‌گذاری واحدها را از امیدنامه بخوانید.',
    ],
    'gold_platform' => [
        'کارمزد، اختلاف قیمت خرید و فروش و هزینه تحویل را برای یک وزن ثابت محاسبه کنید.',
        'حداقل وزن تحویل، زمان تسویه و شیوه دریافت فاکتور را پیش از خرید بررسی کنید.',
        'نام فروشنده و دامنه سایت را با مجوزهای گزارش‌شده تطبیق دهید.',
    ],
][$profile['type']];
get_header();
?>
<main id="content" class="earnix-profile earnix-profile--<?php echo esc_attr($profile['type']); ?>" dir="rtl">
    <div class="ep-shell">
        <nav class="ep-breadcrumb" aria-label="مسیر صفحه">
            <a href="<?php echo esc_url(home_url('/')); ?>">صفحه اصلی</a>
            <span aria-hidden="true">/</span>
            <a href="<?php echo esc_url($profile['directory_url']); ?>"><?php echo esc_html($profile['directory']); ?></a>
            <span aria-hidden="true">/</span>
            <span aria-current="page"><?php echo esc_html($profile['title']); ?></span>
        </nav>
        <header class="ep-hero">
            <img class="ep-hero-art" src="<?php echo esc_url($banner); ?>" alt="" fetchpriority="high" decoding="async" width="1440" height="720">
            <div class="ep-hero-id">
                <div class="ep-logo" aria-hidden="true">
                    <?php if ($profile['logo']) : ?>
                        <img src="<?php echo esc_url($profile['logo']); ?>" alt="" width="72" height="72" decoding="async">
                    <?php else : ?>
                        <?php echo esc_html(mb_substr($latin ?: $profile['title'], 0, 1)); ?>
                    <?php endif; ?>
                </div>
                <div>
                    <a class="ep-category" href="<?php echo esc_url($profile['directory_url']); ?>"><?php echo esc_html($profile['label']); ?></a>
                    <h1><?php echo esc_html($profile['title']); ?></h1>
                    <?php if ($latin !== '') : ?><bdi class="ep-latin" dir="ltr"><?php echo esc_html($latin); ?></bdi><?php endif; ?>
                </div>
            </div>
            <?php if ($profile['summary'] !== '') : ?><p class="ep-intro"><?php echo esc_html($profile['summary']); ?></p><?php endif; ?>
            <?php if ($status !== '') : ?><p class="ep-status"><?php echo esc_html($status); ?></p><?php endif; ?>
            <div class="ep-hero-actions">
                <a href="#ep-<?php echo esc_attr($primary_section); ?>"><?php echo esc_html($sections[$primary_section]); ?></a>
                <a href="#ep-estimator"><?php echo esc_html($widget['title']); ?></a>
                <a href="#ep-comments"><span class="dashicons dashicons-testimonial" aria-hidden="true"></span> تجربه کاربران</a>
                <button type="button" data-ep-share hidden><span class="dashicons dashicons-share" aria-hidden="true"></span> کپی پیوند</button>
            </div>
        </header>

        <?php if ($highlights || $fact_count || $rating !== null) : ?>
            <dl class="ep-highlights ep-card">
                <?php foreach (array_slice($highlights, 0, 3, true) as $label => $value) : ?>
                    <div><dt><?php echo esc_html($label); ?></dt><dd><bdi><?php echo esc_html($value); ?></bdi></dd></div>
                <?php endforeach; ?>
                <?php if ($rating !== null) : ?>
                    <div><dt>امتیاز ثبت‌شده در فهرست</dt><dd><?php echo esc_html($format($rating)); ?> <small>از ۵</small></dd></div>
                <?php elseif ($fact_count) : ?>
                    <div><dt>داده‌های تفصیلی منبع</dt><dd><?php echo esc_html($format($fact_count)); ?> <small>مشخصه</small></dd></div>
                <?php endif; ?>
            </dl>
        <?php endif; ?>

        <nav class="ep-section-nav ep-card" aria-label="بخش‌های بررسی">
            <div class="ep-nav-links">
                <?php foreach ($main_sections as $slug => $heading) : ?>
                    <a href="#ep-<?php echo esc_attr($slug); ?>" <?php if ($slug === 'account-compare') echo 'hidden'; ?>><?php echo esc_html($heading); ?></a>
                <?php endforeach; ?>
            </div>
            <details class="ep-nav-more">
                <summary>بخش‌های بیشتر <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
                <div class="ep-nav-menu">
                    <?php foreach ($more_sections as $slug => $heading) : ?>
                        <a href="#ep-<?php echo esc_attr($slug); ?>"><?php echo esc_html($heading); ?></a>
                    <?php endforeach; ?>
                </div>
            </details>
        </nav>
        <div class="ep-layout">
            <aside class="ep-aside">
                <?php if (!empty($panels['contact'])) : ?>
                    <div class="ep-card ep-rating ep-contact-summary">
                        <h2>اطلاعات تماس</h2>
                        <?php foreach ($panels['contact'][2] as $label => $value) : ?>
                            <p><?php echo esc_html($label); ?> <bdi><?php echo esc_html($value); ?></bdi></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($has_source_reviews) : ?>
                    <div class="ep-card ep-rating">
                        <p>امتیاز ثبت‌شده در فهرست</p>
                        <?php if ($rating !== null) : ?><strong><?php echo esc_html($format($rating)); ?> <small>از ۵</small></strong><?php endif; ?>
                        <p><a href="#ep-comments">جزئیات امتیاز و دیدگاه‌ها</a></p>
                    </div>
                <?php endif; ?>
                <div class="ep-card ep-quick-links">
                    <h2>پیوندهای کاربردی</h2>
                    <a href="<?php echo esc_url($profile['directory_url']); ?>">فهرست و مقایسه <?php echo esc_html($profile['directory']); ?></a>
                    <?php if (esc_url($website, ['https', 'http']) && wp_parse_url($website, PHP_URL_HOST)) : ?>
                        <a href="<?php echo esc_url($website); ?>">وب‌سایت ثبت‌شدهٔ مؤسسه</a>
                    <?php endif; ?>
                    <?php if ($fact_count) : ?><a href="#ep-reference">مشاهده داده‌های منبع</a><?php endif; ?>
                </div>
            </aside>

            <div class="ep-content">
                <section id="ep-specs" class="ep-card ep-section ep-specs">
                    <h2>مشخصات ثبت‌شده <?php echo esc_html($profile['title']); ?></h2>
                    <?php if ($has_legacy_content) : ?>
                        <?php the_content(); ?>
                    <?php elseif (!$specs && $fact_count) : ?>
                        <p><a href="#ep-reference">مشخصات این نمایه را در داده‌های تفصیلی ببینید.</a></p>
                    <?php elseif (!$specs) : ?>
                        <p>مشخصات ساختاریافتهٔ این مؤسسه در فهرست ارنومکس ثبت نشده است.</p>
                    <?php endif; ?>
                    <?php foreach ($specs as $heading => $rows) : ?>
                        <h3><?php echo esc_html($heading); ?></h3>
                        <dl class="ep-facts">
                            <?php foreach ($rows as $label => $value) : ?>
                                <div><dt><?php echo esc_html($label); ?></dt><dd><bdi><?php echo esc_html($value); ?></bdi></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    <?php endforeach; ?>
                </section>
                <?php if ($accounts) : ?>
                    <section id="ep-accounts" class="ep-card ep-section">
                        <h2>مقایسه حساب‌های معاملاتی</h2>
                        <div class="ep-table" role="region" aria-label="جدول شرایط حساب‌های معاملاتی" tabindex="0">
                            <table>
                                <thead><tr><th scope="col">حساب</th><th scope="col">حداقل اعلام‌شده</th><th scope="col">اسپرد اعلام‌شده از</th><th scope="col">کمیسیون</th></tr></thead>
                                <tbody>
                                    <?php foreach ($accounts as [$account, $minimum, $spread, $commission]) : ?>
                                        <tr>
                                            <th scope="row"><bdi><?php echo esc_html($account); ?></bdi></th>
                                            <td><?php echo esc_html($minimum); ?></td>
                                            <td><?php echo esc_html($spread); ?></td>
                                            <td><?php echo esc_html($commission); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($account_specs) : ?>
                            <h3>جزئیات هر حساب</h3>
                            <?php foreach ($account_specs as $account => $details) : ?>
                                <details class="ep-disclosure">
                                    <summary><bdi><?php echo esc_html($account); ?></bdi></summary>
                                    <dl class="ep-facts">
                                        <?php foreach ($details as $label => $value) : ?>
                                            <div><dt><?php echo esc_html($label); ?></dt><dd><bdi><?php echo esc_html($value); ?></bdi></dd></div>
                                        <?php endforeach; ?>
                                    </dl>
                                </details>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if (count($comparison) >= 2) : ?>
                    <section id="ep-account-compare" class="ep-card ep-section ep-compare" data-ep-compare="<?php echo esc_attr(wp_json_encode($comparison)); ?>" hidden>
                        <h2>مقایسه دو حساب</h2>
                        <p><?php echo esc_html(count($account_specs) >= 2 ? 'مقایسه بر اساس اطلاعات بخش حساب‌های معاملاتی است.' : 'مقایسه بر اساس اطلاعات ثبت‌شده در ایران‌بروکر است.'); ?></p>
                        <div class="ep-compare-controls">
                            <label>حساب اول<select data-ep-account="first"></select></label>
                            <label>حساب دوم<select data-ep-account="second"></select></label>
                        </div>
                        <div class="ep-table" role="region" aria-label="مقایسه حساب‌های انتخاب‌شده" tabindex="0">
                            <table><thead><tr><th scope="col">ویژگی</th><th scope="col" data-ep-name="first"></th><th scope="col" data-ep-name="second"></th></tr></thead><tbody></tbody></table>
                        </div>
                    </section>
                <?php endif; ?>
                <?php if ($fact_count) : ?>
                    <section id="ep-reference" class="ep-card ep-section ep-reference" data-ep-facts>
                        <div class="ep-reference-heading">
                            <div>
                                <h2>داده‌های تفصیلی <?php echo esc_html($profile['title']); ?></h2>
                                <p><a href="<?php echo esc_url($reference['url']); ?>">منبع داده‌ها، ایران‌بروکر</a> <span aria-hidden="true">·</span> ثبت در <time datetime="<?php echo esc_attr($reference['captured']); ?>"><bdi><?php echo esc_html($format($reference['captured'])); ?></bdi></time></p>
                            </div>
                            <span class="ep-fact-number"><?php echo esc_html($format($fact_count)); ?> مشخصه</span>
                        </div>
                        <p class="ep-reference-note">این ارقام و شرایط همان داده‌های گزارش‌شده در مرجع‌اند. برای شرایط روز، سند رسمی مؤسسه را بررسی کنید.</p>
                        <div class="ep-fact-search" hidden>
                            <label for="ep-search-facts"><span class="dashicons dashicons-search" aria-hidden="true"></span> جست‌وجو در مشخصات</label>
                            <input id="ep-search-facts" type="search" placeholder="مثلاً کارمزد، احراز هویت یا نام حساب">
                            <p data-ep-search-status role="status"></p>
                        </div>
                        <?php
                        $reference_blocks = $reference_groups;
                        foreach ($reference_accounts as $name => $facts) {
                            $reference_blocks['حساب ' . $name] = $facts;
                        }
                        $first_block = true;
                        ?>
                        <?php foreach ($reference_blocks as $heading => $facts) : ?>
                            <details class="ep-disclosure" data-ep-fact-group <?php if ($first_block) echo 'open'; ?>>
                                <summary><bdi><?php echo esc_html($heading); ?></bdi> <small><?php echo esc_html($format(count($facts))); ?> مشخصه</small></summary>
                                <dl class="ep-facts">
                                    <?php foreach ($facts as $label => $value) : ?>
                                        <div data-ep-fact><dt><?php echo esc_html($label); ?></dt><dd><bdi><?php echo esc_html($format($value)); ?></bdi></dd></div>
                                    <?php endforeach; ?>
                                </dl>
                            </details>
                            <?php $first_block = false; ?>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
                <?php foreach ($panels as $slug => [$heading, $description, $rows, $source_url]) : ?>
                    <section id="ep-<?php echo esc_attr($slug); ?>" class="ep-card ep-section">
                        <h2><?php echo esc_html($heading); ?></h2>
                        <?php if ($description !== '') : ?><p><?php echo esc_html($description); ?></p><?php endif; ?>
                        <?php if ($rows) : ?>
                            <dl class="ep-facts">
                                <?php foreach ($rows as $label => $value) : ?>
                                    <div><dt><?php echo esc_html($label); ?></dt><dd><bdi><?php echo esc_html($value); ?></bdi></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        <?php endif; ?>
                        <?php if ($source_url !== '') : ?><p class="ep-panel-source"><a href="<?php echo esc_url($source_url); ?>">سند این بخش</a></p><?php endif; ?>
                    </section>
                <?php endforeach; ?>
                <?php if ($notes) : ?>
                    <section id="ep-analysis" class="ep-card ep-section">
                        <h2>نقد و بررسی</h2>
                        <?php foreach ($notes as $heading => $paragraph) : ?>
                            <h3><?php echo esc_html($heading); ?></h3><p><?php echo esc_html($paragraph); ?></p>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
                <?php if ($updates) : ?>
                    <section id="ep-updates" class="ep-card ep-section">
                        <h2>خبرها و به‌روزرسانی‌ها</h2>
                        <?php foreach ($updates as [$date, $headline, $description, $url]) : ?>
                            <article class="ep-update">
                                <time datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html(earnix_solar_stored_label($date)); ?></time>
                                <h3><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($headline); ?></a></h3>
                                <p><?php echo esc_html($description); ?></p>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
                <?php if ($faq) : ?>
                    <section id="ep-faq" class="ep-card ep-section">
                        <h2>پرسش‌های متداول</h2>
                        <?php foreach ($faq as $question => $answer) : ?>
                            <details class="ep-disclosure"><summary><?php echo esc_html($question); ?></summary><p><?php echo esc_html($answer); ?></p></details>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>
                <section id="ep-estimator" class="ep-card ep-section ep-estimator">
                    <div class="ep-estimator-banner">
                        <img src="<?php echo esc_url($banner); ?>" alt="" loading="lazy" decoding="async" width="1440" height="720">
                        <div>
                            <span class="dashicons dashicons-<?php echo esc_attr($widget['icon']); ?>" aria-hidden="true"></span>
                            <h2><?php echo esc_html($widget['title']); ?></h2>
                            <p><?php echo esc_html($widget['caption']); ?></p>
                        </div>
                    </div>
                    <form class="ep-calculator" data-ep-calculator="<?php echo esc_attr($profile['type']); ?>" hidden>
                        <div class="ep-calc-fields">
                            <?php foreach ($widget['fields'] as $field => [$label, $hint]) : ?>
                                <label><?php echo esc_html($label); ?>
                                    <input type="text" inputmode="decimal" name="<?php echo esc_attr($field); ?>" placeholder="<?php echo esc_attr($hint); ?>"
                                        value="<?php echo esc_attr($widget['fields'][$field][2] ?? ''); ?>" required>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="ep-calc-actions">
                            <button type="submit">محاسبه</button>
                            <?php if ($presets) : ?>
                                <button class="ep-calc-preset" type="button" data-ep-preset="<?php echo esc_attr(wp_json_encode($presets)); ?>">
                                    <?php echo $profile['type'] === 'exchange' ? 'استفاده از کارمزد میکرِ فهرست' : 'استفاده از درصدهای فهرست'; ?>
                                </button>
                            <?php endif; ?>
                        </div>
                        <p role="status" data-ep-calculator-status></p>
                        <dl class="ep-calc-results" aria-live="polite" hidden>
                            <?php foreach ($widget['results'] as $label) : ?>
                                <div><dt><?php echo esc_html($label); ?></dt><dd><output></output> <bdi><?php echo esc_html($widget['unit']); ?></bdi></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </form>
                    <p class="ep-tool-note">
                        <?php echo esc_html($widget['note']); ?>
                        <?php if ($widget['tool'] !== '') : ?>
                            <a href="<?php echo esc_url(home_url('/' . $widget['tool'] . '/')); ?>"><?php echo esc_html($widget['tool_label']); ?></a>
                        <?php endif; ?>
                    </p>
                </section>
                <section id="ep-checklist" class="ep-card ep-section">
                    <h2>پیش از انتخاب چه چیزهایی را مقایسه کنیم؟</h2>
                    <ul class="ep-checklist">
                        <?php foreach ($checklist as $item) : ?><li><?php echo esc_html($item); ?></li><?php endforeach; ?>
                    </ul>
                </section>
                <?php require __DIR__ . '/profile-experiences-template.php'; ?>
                <?php if ($related) : ?>
                    <section id="ep-related" class="ep-card ep-section">
                        <h2>نمایه‌های هم‌دسته</h2>
                        <div class="ep-related">
                            <?php foreach ($related as $item) : ?>
                                <a href="<?php echo esc_url($item['url']); ?>">
                                    <span class="ep-related-mark" aria-hidden="true">
                                        <?php if ($item['logo']) : ?><img src="<?php echo esc_url($item['logo']); ?>" alt="" width="36" height="36" loading="lazy">
                                        <?php else : ?><?php echo esc_html(mb_substr($item['title'], 0, 1)); ?><?php endif; ?>
                                    </span>
                                    <span><?php echo esc_html($item['title']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php get_footer(); ?>
