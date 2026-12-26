<?php defined('ABSPATH') || exit; ?>

<section class="gold-showcase" aria-labelledby="gold-page-title">
    <div class="gold-showcase__story">
        <p class="gold-showcase__market">بازار داخلی</p>
        <h1 id="gold-page-title">ارز و <span>طلا</span></h1>
        <p>قیمت دلار، طلای ۱۸ عیار و سکه در بازار ایران</p>
    </div>
    <div class="gold-showcase__art" aria-hidden="true">
        <img src="<?php echo esc_url(plugins_url('symbol-gold-hero.webp', __FILE__)); ?>" width="720" height="270" alt="">
    </div>
    <div class="gold-showcase__spot"><?php earnix_live_tiles(['gold-18k', 'usd'], $catalog); ?></div>
</section>

<div class="gold-floor">
    <section class="gold-ledger" aria-labelledby="gold-ledger-title">
        <div class="gold-ledger__head">
            <div>
                <h2 id="gold-ledger-title">تابلوی نرخ‌های داخلی</h2>
                <p data-live-status role="status">زمان‌ها به وقت تهران هستند.</p>
            </div>
            <button data-live-refresh hidden type="button"><?php earnix_live_icon('update'); ?> تازه‌سازی</button>
        </div>
        <details open><summary>مظنه و سکه</summary><?php earnix_live_tiles(['gold-mesghal', 'coin-emami', 'coin-half', 'coin-quarter'], $catalog); ?></details>
        <details open><summary>ارز</summary><?php earnix_live_tiles(['eur', 'gbp', 'aed', 'try'], $catalog); ?></details>
    </section>
    <section class="gold-ticket" data-receipt="gold" aria-labelledby="gold-ticket-title">
        <header class="gold-ticket__head">
            <span class="gold-ticket__icon"><?php earnix_live_icon('calculator'); ?></span>
            <div>
                <h2 id="gold-ticket-title">برآورد ارزش خام طلا</h2>
                <p>بر پایهٔ آخرین نرخ طلای ۱۸ عیار</p>
            </div>
        </header>
        <label for="gold-weight">وزن به گرم</label>
        <input id="gold-weight" type="text" inputmode="decimal" dir="ltr" value="2.5" data-input="weight" aria-describedby="gold-ticket-note" disabled>
        <div class="gold-ticket__total"><span>ارزش برآوردی</span><output for="gold-weight" data-out="result" role="status">—</output></div>
        <p id="gold-ticket-note" data-out="note">ارزش خام، حاصل ضرب وزن در نرخ هر گرم است. اجرت، مالیات و کارمزد در این برآورد جدا هستند.</p>
    </section>
</div>

<section class="gold-explain"><h2>مظنه، گرم و عدد سکه</h2><p>طلای ۱۸ عیار بر حسب گرم گزارش می‌شود. مظنهٔ طلای آب‌شده در این تابلو به ازای یک مثقال است و سکه بر حسب عدد قیمت‌گذاری می‌شود. برای مقایسه، ابتدا عیار و واحد وزن را یکسان کنید. نرخ خرید و فروش واقعی و اقلام فاکتور می‌توانند مبلغ نهایی را تغییر دهند.</p></section>
<?php earnix_live_sources([['مبدل ارز ارنومکس', earnix_live_url('currency-converter')]]); ?>
