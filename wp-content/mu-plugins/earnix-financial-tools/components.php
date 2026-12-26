<?php

defined('ABSPATH') || exit;

function earnix_tools_url(string $slug): string {
    return home_url('/' . $slug . '/');
}

function earnix_tools_icon(string $name): void {
    ?><span class="dashicons dashicons-<?php echo esc_attr($name); ?>" aria-hidden="true"></span><?php
}

function earnix_tools_cards(array $slugs, array $pages): void {
    ?>
    <div class="earnix-tools__cards">
        <?php foreach ($slugs as $slug) : $page = $pages[$slug]; ?>
            <a class="earnix-tool-card" href="<?php echo esc_url(earnix_tools_url($slug)); ?>">
                <span class="earnix-tool-card__icon"><?php earnix_tools_icon($page['icon']); ?></span>
                <h3><?php echo esc_html($page['name']); ?></h3><p><?php echo esc_html($page['intro']); ?></p>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
}

function earnix_tools_calc(string $key, string $title, string $intro, array $fields, array $results, string $note = '', array $settings = []): void {
    ?>
    <section class="earnix-calc" id="calc-<?php echo esc_attr($key); ?>" aria-labelledby="title-<?php echo esc_attr($key); ?>" data-calc="<?php echo esc_attr($key); ?>"<?php if (isset($settings['url'])) : ?> data-rate-url="<?php echo esc_url($settings['url']); ?>"<?php endif; ?>>
        <div class="earnix-calc__form">
            <h2 id="title-<?php echo esc_attr($key); ?>"><?php echo esc_html($title); ?></h2>
            <p><?php echo esc_html($intro); ?></p>
            <form data-calc-form autocomplete="off">
                <div class="earnix-calc__fields">
                    <?php foreach ($fields as $field) : earnix_tools_field($key, $field); endforeach; ?>
                </div>
                <div class="earnix-calc__buttons">
                    <button type="submit" data-calc-button disabled>محاسبه</button>
                    <button type="reset" data-calc-button disabled>بازنشانی</button>
                    <?php if ($key === 'convert') : ?><button type="button" data-calc-swap disabled>جابه‌جایی مبدأ و مقصد</button><?php endif; ?>
                </div>
                <p class="earnix-calc__error" data-calc-error role="status" hidden></p>
                <noscript><p>برای انجام محاسبه، جاوااسکریپت مرورگر را فعال کنید.</p></noscript>
            </form>
        </div>
        <div class="earnix-calc__result" aria-live="polite" aria-atomic="true">
            <p class="earnix-calc__result-label">نتیجهٔ محاسبه</p>
            <dl>
                <?php foreach ($results as $index => [$name, $label, $default]) : ?>
                    <div<?php if ($index === 0) : ?> class="earnix-calc__primary-result"<?php endif; ?>>
                        <dt><?php echo esc_html($label); ?></dt><dd><output data-calc-result="<?php echo esc_attr($name); ?>"><?php echo esc_html($default); ?></output></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
            <?php if ($note !== '') : ?><p class="earnix-calc__note"><?php echo esc_html($note); ?></p><?php endif; ?>
            <p class="earnix-calc__context" data-calc-context hidden></p>
        </div>
    </section>
    <?php
}

function earnix_tools_field(string $key, array $field): void {
    [$name, $label, $default] = $field;
    $options = $field[3] ?? null;
    $help = $field[4] ?? '';
    $id = $key . '-' . $name;
    ?>
    <label class="earnix-calc__field"<?php if ($name === 'manualRate') : ?> data-manual-rate<?php endif; ?>>
        <span><?php echo esc_html($label); ?></span>
        <?php if (is_array($options)) : ?>
            <select name="<?php echo esc_attr($name); ?>"<?php disabled(true); ?><?php if ($help !== '') : ?> aria-describedby="<?php echo esc_attr($id); ?>-help"<?php endif; ?>>
                <?php foreach ($options as $value => $text) : ?>
                    <option value="<?php echo esc_attr($value); ?>"<?php selected($default, $value); ?>><?php echo esc_html($text); ?></option>
                <?php endforeach; ?>
            </select>
        <?php else : ?>
            <input name="<?php echo esc_attr($name); ?>" type="text"<?php if ($options === 'solar-datetime') : ?> placeholder="۱۴۰۵/۰۹/۲۲ ۱۵:۳۰"<?php else : ?> inputmode="decimal"<?php endif; ?> dir="ltr" value="<?php echo esc_attr($default); ?>" disabled<?php if ($help !== '') : ?> aria-describedby="<?php echo esc_attr($id); ?>-help"<?php endif; ?>>
        <?php endif; ?>
        <?php if ($help !== '') : ?><small id="<?php echo esc_attr($id); ?>-help"><?php echo esc_html($help); ?></small><?php endif; ?>
    </label>
    <?php
}

function earnix_tools_source_links(array $links): void {
    ?>
    <div class="earnix-tools__source-grid">
        <?php foreach ($links as [$label, $description, $url]) : ?>
            <a href="<?php echo esc_url($url); ?>"><strong><?php echo esc_html($label); ?></strong><span><?php echo esc_html($description); ?></span></a>
        <?php endforeach; ?>
    </div>
    <?php
}
