<?php
defined('ABSPATH') || exit;

$markets = Earnix_Portfolio::MARKETS;
$currencies = Earnix_Portfolio::CURRENCIES;
$rows = Earnix_Portfolio::rows(get_current_user_id());
[$invalid, $form_error] = Earnix_Portfolio::failure();
$edit_id = Earnix_Portfolio::id(Earnix_Portfolio::text($_GET, 'portfolio_edit'));
$delete_id = Earnix_Portfolio::id(Earnix_Portfolio::text($_GET, 'portfolio_delete'));
$editing = $rows[$edit_id] ?? null;
$deleting = $rows[$delete_id] ?? null;
$filter = Earnix_Portfolio::text($_GET, 'portfolio_filter');
$filter = isset($markets[$filter]) ? $filter : '';
$filter_query = $filter === '' ? [] : ['portfolio_filter' => $filter];
$selected = $editing['market'] ?? $invalid['market'] ?? Earnix_Portfolio::text($_GET, 'market');
$market = isset($markets[$selected]) ? $selected : 'gold';
$rules = $markets[$market];
$values = $invalid ?: ($editing ?? []);
$automatic = in_array($market, Earnix_Portfolio_Valuation::MARKETS, true);
$saved_quote = $values['valuation'] ?? null;
$using_lots = $market === 'forex' && ($values['unit'] ?? 'lot') === 'lot';
$guide = match ($market) {
    'gold' => 'نوع دقیق طلا یا سکه را وارد کنید. برای طلای ۱۸ عیار «گرم»، برای سکه «عدد» و برای طلای جهانی «اونس» را انتخاب کنید. با وارد کردن مقدار، ارزش بر پایهٔ قیمت مرجع سایت محاسبه می‌شود.',
    'crypto' => 'نمادی مثل BTC یا ETH را وارد کنید و تعداد را بنویسید. ارزش کل با قیمت موجود سایت و به ارز مظنهٔ همان قیمت نمایش داده می‌شود.',
    'forex' => 'جفت‌ارزی مثل EUR/USD و حجم را وارد کنید. برای لات، تعداد واحد در هر لات را طبق مشخصات قرارداد کارگزاری بررسی کنید. حاصل، ارزش اسمی حجم به ارز دوم جفت‌ارز با نرخ مرجع روزانه است.',
    default => 'نام یا نماد سهم، تعداد سهام و ارزش کل را وارد کنید و ارز ارزش‌گذاری را انتخاب کنید.',
};
$counts = array_fill_keys(array_keys($markets), 0);
foreach ($rows as $holding) {
    ++$counts[$holding['market']];
}
$visible = $filter === '' ? $rows : array_filter($rows, static fn(array $holding) => $holding['market'] === $filter);
$status = Earnix_Portfolio::text($_GET, 'portfolio_status');
$notice = match ($status) {
    'added' => 'دارایی ثبت شد.',
    'updated' => 'تغییرات ذخیره شد.',
    'deleted' => 'دارایی حذف شد.',
    'missing' => 'دارایی موردنظر پیدا نشد.',
    'error' => 'حذف انجام نشد. دوباره تلاش کنید.',
    default => ($edit_id && !$editing) || ($delete_id && !$deleting) ? 'دارایی موردنظر پیدا نشد.' : '',
};
$error_notice = in_array($status, ['missing', 'error'], true) || (($edit_id && !$editing) || ($delete_id && !$deleting));
$edit_query = $editing ? ['portfolio_edit' => $edit_id] : ['market' => $market];
$table_url = Earnix_Portfolio::url($filter_query + ['market' => $market], 'portfolio-holdings');
?>
<section class="earnix-plan earnix-plan-history earnix-portfolio" dir="rtl" aria-labelledby="portfolio-title">
    <header class="earnix-plan-card earnix-plan-history-header earnix-portfolio-header">
        <span class="earnix-plan-history-emblem dashicons dashicons-portfolio" aria-hidden="true"></span>
        <div>
            <h1 id="portfolio-title">پرتفوی من</h1>
            <p>دارایی‌هایتان را به تفکیک بازار ثبت و مدیریت کنید.</p>
        </div>
        <a class="earnix-plan-secondary" href="#portfolio-holdings">مشاهدهٔ دارایی‌ها</a>
    </header>

    <section class="earnix-portfolio-register" aria-labelledby="portfolio-register-title">
        <h2 id="portfolio-register-title">انتخاب بازار</h2>
        <nav class="earnix-portfolio-markets" aria-label="بازارهای پرتفوی">
            <?php foreach ($markets as $key => $category) : ?>
                <a class="earnix-portfolio-market" data-market="<?php echo esc_attr($key); ?>"
                    href="<?php echo esc_url(Earnix_Portfolio::url($filter_query + ['market' => $key], 'portfolio-form')); ?>"
                    <?php if ($market === $key) echo 'aria-current="true"'; ?>>
                    <span class="earnix-portfolio-market-icon dashicons dashicons-<?php echo esc_attr($category['icon']); ?>" aria-hidden="true"></span>
                    <span class="earnix-portfolio-market-name"><?php echo esc_html($category['label']); ?></span>
                    <small><?php echo esc_html(Earnix_Portfolio::number((string) $counts[$key])); ?> دارایی</small>
                </a>
            <?php endforeach; ?>
        </nav>

        <form class="earnix-plan-card earnix-portfolio-form" method="post" id="portfolio-form" tabindex="-1"
            action="<?php echo esc_url(Earnix_Portfolio::url($filter_query + $edit_query, 'portfolio-form')); ?>"
            aria-labelledby="portfolio-form-title" aria-describedby="portfolio-form-guide"
            <?php if ($automatic) : ?>
                data-valuation-url="<?php echo esc_url(rest_url('earnix/v1/portfolio-valuation')); ?>"
                data-valuation-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
                data-currency="<?php echo esc_attr($rules['currency']); ?>"
            <?php endif; ?><?php if ($using_lots) echo ' data-lot'; ?>>
            <div class="earnix-portfolio-form-heading">
                <h3 id="portfolio-form-title"><?php echo $editing ? 'ویرایش دارایی' : 'ثبت دارایی'; ?></h3>
                <span class="earnix-plan-history-status" data-status="ready"><?php echo esc_html($rules['label']); ?></span>
            </div>
            <?php if ($form_error !== '') : ?>
                <p class="earnix-plan-feedback is-error" role="alert"><?php echo esc_html($form_error); ?></p>
            <?php endif; ?>
            <?php wp_nonce_field('earnix_portfolio_save_' . ($editing ? $edit_id : 0), '_earnix_portfolio_nonce', false); ?>
            <input type="hidden" name="portfolio_action" value="save">
            <?php if ($automatic) : ?>
                <input type="hidden" name="pricing_mode" value="<?php echo $saved_quote ? 'keep' : 'manual'; ?>">
            <?php endif; ?>
            <input type="hidden" name="holding_id" value="<?php echo $editing ? esc_attr((string) $edit_id) : ''; ?>">
            <input type="hidden" name="market" value="<?php echo esc_attr($market); ?>">
            <input type="hidden" name="portfolio_filter" value="<?php echo esc_attr($filter); ?>">
            <div class="earnix-portfolio-fields" <?php if (count($rules['units']) > 1) echo 'data-has-unit'; ?>>
                <label class="earnix-portfolio-name">
                    <span><?php echo esc_html($rules['name']); ?></span>
                    <input type="text" name="name" dir="auto" maxlength="80" required
                        placeholder="<?php echo esc_attr($rules['example']); ?>" value="<?php echo esc_attr($values['name'] ?? ''); ?>"
                        <?php if ($automatic) echo 'list="portfolio-asset-options"'; ?>>
                </label>
                <?php if ($automatic) : ?>
                    <datalist id="portfolio-asset-options">
                        <?php foreach (Earnix_Portfolio_Valuation::suggestions($market) as $suggestion) : ?>
                            <option value="<?php echo esc_attr($suggestion); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                <?php endif; ?>
                <label>
                    <span><?php echo esc_html($rules['amount']); ?></span>
                    <input type="text" name="quantity" data-portfolio-number dir="ltr" inputmode="<?php echo $market === 'stocks' ? 'numeric' : 'decimal'; ?>"
                        maxlength="40" required value="<?php echo esc_attr($values['quantity'] ?? ''); ?>">
                </label>
                <?php if (count($rules['units']) > 1) : ?>
                    <label>
                        <span>واحد مقدار</span>
                        <select name="unit">
                            <?php foreach ($rules['units'] as $unit_code => $unit_label) : ?>
                                <option value="<?php echo esc_attr($unit_code); ?>" <?php selected($values['unit'] ?? '', $unit_code); ?>><?php echo esc_html($unit_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php else : ?>
                    <input type="hidden" name="unit" value="<?php echo esc_attr(array_key_first($rules['units'])); ?>">
                <?php endif; ?>
                <?php if ($market === 'forex') : ?>
                    <label data-valuation-contract <?php if (!$using_lots) echo 'hidden'; ?>>
                        <span>تعداد واحد در هر لات</span>
                        <input type="text" name="contract_size" data-portfolio-number dir="ltr" inputmode="numeric" maxlength="24"
                            value="<?php echo esc_attr($values['contract_size'] ?? $saved_quote['contract_size'] ?? '100000'); ?>"
                            <?php if (!$using_lots) echo 'disabled'; ?>>
                    </label>
                <?php endif; ?>
                <label>
                    <span>ارزش کل این دارایی</span>
                    <input type="text" name="value" data-portfolio-number dir="ltr" inputmode="decimal" maxlength="40" required
                        <?php if ($saved_quote) echo 'readonly'; ?>
                        value="<?php echo esc_attr($values['value'] ?? ''); ?>">
                </label>
                <label>
                    <span>ارز ارزش‌گذاری</span>
                    <select name="currency" <?php if ($saved_quote) echo 'disabled'; ?>>
                        <?php foreach ($currencies as $code => $label) : ?>
                            <option value="<?php echo esc_attr($code); ?>" <?php selected($values['currency'] ?? $rules['currency'], $code); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="earnix-plan-actions">
                <button type="submit" class="earnix-plan-primary">
                    <span class="dashicons dashicons-<?php echo $editing ? 'saved' : 'plus-alt2'; ?>" aria-hidden="true"></span>
                    <?php echo $editing ? 'ذخیرهٔ تغییرات' : 'ثبت دارایی'; ?>
                </button>
                <?php if ($editing) : ?>
                    <a class="earnix-plan-secondary" href="<?php echo esc_url($table_url); ?>">انصراف</a>
                <?php endif; ?>
                <?php if ($automatic) : ?>
                    <p class="earnix-portfolio-manual" data-valuation-status role="status"><?php echo $saved_quote ? esc_html(Earnix_Portfolio_Valuation::note($saved_quote)) : ''; ?></p>
                <?php endif; ?>
            </div>
        </form>
        <p id="portfolio-form-guide" class="earnix-portfolio-manual"><?php echo esc_html($guide); ?>
            <?php if ($automatic) : ?> اگر برای دارایی نرخ معتبری در دسترس نبود، ارزش و ارز آن را دستی وارد کنید.<?php endif; ?>
        </p>
    </section>

    <section class="earnix-plan-card earnix-plan-history-list earnix-portfolio-holdings" id="portfolio-holdings" tabindex="-1" aria-labelledby="portfolio-holdings-title">
        <div class="earnix-portfolio-list-heading">
            <h2 id="portfolio-holdings-title">دارایی‌های ثبت‌شده</h2>
            <span><?php echo esc_html(Earnix_Portfolio::number((string) count($visible))); ?> دارایی</span>
        </div>
        <?php if ($rows) : ?>
            <nav class="earnix-portfolio-filters" aria-label="فیلتر دارایی‌ها">
                <?php foreach (['' => 'همهٔ بازارها'] + array_map(static fn(array $item) => $item['label'], $markets) as $key => $label) :
                    $query = $key === '' ? [] : ['portfolio_filter' => $key];
                    ?>
                    <a href="<?php echo esc_url(Earnix_Portfolio::url($query + ['market' => $market], 'portfolio-holdings')); ?>"
                        <?php if ($filter === $key) echo 'aria-current="true"'; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?php if ($notice !== '') : ?>
            <p class="earnix-plan-feedback<?php echo $error_notice ? ' is-error' : ''; ?>" role="<?php echo $error_notice ? 'alert' : 'status'; ?>"><?php echo esc_html($notice); ?></p>
        <?php endif; ?>
        <?php if ($deleting) : ?>
            <form class="earnix-portfolio-delete" id="portfolio-delete" method="post" action="<?php echo esc_url($table_url); ?>" aria-labelledby="portfolio-delete-title">
                <h3 id="portfolio-delete-title">«<?php echo esc_html($deleting['name']); ?>» از پرتفوی حذف شود؟</h3>
                <?php wp_nonce_field('earnix_portfolio_delete_' . $delete_id, '_earnix_portfolio_nonce', false); ?>
                <input type="hidden" name="portfolio_action" value="delete">
                <input type="hidden" name="holding_id" value="<?php echo esc_attr((string) $delete_id); ?>">
                <input type="hidden" name="portfolio_filter" value="<?php echo esc_attr($filter); ?>">
                <div class="earnix-plan-actions">
                    <a class="earnix-plan-secondary" href="<?php echo esc_url($table_url); ?>">انصراف</a>
                    <button class="earnix-plan-history-confirm" type="submit">حذف دارایی</button>
                </div>
            </form>
        <?php endif; ?>
        <?php if (!$visible) : ?>
            <div class="earnix-portfolio-empty">
                <span class="dashicons dashicons-portfolio" aria-hidden="true"></span>
                <h3><?php echo $filter === '' ? 'هنوز دارایی‌ای ثبت نکرده‌اید' : 'دارایی‌ای در این بازار ثبت نشده است'; ?></h3>
                <a href="<?php echo esc_url(Earnix_Portfolio::url($filter_query + ['market' => $filter ?: $market], 'portfolio-form')); ?>">ثبت دارایی</a>
            </div>
        <?php else : ?>
            <p class="earnix-portfolio-scroll-hint">برای دیدن همهٔ ستون‌ها، جدول را افقی پیمایش کنید.</p>
            <div class="earnix-plan-history-table earnix-portfolio-table" role="region" aria-label="جدول دارایی‌های پرتفوی" tabindex="0">
                <table>
                    <caption class="screen-reader-text">دارایی‌های ثبت‌شده، از تازه‌ترین</caption>
                    <thead>
                        <tr>
                            <th scope="col">دارایی</th>
                            <th scope="col">بازار</th>
                            <th scope="col">مقدار</th>
                            <th scope="col">ارزش ثبت‌شده</th>
                            <th scope="col">عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($visible as $id => $holding) :
                            $category = $markets[$holding['market']];
                            $edit_label = 'ویرایش ' . $holding['name'];
                            $delete_label = 'حذف ' . $holding['name'];
                            ?>
                            <tr data-history-tone="<?php echo esc_attr($category['tone']); ?>">
                                <td><strong><bdi><?php echo esc_html($holding['name']); ?></bdi></strong></td>
                                <td><span class="earnix-plan-history-status"><?php echo esc_html($category['label']); ?></span></td>
                                <td><bdi><?php echo esc_html(Earnix_Portfolio::number($holding['quantity'])); ?></bdi> <small><?php echo esc_html($category['units'][$holding['unit']] ?? ''); ?></small></td>
                                <td><bdi><?php echo esc_html(Earnix_Portfolio::number($holding['value'])); ?></bdi> <small class="earnix-plan-history-detail"><?php echo esc_html($currencies[$holding['currency']] ?? $holding['currency']); ?></small></td>
                                <td>
                                    <div class="earnix-plan-history-actions">
                                        <a class="earnix-plan-history-icon" title="<?php echo esc_attr($edit_label); ?>" aria-label="<?php echo esc_attr($edit_label); ?>"
                                            href="<?php echo esc_url(Earnix_Portfolio::url($filter_query + ['portfolio_edit' => $id], 'portfolio-form')); ?>">
                                            <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                                        </a>
                                        <a class="earnix-plan-history-icon earnix-plan-history-delete" title="<?php echo esc_attr($delete_label); ?>" aria-label="<?php echo esc_attr($delete_label); ?>"
                                            href="<?php echo esc_url(Earnix_Portfolio::url($filter_query + ['portfolio_delete' => $id, 'market' => $market], 'portfolio-delete')); ?>">
                                            <span class="dashicons dashicons-trash" aria-hidden="true"></span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</section>
