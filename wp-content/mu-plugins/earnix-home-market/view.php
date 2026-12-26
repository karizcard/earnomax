<?php

defined('ABSPATH') || exit;

function earnix_home_market_figures(string $text): string {
    return strtr($text, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹',','=>'٬','.'=>'٫']);
}

function earnix_home_market_time(int $time): string {
    static $tehran;
    $tehran ??= new DateTimeZone('Asia/Tehran');
    return earnix_solar_timestamp($time, $tehran, false) . '، ' . earnix_home_market_figures(wp_date('H:i', $time, $tehran));
}

function earnix_home_market_value(?float $value, int $digits = 0): string {
    return $value === null ? '—' : earnix_home_market_figures(number_format($value, $digits));
}

function earnix_home_market_tone(?float $value): string {
    return $value === null || abs($value) < .005 ? 'flat' : ($value > 0 ? 'gain' : 'loss');
}

function earnix_home_market_change(?float $value): void {
    if ($value !== null) {
        $text = ($value > 0 ? '+' : ($value < 0 ? '−' : '')) . earnix_home_market_value(abs($value), 2) . '٪';
        echo '<bdi class="emw-change" dir="ltr" data-tone="' . esc_attr(earnix_home_market_tone($value)) . '">' . esc_html($text) . '</bdi>';
    }
}

function earnix_home_market_spark(array $series, string $label): void {
    $series = array_values(array_filter($series, static fn($value): bool => is_numeric($value) && is_finite((float) $value) && $value > 0));
    if (count($series) < 2) {
        return;
    }
    $stride = max(1, (int) ceil((count($series) - 1) / 30));
    $points = array_filter($series, static fn(int $i): bool => $i % $stride === 0, ARRAY_FILTER_USE_KEY);
    $points[count($series) - 1] = end($series);
    $points = array_values($points);
    $min = min($points);
    $range = max($points) - $min;
    $last = count($points) - 1;
    $path = [];
    foreach ($points as $i => $value) {
        $path[] = sprintf('%d,%d', 2 + round(116 * $i / $last), $range > 0 ? 34 - round(30 * ($value - $min) / $range) : 19);
    }
    $tone = $points[$last] <=> $points[0];
    ?>
    <svg class="emw-spark" viewBox="0 0 120 38" preserveAspectRatio="none" focusable="false" role="img"
         aria-label="<?php echo esc_attr($label); ?>" data-tone="<?php echo esc_attr($tone > 0 ? 'gain' : ($tone < 0 ? 'loss' : 'flat')); ?>">
        <polygon points="<?php echo esc_attr('2,38 ' . implode(' ', $path) . ' 118,38'); ?>"/>
        <polyline points="<?php echo esc_attr(implode(' ', $path)); ?>"/>
    </svg>
    <?php
}

function earnix_home_market_tabs(array $labels, string $name, string $title): void {
    ?>
    <div class="emw-tabs" role="group" aria-label="<?php echo esc_attr($title); ?>">
        <?php foreach ($labels as $key => $label) : ?>
            <button type="button" data-emw-tab="<?php echo esc_attr($key); ?>" aria-pressed="<?php echo $key === array_key_first($labels) ? 'true' : 'false'; ?>"
                    aria-controls="emw-<?php echo esc_attr($name . '-' . $key); ?>"><?php echo esc_html($label); ?></button>
        <?php endforeach; ?>
    </div>
    <?php
}

function earnix_home_market_news(): array {
    $stories = [];
    $posts = get_posts([
        'numberposts' => 4, 'category_name' => 'financial-news', 'post_status' => 'publish',
        'ignore_sticky_posts' => true, 'update_post_term_cache' => false,
    ]);
    foreach ($posts as $post) {
        $time = (int) get_post_time('U', true, $post);
        $title = get_the_title($post);
        if ($time > 0 && $title !== '' && !post_password_required($post)) {
            $stories[] = ['title' => $title, 'date' => gmdate(DATE_ATOM, $time), 'source' => 'ارنومکس',
                'link' => get_permalink($post), 'image' => get_post_thumbnail_id($post)];
        }
    }
    if (!$stories) {
        foreach (earnix_editorial_news_items() as [$date, , $source, $title, , , $url]) {
            $stories[] = ['title' => $title, 'date' => $date, 'source' => $source, 'link' => $url];
        }
    }
    return $stories;
}

function earnix_home_market_news_list(array $rows, string $fallback): void {
    if (!$rows) {
        echo '<p class="emw-empty">' . esc_html($fallback) . '</p>';
        return;
    }
    ?>
    <ul class="emw-list" role="list">
        <?php foreach ($rows as $item) :
            $date = $item['date'] ?? '';
            $timestamp = $date ? strtotime($date) : false;
            $display_date = strlen($date) === 10
                ? earnix_solar_date($date, false)
                : ($timestamp ? earnix_home_market_time($timestamp) : '');
            ?>
            <li><a class="emw-story" href="<?php echo esc_url($item['link']); ?>">
                <?php if (!empty($item['image'])) : ?>
                    <?php echo wp_get_attachment_image($item['image'], [72, 72], false, ['loading' => 'lazy', 'decoding' => 'async', 'alt' => '', 'class' => 'emw-thumb', 'sizes' => '38px']); ?>
                <?php else : ?>
                    <span class="emw-story-mark" aria-hidden="true"></span>
                <?php endif; ?>
                <span><strong dir="auto"><?php echo esc_html($item['title']); ?></strong>
                    <small><?php echo esc_html($item['source']); ?><?php if ($timestamp) : ?>
                        <time datetime="<?php echo esc_attr($date); ?>"><?php echo esc_html($display_date); ?></time>
                    <?php endif; ?></small>
                </span>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function earnix_home_market_asset_list(array $rows, array $tether, bool $is_gold): void {
    if (!$rows) {
        echo '<p class="emw-empty">دادهٔ این فهرست فعلاً در دسترس نیست.</p>';
        return;
    }
    $comparison_columns = ['base' => 'قیمت مبنا', 'difference' => 'تغییر مبلغی'];
    ?>
    <div class="emw-table-head" aria-hidden="true">
        <span>دارایی</span><span>آخرین قیمت</span><span>تغییر ۲۴ ساعته</span>
        <?php foreach ($comparison_columns as $label) : ?>
            <span class="emw-comparison-heading"><?php echo esc_html($label); ?></span>
        <?php endforeach; ?>
    </div>
    <ul class="emw-list" role="list">
        <?php foreach ($rows as $row) :
            $price = $row['price'];
            $secondary = !$is_gold && isset($tether['price']) && !($tether['stale'] ?? false)
                && $tether['time'] >= time() - 30 * MINUTE_IN_SECONDS && $row['time'] >= time() - 30 * MINUTE_IN_SECONDS;
            $stale = !empty($row['stale']) || $row['time'] < time() - 30 * MINUTE_IN_SECONDS;
            $digits = $is_gold ? 0 : ($price < 0.0001 ? 10 : ($price < 1 ? 6 : 2));
            $change = $row['change'];
            $base = $change !== null && $change > -100 ? $price / ((100 + $change) / 100) : null;
            $base = $base > 0 && is_finite($base) ? $base : null;
            $difference = $base !== null ? round($price - $base, $digits) : null;
            $comparison = [
                'base' => $base !== null ? '≈ ' . earnix_home_market_value($base, $digits) : '—',
                'difference' => $difference !== null ? '≈ ' . ($difference > 0 ? '+' : ($difference < 0 ? '−' : ''))
                    . earnix_home_market_value(abs($difference), $digits) : '—',
            ];
            $gold_photo = $is_gold ? match ($row['symbol']) {
                '18K', 'MESGHAL' => 'symbol-gold-hero.webp',
                'EMAMI', 'HALF', 'QUARTER' => 'symbol-coin-hero.webp',
                default => '',
            } : '';
            ?>
            <li><a class="emw-asset" href="<?php echo esc_url($row['url']); ?>">
                <span class="emw-asset-icon" aria-hidden="true" data-symbol="<?php echo esc_attr($row['symbol']); ?>">
                    <?php if ($gold_photo !== '') : ?>
                        <img class="emw-gold-photo" src="<?php echo esc_url(WPMU_PLUGIN_URL . '/earnix-live-data/' . $gold_photo); ?>"
                             alt="" width="34" height="34" loading="lazy" decoding="async">
                        <span class="emw-gold-mark"><?php echo esc_html($row['symbol'] === 'EMAMI' ? '۱' : $row['icon']); ?></span>
                    <?php else : ?>
                        <span><?php echo esc_html($row['icon']); ?></span>
                    <?php endif; ?>
                    <?php if ($gold_photo === '' && !empty($row['logo'])) : ?>
                        <img class="emw-asset-logo" src="<?php echo esc_url($row['logo'], ['https']); ?>" alt="" width="34" height="34"
                             loading="lazy" decoding="async" referrerpolicy="no-referrer">
                    <?php endif; ?>
                </span>
                <span class="emw-asset-name"><strong dir="auto"><?php echo esc_html($row['name']); ?></strong>
                    <small><bdi><?php echo esc_html($row['symbol']); ?></bdi><?php if ($stale) : ?><span>آخرین نرخ موجود</span><?php endif; ?></small></span>
                <span class="emw-quote"><strong><bdi><?php echo esc_html(earnix_home_market_value($price, $digits)); ?></bdi> <small><?php echo esc_html($row['unit']); ?></small></strong>
                    <?php if ($secondary) : ?><small>≈ <?php echo esc_html(earnix_home_market_value($price * $tether['price'])); ?> تومان</small><?php endif; ?>
                </span>
                <span class="emw-asset-move"><?php if ($change === null) : ?>
                    <span class="emw-change"><span class="screen-reader-text">تغییر ۲۴ ساعته در دسترس نیست</span><span aria-hidden="true">—</span></span>
                <?php else : earnix_home_market_change($change); endif; ?>
                    <?php earnix_home_market_spark($row['series'], 'روند هفت‌روزهٔ ' . $row['name']); ?></span>
                <?php foreach ($comparison_columns as $field => $label) : ?>
                    <span class="emw-asset-comparison">
                        <small><?php echo esc_html($label); ?></small>
                        <bdi dir="ltr"><?php echo esc_html($comparison[$field]); ?></bdi>
                    </span>
                <?php endforeach; ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function earnix_home_market_grid(array $snapshot): string {
    $has_recent_data = static fn(array $row): bool => ($row['time'] ?? 0) >= time() - 3 * DAY_IN_SECONDS;
    $trending = array_values(array_filter($snapshot['trending'] ?? [], $has_recent_data));
    $popular = array_values(array_filter($snapshot['popular'] ?? [], $has_recent_data));
    $gold = array_values(array_filter($snapshot['gold'] ?? [], $has_recent_data));
    $tether = $has_recent_data($snapshot['tether'] ?? []) ? $snapshot['tether'] : [];
    $global = ($snapshot['global']['timestamp'] ?? 0) >= time() - 3 * DAY_IN_SECONDS ? $snapshot['global'] : [];
    $sentiment = $has_recent_data($snapshot['sentiment'] ?? []) ? $snapshot['sentiment'] : [];
    $asset_tabs = $trending ? ['trending' => 'ترندها', 'popular' => 'ارزهای رایج', 'gold' => 'طلا و سکه'] : ['popular' => 'ارزهای رایج', 'trending' => 'ترندها', 'gold' => 'طلا و سکه'];
    $news_tabs = ['latest' => 'خبرها', 'official' => 'اطلاعیه‌ها', 'analysis' => 'تحلیل‌ها'];
    $analysis = [];
    foreach (array_slice(earnix_editorial_scenarios(), 0, 3, true) as $key => [$market, $title]) {
        $analysis[] = ['title' => $title, 'link' => home_url('/market-analysis/#scenario-' . $key), 'source' => $market];
    }
    $official = array_map(static function (array $notice): array {
        $notice['title'] = earnix_home_market_notice_title($notice) ?: 'اطلاعیهٔ رسمی ' . $notice['source'];
        return $notice;
    }, $snapshot['official'] ?? []);
    $news_views = ['latest' => earnix_home_market_news(), 'official' => $official, 'analysis' => $analysis];
    $asset_views = ['trending' => $trending, 'popular' => $popular, 'gold' => $gold];
    $maximum = $global['cap'] ?? null;
    $scale = $maximum >= 1e12 ? [1e12, 'تریلیون دلار'] : [1e9, 'میلیارد دلار'];
    $fear_label = isset($sentiment['value']) ? match (true) {
        $sentiment['value'] < 25 => 'ترس شدید', $sentiment['value'] < 45 => 'ترس', $sentiment['value'] <= 55 => 'خنثی',
        $sentiment['value'] <= 75 => 'طمع', default => 'طمع شدید',
    } : '';
    ob_start();
    ?>
    <div class="emw-metrics">
        <section class="emw-metric emw-metric--cap" aria-labelledby="emw-cap-title">
            <h3 id="emw-cap-title"><span class="dashicons dashicons-chart-area" aria-hidden="true"></span>ارزش بازار رمزارزها</h3>
            <div class="emw-metric-value"><strong><?php echo esc_html($maximum ? earnix_home_market_value($maximum / $scale[0], 2) : '—'); ?></strong>
                <?php if ($maximum) : ?><small><?php echo esc_html($scale[1]); ?></small><?php endif; ?></div>
            <div class="emw-metric-meta">
                <?php earnix_home_market_change($global['change'] ?? null); ?>
                <?php if (!empty($global['timestamp'])) : ?><time datetime="<?php echo esc_attr(gmdate(DATE_ATOM, $global['timestamp'])); ?>"><?php echo esc_html(earnix_home_market_time($global['timestamp'])); ?></time><?php endif; ?>
            </div>
            <?php if ($maximum) earnix_home_market_spark($snapshot['cap_trend'] ?? [], 'روند ثبت‌شدهٔ ارزش بازار در هفت روز اخیر'); ?>
        </section>
        <section class="emw-metric emw-metric--sentiment" aria-labelledby="emw-fng-title">
            <h3 id="emw-fng-title"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span>ترس و طمع بیت‌کوین</h3>
            <?php if ($fear_label) : ?>
                <div class="emw-metric-value"><strong><?php echo esc_html(earnix_home_market_value($sentiment['value'])); ?></strong><small><?php echo esc_html($fear_label); ?></small></div>
                <div class="emw-gauge" role="meter" aria-label="شاخص ترس و طمع" aria-valuemin="0" aria-valuemax="100"
                    aria-valuenow="<?php echo (int) $sentiment['value']; ?>" aria-valuetext="<?php echo esc_attr($fear_label); ?>">
                    <span style="--emw-score:<?php echo (int) $sentiment['value']; ?>%"></span>
                </div>
                <div class="emw-gauge-labels" aria-hidden="true"><span>ترس</span><span>طمع</span></div>
            <?php else : ?><div class="emw-metric-value"><strong>—</strong></div><?php endif; ?>
        </section>
        <section class="emw-metric emw-metric--tether" aria-labelledby="emw-tether-title">
            <h3 id="emw-tether-title"><span class="emw-tether-icon" aria-hidden="true">₮</span><a href="<?php echo esc_url(earnix_live_symbol_url('usdt')); ?>">قیمت تتر</a></h3>
            <div class="emw-metric-value"><strong><?php echo esc_html(earnix_home_market_value($tether['price'] ?? null)); ?></strong><?php if ($tether) : ?><small>تومان</small><?php endif; ?></div>
            <div class="emw-metric-meta">
                <?php earnix_home_market_change($tether['change'] ?? null); ?>
                <?php if ($tether) : ?><time datetime="<?php echo esc_attr(gmdate(DATE_ATOM, $tether['time'])); ?>"><?php echo esc_html(earnix_home_market_time($tether['time'])); ?></time><?php endif; ?>
            </div>
            <?php if ($tether) earnix_home_market_spark($snapshot['tether_trend'] ?? [], 'روند ثبت‌شدهٔ نرخ تتر در هفت روز اخیر'); ?>
        </section>
        <section class="emw-metric emw-metric--share" aria-labelledby="emw-share-title">
            <h3 id="emw-share-title"><span class="dashicons dashicons-chart-pie" aria-hidden="true"></span>سهم از ارزش بازار</h3>
            <dl class="emw-share">
                <?php foreach (['btc' => 'بیت‌کوین', 'eth' => 'اتریوم'] as $id => $label) :
                    $share = $global[$id] ?? null;
                    ?>
                    <div><dt><?php echo esc_html($label); ?></dt>
                        <dd><bdi><?php echo esc_html($share !== null ? earnix_home_market_value($share, 1) . '٪' : '—'); ?></bdi></dd>
                        <?php if ($share !== null) : ?>
                            <span class="emw-share-bar" data-asset="<?php echo esc_attr($id); ?>" aria-hidden="true"><i style="--emw-share:<?php echo (int) round(min(100, max(0, $share))); ?>%"></i></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>

    <section class="emw-card emw-assets" aria-labelledby="emw-assets-title">
        <header class="emw-card-top">
            <h3 id="emw-assets-title"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span>دیده‌بان دارایی‌ها</h3>
            <?php earnix_home_market_tabs($asset_tabs, 'assets', 'فهرست دارایی‌ها'); ?>
        </header>
        <?php foreach ($asset_tabs as $key => $label) : ?>
            <div id="emw-assets-<?php echo esc_attr($key); ?>" data-emw-pane <?php if ($key !== array_key_first($asset_tabs)) echo 'hidden'; ?>>
                <?php earnix_home_market_asset_list($asset_views[$key], $tether, $key === 'gold'); ?>
                <a class="emw-card-link" href="<?php echo esc_url(home_url($key === 'gold' ? '/gold-prices/' : '/crypto-market-map/')); ?>"><?php echo $key === 'gold' ? 'قیمت طلا و ارز' : 'نقشهٔ بازار ارز دیجیتال'; ?> <span aria-hidden="true">←</span></a>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="emw-card emw-news" aria-labelledby="emw-news-title">
        <header class="emw-card-top">
            <h3 id="emw-news-title"><span class="dashicons dashicons-media-document" aria-hidden="true"></span>تازه‌های بازار</h3>
            <?php earnix_home_market_tabs($news_tabs, 'news', 'نوع خبر و تحلیل'); ?>
        </header>
        <?php foreach ($news_views as $key => $rows) : ?>
            <div id="emw-news-<?php echo esc_attr($key); ?>" data-emw-pane <?php if ($key !== 'latest') echo 'hidden'; ?>>
                <?php earnix_home_market_news_list($rows, 'اطلاعیهٔ تازه‌ای در دسترس نیست.'); ?>
                <a class="emw-card-link" href="<?php echo esc_url(home_url(match ($key) {
                    'analysis' => '/market-analysis/', 'official' => '/financial-news/#wire-title', default => '/financial-news/',
                })); ?>"><?php echo match ($key) { 'analysis' => 'همهٔ تحلیل‌ها', 'official' => 'همهٔ اطلاعیه‌ها', default => 'همهٔ اخبار مالی' }; ?> <span aria-hidden="true">←</span></a>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
    return ob_get_clean();
}

function earnix_home_market_render(array $snapshot): string {
    ob_start();
    ?>
    <section id="earnix-home-market" class="earnix-home-market" dir="rtl" aria-labelledby="earnix-home-market-title"
        data-emw-endpoint="<?php echo esc_url(rest_url('earnix/v1/homepage-market')); ?>" data-emw-version="<?php echo (int) ($snapshot['version'] ?? 0); ?>">
        <div class="emw-inner">
            <header class="emw-heading">
                <div class="emw-title">
                    <span class="emw-title-icon dashicons dashicons-chart-line" aria-hidden="true"></span>
                    <div><h2 id="earnix-home-market-title">نبض بازار</h2><p>روند دارایی‌ها، شاخص‌های ارز دیجیتال و تازه‌های مالی</p></div>
                </div>
                <a href="<?php echo esc_url(home_url('/live-data/')); ?>">همهٔ داده‌های بازار <span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></a>
            </header>
            <div class="emw-grid" data-emw-grid><?php echo earnix_home_market_grid($snapshot); ?></div>
        </div>
    </section>
    <?php
    return ob_get_clean();
}
