<?php
defined('ABSPATH') || exit;

$requested = earnix_symbol_requested();
$selected = $catalog[$requested] ?? null;
$families = earnix_live_groups();
$symbol_glyphs = ['usd' => '$', 'eur' => '€', 'gbp' => '£', 'try' => '₺', 'usdjpy' => '¥', 'btc' => '₿', 'eth' => 'Ξ', 'usdt' => '₮', 'doge' => 'Ð'];
?>
<?php if ($selected) : ?>
    <?php require __DIR__ . '/symbol-detail.php'; ?>
<?php else : ?>
    <header class="symbols-mast"><div><p>از کد تا مشخصات بازار</p><h1>نمادهای معاملاتی</h1><p>مثل یک فرهنگ نماد جست‌وجو کنید. واحد قیمت در شناسنامهٔ هر دارایی مشخص است.</p></div><bdi aria-hidden="true">EUR/USD<br>XAU/USD<br>BTC/USD</bdi></header>
    <?php if ($requested !== '') : ?><p class="live-inline-note">این نماد در فهرست فعلی پیدا نشد. نام یا کد دیگری را جست‌وجو کنید.</p><?php endif; ?>
<?php endif; ?>

<section class="symbol-index" data-symbol-index aria-labelledby="symbols-list-title">
    <header class="symbol-index__header">
        <div class="symbol-index__heading">
            <span class="symbol-index__mark"><?php earnix_live_icon('index-card'); ?></span>
            <h2 id="symbols-list-title">فهرست نمادها</h2>
        </div>
        <p data-live-status role="status"></p>
    </header>
    <div class="symbol-index__filters" data-symbol-filters hidden>
        <label for="symbols-search">جست‌وجوی نام یا کد
            <span class="symbol-index__control">
                <?php earnix_live_icon('search'); ?>
                <input id="symbols-search" type="search" placeholder="مثلاً EURUSD یا نفت">
            </span>
        </label>
        <label for="symbols-group">گروه نماد
            <span class="symbol-index__control">
                <select id="symbols-group">
                    <option value="all">همهٔ گروه‌ها</option>
                    <?php foreach ($families as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php earnix_live_icon('arrow-down-alt2'); ?>
            </span>
        </label>
        <p class="symbol-index__count" data-symbol-count role="status"></p>
    </div>
    <ul class="symbol-index__grid" role="list">
        <?php foreach ($catalog as $key => [$code, $label, $group]) :
            $artwork = match ($key) {
                'gold-18k', 'gold-mesghal', 'xau' => 'gold',
                'coin-emami', 'coin-half', 'coin-quarter' => 'coin',
                'xag' => 'silver',
                'brent', 'wti' => 'oil',
                'dow', 'sp500', 'ndx' => 'index',
                default => '',
            };
            $glyph = $symbol_glyphs[$key] ?? explode('/', $code, 2)[0];
        ?>
            <li data-symbol-item="<?php echo esc_attr($group); ?>">
                <a class="symbol-index__card" href="<?php echo esc_url(earnix_live_symbol_url($key)); ?>"<?php if ($requested === $key) : ?> aria-current="page"<?php endif; ?>>
                    <span class="symbol-index__identity">
                        <span class="symbol-index__mark symbol-index__badge" aria-hidden="true"<?php if ($artwork !== '') : ?> data-artwork="<?php echo esc_attr($artwork); ?>"<?php endif; ?> data-glyph="<?php echo esc_attr($glyph); ?>"<?php if (strlen($glyph) > 2 && !isset($symbol_glyphs[$key])) : ?> data-ticker<?php endif; ?>></span>
                        <span class="symbol-index__name"><strong><?php echo esc_html($label); ?></strong><bdi><?php echo esc_html($code); ?></bdi></span>
                    </span>
                    <span class="symbol-index__card-meta">
                        <span class="symbol-index__group"><?php echo esc_html($families[$group]); ?></span>
                        <span class="symbol-index__arrow"><?php earnix_live_icon($requested === $key ? 'saved' : 'arrow-left-alt2'); ?></span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<p class="live-inline-note">کارگزاری‌ها می‌توانند پسوند، اندازهٔ قرارداد و نام‌گذاری متفاوت داشته باشند. مشخصات سفارش را در پلتفرم و نوع حساب خودتان تطبیق دهید.</p>
<?php if ($selected) : ?>
    <?php [$credit_name, $credit_url] = earnix_symbol_quote_source($selected); ?>
    <?php if ($selected[4] === 'official') : ?>
        <p class="live-inline-note"><a href="<?php echo esc_url($credit_url); ?>">مشاهدهٔ شاخص در وب‌سایت ناشر</a></p>
    <?php endif; ?>
<?php endif; ?>
