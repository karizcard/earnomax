<?php
defined('ABSPATH') || exit;

function earnix_smart_comparison_groups(): array {
    return [
        'broker' => ['بروکر فارکس', 'broker-directory', ['min_deposit', 'payment_methods', 'broker_platforms']],
        'exchange' => ['صرافی ارز دیجیتال', 'crypto-exchange-directory', ['exchange_maker_fee', 'exchange_networks', 'exchange_kyc']],
        'prop' => ['پراپ‌فرم', 'prop-forms', ['max_drawdown', 'daily_drawdown', 'eval_steps']],
        'bourse' => ['کارگزاری بورس', 'stock-broker-directory', ['stock_opening', 'stock_platforms', 'stock_licenses']],
    ];
}

function earnix_smart_compare_profiles(string $category): array {
    if (!class_exists('Earnix_PF_Profiles')) return [];
    $posts = get_posts([
        'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
        'category_name' => $category, 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC',
        'update_post_meta_cache' => false, 'update_post_term_cache' => false,
    ]);
    return array_column($posts, 'post_title', 'ID');
}

function earnix_smart_compare_value(array $profile, string $key): string {
    $value = $profile['data'][$key] ?? null;
    if ((is_string($value) && trim($value) !== '') || is_int($value) || is_float($value)) {
        return is_string($value) ? wp_strip_all_tags($value) : number_format_i18n($value, is_float($value) ? 2 : 0);
    }
    return '';
}

function earnix_smart_comparison(): void {
    if (!class_exists('Earnix_PF_Profiles') || !class_exists('Earnix_PF_Meta')) return;
    $groups = earnix_smart_comparison_groups();
    $type = is_string($_GET['smart_type'] ?? null) ? sanitize_key($_GET['smart_type']) : 'broker';
    if (!isset($groups[$type])) $type = 'broker';
    [, $category, $fields] = $groups[$type];
    $options = earnix_smart_compare_profiles($category);
    $prioritize = is_string($_GET['smart_priority'] ?? null) ? sanitize_key($_GET['smart_priority']) : '';
    if (!in_array($prioritize, $fields, true)) $prioritize = $fields[0];
    $fields = array_values(array_unique(array_merge([$prioritize], $fields)));
    $input = static fn(string $name): int => is_scalar($_GET[$name] ?? null) ? absint($_GET[$name]) : 0;
    $ids = [$input('smart_a'), $input('smart_b')];
    $profiles = [];
    if ($ids[0] !== $ids[1] && isset($options[$ids[0]], $options[$ids[1]])) {
        foreach ($ids as $id) {
            $post = get_post($id);
            if (!$post instanceof WP_Post || post_password_required($post)) break;
            $profile = Earnix_PF_Profiles::for_experience_target($post);
            if (!$profile || ($profile['type'] ?? '') !== $type) break;
            $profiles[] = $profile;
        }
    }
    $compare = count($profiles) === 2;
    ?>
    <section class="earnix-smart earnix-smart-card earnix-smart-compare" id="earnix-smart-compare" aria-labelledby="earnix-smart-compare-title">
        <h2 id="earnix-smart-compare-title">مقایسه‌گر ارنومکس</h2>
        <p>دو مؤسسهٔ هم‌نوع و معیاری که برات مهم‌تره انتخاب کن. جدول با داده‌های ثبت‌شدهٔ نمایه‌ها ساخته می‌شه.</p>
        <form class="earnix-smart-form" method="get" action="<?php echo esc_url(earnix_tools_url('compare-financial-institutions') . '#earnix-smart-compare'); ?>">
            <label for="earnix-smart-type">نوع مؤسسه</label>
            <div class="earnix-smart-grid earnix-smart-grid--form">
                <select id="earnix-smart-type" name="smart_type">
                    <?php foreach ($groups as $key => [$name]) : ?><option value="<?php echo esc_attr($key); ?>"<?php selected($type, $key); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
                </select>
                <button class="earnix-tools__action" type="submit">نمایش فهرست این نوع</button>
            </div>
        </form>
        <?php if (count($options) >= 2) : ?>
            <form class="earnix-smart-form earnix-smart-compare-choice" method="get" action="<?php echo esc_url(earnix_tools_url('compare-financial-institutions') . '#earnix-smart-compare'); ?>">
                <input type="hidden" name="smart_type" value="<?php echo esc_attr($type); ?>">
                <div class="earnix-smart-grid earnix-smart-grid--form">
                    <?php foreach (['smart_a' => 'مؤسسهٔ اول', 'smart_b' => 'مؤسسهٔ دوم'] as $name => $label) : ?>
                        <div class="earnix-smart-form"><label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($label); ?></label>
                            <select id="<?php echo esc_attr($name); ?>" name="<?php echo esc_attr($name); ?>" required>
                                <option value="">انتخاب کنید</option>
                                <?php foreach ($options as $id => $title) : ?><option value="<?php echo esc_attr($id); ?>"<?php selected($input($name), $id); ?>><?php echo esc_html($title); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
                <label for="earnix-smart-priority">معیار اصلی</label>
                <select name="smart_priority" id="earnix-smart-priority">
                    <?php foreach ($fields as $key) : ?><option value="<?php echo esc_attr($key); ?>"<?php selected($prioritize, $key); ?>><?php echo esc_html(Earnix_PF_Meta::FIELDS[$key][1]); ?></option><?php endforeach; ?>
                </select>
                <button class="earnix-tools__action" type="submit">مقایسه</button>
            </form>
        <?php else : ?>
            <p>برای این گروه، هنوز دو نمایهٔ منتشرشده برای مقایسه در دسترس نیست.</p>
        <?php endif; ?>
        <?php if (!$compare && ($ids[0] || $ids[1])) : ?><p role="status">دو مؤسسهٔ متفاوت از همین فهرست انتخاب کنید.</p><?php endif; ?>
        <?php if ($compare) :
            $values = array_map(static fn(array $profile): string => earnix_smart_compare_value($profile, $prioritize), $profiles);
            $label = Earnix_PF_Meta::FIELDS[$prioritize][1];
            ?>
            <h3>نتیجه بر اساس <?php echo esc_html($label); ?></h3>
            <?php if ($values[0] === '' || $values[1] === '') : ?>
                <p>برای یک یا هر دو مؤسسه، این معیار در نمایه ثبت نشده. جزئیات را از صفحهٔ مؤسسه و منبع اصلی بررسی کنید.</p>
            <?php elseif ($values[0] === $values[1]) : ?>
                <p>مقدار ثبت‌شده برای معیار اصلی در هر دو نمایه یکسان است.</p>
            <?php else : ?>
                <p><?php echo esc_html('مقدار ثبت‌شده در نمایهٔ ' . $profiles[0]['title'] . ' «' . $values[0] . '» و در نمایهٔ ' . $profiles[1]['title'] . ' «' . $values[1] . '» است.'); ?></p>
            <?php endif; ?>
            <div class="earnix-smart-table" tabindex="0" role="region" aria-label="جدول مقایسهٔ مؤسسات">
                <table>
                    <thead><tr><th scope="col">معیار</th>
                    <?php foreach ($profiles as $profile) : ?><th scope="col"><a href="<?php echo esc_url($profile['url']); ?>"><?php echo esc_html($profile['title']); ?></a></th><?php endforeach; ?>
                    </tr></thead>
                    <tbody><?php foreach ($fields as $key) : ?>
                        <tr<?php if ($key === $prioritize) echo ' class="earnix-smart-priority"'; ?>><th scope="row"><?php echo esc_html(Earnix_PF_Meta::FIELDS[$key][1]); ?></th>
                            <?php foreach ($profiles as $profile) : ?><td><?php $value = earnix_smart_compare_value($profile, $key); echo esc_html($value === '' ? 'ثبت نشده' : $value); ?></td><?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div>
            <?php foreach ($profiles as $profile) :
                $reference = $profile['reference']['url'] ?? '';
                if (!is_string($reference) || !esc_url($reference)) continue;
                ?>
                <small><a href="<?php echo esc_url($reference); ?>">مرجع ثبت‌شده برای <?php echo esc_html($profile['title']); ?></a></small>
            <?php endforeach; ?>
            <small>اطلاعات از نمایه‌های ارنومکس است و ممکن است شرایط خدمات تغییر کرده باشد.</small>
        <?php endif; ?>
    </section>
    <?php
}

function earnix_smart_market_sources(string $market): void {
    if (!in_array($market, ['stocks', 'crypto', 'forex'], true)) return;
    $bulletins = [];
    if ($market === 'forex') {
        foreach (['ecb', 'fed'] as $source) {
            $cache = get_transient('earnix_editorial_feed_' . $source);
            foreach (($cache['items'] ?? []) as $item) {
                $time = strtotime($item['date'] ?? '');
                if (!$time || $time > time() || $time < time() - DAY_IN_SECONDS * 3 || empty($item['link']) || empty($item['title'])) continue;
                $bulletins[$item['link']] = ['title' => $item['title'], 'link' => $item['link'], 'time' => $time];
            }
        }
        usort($bulletins, static fn(array $a, array $b): int => $b['time'] <=> $a['time']);
    }
    ?>
    <details class="earnix-smart-market-sources">
        <summary>خبرهای مرتبط</summary>
        <p>اطلاعیه‌ها را برای بررسی زمینهٔ بازار ببینید. مقایسهٔ زمانی به‌تنهایی علت حرکت را ثابت نمی‌کند.</p>
        <ul>
            <?php if ($market === 'stocks') : ?><li><a href="https://codal.ir/">اطلاعیه‌های رسمی ناشران در کدال</a></li><?php endif; ?>
            <?php foreach (array_slice($bulletins, 0, 3) as $item) : ?>
                <li><a href="<?php echo esc_url($item['link']); ?>" dir="auto"><?php echo esc_html($item['title']); ?></a> · <?php echo esc_html(earnix_solar_timestamp($item['time'])); ?></li>
            <?php endforeach; ?>
            <li><a href="<?php echo esc_url(home_url('/financial-news/')); ?>">اخبار مالی و اطلاعیه‌های رسمی ارنومکس</a></li>
        </ul>
    </details>
    <?php
}

