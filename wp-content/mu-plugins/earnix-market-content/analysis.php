<?php defined('ABSPATH') || exit; ?>

<header class="scenario-mast"><p class="editorial-kicker">اتاق سناریو</p><h1>تحلیل بازار</h1><p>یک فرض آموزشی را انتخاب کنید و مشخص کنید چه داده‌ای آن را تقویت می‌کند و چه چیزی نظر شما را عوض می‌کند.</p></header>

<section class="scenario-desk" data-scenarios aria-label="سناریوهای تحلیلی بازار">
    <div class="scenario-desk__options" role="group" aria-label="انتخاب بازار" data-scenario-options hidden>
        <?php foreach (earnix_editorial_scenarios() as $key => [$market]) : ?><button type="button" data-scenario-choice="<?php echo esc_attr($key); ?>" aria-controls="scenario-<?php echo esc_attr($key); ?>" aria-pressed="<?php echo $key === 'gold' ? 'true' : 'false'; ?>"><?php echo esc_html($market); ?></button><?php endforeach; ?>
    </div>
    <?php foreach (earnix_editorial_scenarios() as $key => [$market, $title, $setup, $evidence, $invalidation, $route, $action]) : ?>
        <article class="scenario-card scenario-card--<?php echo esc_attr($key); ?>" data-scenario="<?php echo esc_attr($key); ?>" id="scenario-<?php echo esc_attr($key); ?>">
            <div class="scenario-card__setup"><p><?php echo esc_html($market); ?> · فرض آموزشی</p><h2><?php echo esc_html($title); ?></h2><p><?php echo esc_html($setup); ?></p></div>
            <dl><div><dt>چه چیزی را بررسی کنیم؟</dt><dd><?php echo esc_html($evidence); ?></dd></div><div><dt>چه وقت فرضیه را بازبینی کنیم؟</dt><dd><?php echo esc_html($invalidation); ?></dd></div></dl>
            <a class="editorial-button" href="<?php echo esc_url(earnix_editorial_url($route)); ?>"><?php echo esc_html($action); ?></a>
        </article>
    <?php endforeach; ?>
</section>

<section class="scenario-notebook"><h2>یادداشت قبل از تحلیل</h2><ol><li>بازهٔ زمانی و واحد قیمت را بنویسید.</li><li>مشاهدهٔ واقعی را از برداشت خودتان جدا ثبت کنید.</li><li>یک شرط صریح برای بازبینی نظر مشخص کنید.</li></ol><a href="<?php echo esc_url(earnix_editorial_url('live-data')); ?>">بررسی داده‌های بازار</a></section>
<?php earnix_editorial_posts('market-analysis', 'تازه‌ترین تحلیل‌های منتشرشده'); ?>
