<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Resources {
    public static function is_institution_directory(): bool {
        return is_page(['brokers', 'crypto-exchanges', 'stock-brokers', 'prop-firms', 'investment-funds', 'gold-platforms']);
    }

    public static function broker_links(): bool {
        if (!self::is_institution_directory()) {
            return false;
        }

        $brokers = [
            ['xChief', 'X-Chief-1.png', 'https://www.xchief.com/'],
            ['Errante', 'errante-png-logo-1.png', 'https://errante.com/'],
            ['OneRoyal', 'oneroyal-logo-300x150-1.png', 'https://www.oneroyal.com/en/'],
            ['Wingo Markets', 'vingo-transparent.png', 'https://wingomarkets.com/en'],
            ['FIBO Group', 'fibogrupe-logo-png-1.png', 'https://www.fibogroup.com/'],
        ];
        ?>
        <nav class="pf-featured pf-broker-links" aria-label="وب‌سایت رسمی بروکرها">
            <?php foreach ($brokers as [$name, $logo, $url]) : ?>
                <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">
                    <img src="<?php echo esc_url(plugins_url('assets/images/brokers/' . rawurlencode($logo), dirname(__DIR__) . '/propfirms-list.php')); ?>"
                        alt="<?php echo esc_attr($name); ?>" decoding="async">
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
        return true;
    }

    public static function render(array $firms, string $list_id, bool $broker = false, bool $exchange = false, bool $stock = false): void {
        $popular = array_values(array_filter($firms, static function ($firm) {
            return !$firm['source_status'] && $firm['reviews_count'] > 0;
        }));
        usort($popular, static function ($a, $b) {
            return ($b['reviews_count'] <=> $a['reviews_count']) ?: ($a['order'] <=> $b['order']);
        });
        $pairs = array_chunk(array_slice($popular, 0, 12), 2);
        $pairs = array_filter($pairs, static function ($pair) { return count($pair) === 2; });
        $guide_id = wp_unique_id('pf-guide-');
        $pairs_id = $pairs ? wp_unique_id('pf-pairs-') : $list_id;
        ?>
        <div class="pf-resources">
            <section class="pf-promo-grid" aria-label="ابزار و راهنمای Earnomax">
                <a class="pf-promo pf-promo--compare" href="#<?php echo esc_attr($pairs_id); ?>">
                    <h2><?php echo $stock ? 'کارگزاری‌ها را کنار هم ببینید' : ($exchange ? 'دو صرافی، یک نگاه' : ($broker ? 'دو بروکر، یک نگاه' : 'دو پراپ، یک نگاه')); ?></h2>
                    <p><?php echo $stock ? 'امتیاز کاربران، تعداد شعب و سامانه اختصاصی را مقایسه کنید.' : ($exchange ? 'امتیاز، کارمزد میکر و بازارهای معاملاتی را کنار هم ببینید.' : ($broker ? 'امتیاز، حداقل واریز و روش‌های پرداخت را کنار هم ببینید.' : 'امتیاز، محدودیت افت سرمایه و شرایط ارزیابی را کنار هم ببینید.')); ?></p>
                    <span>شروع مقایسه ←</span>
                </a>
                <a class="pf-promo pf-promo--guide" href="#<?php echo esc_attr($guide_id); ?>">
                    <h2><?php echo $stock ? 'راهنمای انتخاب کارگزاری' : ($exchange ? 'قبل از اولین انتقال چه بررسی کنیم؟' : ($broker ? 'قبل از افتتاح حساب چه بخوانیم؟' : 'قبل از خرید چالش چه بخوانیم؟')); ?></h2>
                    <p><?php echo $stock ? 'قبل از ثبت‌نام، خدمات موردنیاز، سامانه و مسیر پشتیبانی را بررسی کنید.' : ($exchange ? 'شبکه انتقال، هزینه برداشت و شرایط احراز هویت را چک کنید.' : ($broker ? 'چک‌لیست بررسی مجوز، هزینه معامله و شرایط برداشت.' : 'سه سؤال درباره هزینه، افت سرمایه و برداشت برای مقایسه قوانین پلن‌ها.')); ?></p>
                    <span>خواندن راهنما ←</span>
                </a>
            </section>

            <?php if ($pairs) : ?>
                <section class="pf-pair-section" id="<?php echo esc_attr($pairs_id); ?>">
                    <div class="pf-resource-header">
                        <div>
                            <h2><?php echo $stock ? 'مقایسه کارگزاری‌های پرنظر' : ($exchange ? 'مقایسه صرافی‌های پرنظر' : ($broker ? 'مقایسه بروکرهای پرنظر' : 'مقایسه پراپ‌فرم‌های پرنظر')); ?></h2>
                            <p>روی هر جفت بزنید تا مشخصاتشان کنار هم باز شود.</p>
                        </div>
                        <a href="#<?php echo esc_attr($list_id); ?>">انتخاب از فهرست ←</a>
                    </div>
                    <div class="pf-pair-grid">
                        <?php foreach ($pairs as $pair) self::pair($pair, $broker, $exchange, $stock); ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($stock) : ?>
                <article class="pf-resource-panel" id="<?php echo esc_attr($guide_id); ?>">
                    <h2>هنگام انتخاب کارگزاری بورس چه چیزهایی را بررسی کنیم؟</h2>
                    <p>ابتدا مشخص کنید کدام بازار و کدام خدمت را می‌خواهید. ممکن است دو کارگزاری تعداد شعب مشابهی داشته باشند، اما خدمات آنلاین، سامانه و مسیر رسیدگی به درخواست‌هایشان متفاوت باشد.</p>
                    <details class="pf-guide-more">
                        <summary>چک‌لیست پیش از افتتاح حساب</summary>
                        <ol>
                            <li><strong>مجوز مربوط به همان خدمت را بررسی کنید.</strong> وضعیت مجوز را از نهاد ناظر و شرایط ارائه خدمت را از خود کارگزاری استعلام کنید.</li>
                            <li><strong>سامانه و پشتیبانی را مقایسه کنید.</strong> نسخه وب یا موبایل، راه ارتباطی و وجود شعبه در شهر موردنیازتان را بررسی کنید.</li>
                            <li><strong>شرایط ثبت‌نام را بخوانید.</strong> مدارک، زمان فعال‌شدن حساب و فرایند فعال‌سازی بازارهای موردنیاز را پیش از ثبت درخواست بررسی کنید.</li>
                        </ol>
                    </details>
                </article>
                <section class="pf-resource-panel pf-faq">
                    <h2>پرسش‌های متداول درباره کارگزاری بورس</h2>
                    <details><summary>چطور دو کارگزاری را مقایسه کنم؟</summary><p>پایین هر کارت روی «مقایسه» بزنید. امتیاز، سال تأسیس و تعداد شعب موارد انتخابی در جدول بالای فهرست کنار هم نمایش داده می‌شوند.</p></details>
                    <details><summary>سامانه معاملاتی و کارگزاری یکی هستند؟</summary><p>کارگزاری ارائه‌دهنده خدمت است و سامانه، نرم‌افزاری است که سفارش را از طریق آن ثبت می‌کنید. یک کارگزاری ممکن است چند سامانه برای بازارهای مختلف داشته باشد.</p></details>
                    <details><summary>آیا تعداد شعب معیار کیفیت خدمات آنلاین است؟</summary><p>تعداد شعب بیشتر برای مراجعه حضوری مفید است. برای خدمات آنلاین، تجربه کار با سامانه و شیوه پشتیبانی خود کارگزاری را هم بررسی کنید.</p></details>
                </section>
            <?php elseif ($exchange) : ?>
                <article class="pf-resource-panel" id="<?php echo esc_attr($guide_id); ?>">
                    <h2>راهنمای مقایسه صرافی‌های ارز دیجیتال</h2>
                    <p>کارمزد معامله فقط یکی از هزینه‌هاست. برای مقایسه یک معامله مشخص، هزینه برداشت، اختلاف قیمت خرید و فروش و شبکه انتقال را هم بررسی کنید.</p>
                    <details class="pf-guide-more">
                        <summary>چک‌لیست پیش از ثبت‌نام و انتقال</summary>
                        <ol>
                            <li><strong>شرایط حساب را بخوانید.</strong> کشور محل اقامت، مدارک موردنیاز و محدودیت‌های برداشت را در مستندات خود صرافی پیدا کنید.</li>
                            <li><strong>هزینه را برای همان بازار مقایسه کنید.</strong> کارمزد میکر، تیکر و برداشت ممکن است با نوع بازار یا حجم معاملات تغییر کند.</li>
                            <li><strong>شبکه و مقصد را تطبیق دهید.</strong> شبکه انتخاب‌شده باید در هر دو سمت پشتیبانی شود. اگر مقصد تگ یا ممو می‌خواهد، آن را هم بررسی کنید.</li>
                        </ol>
                        <p class="pf-resource-note">برای جزئیات، <a href="https://support.kraken.com/articles/360000526126-what-are-maker-and-taker-fees-" target="_blank" rel="noopener noreferrer">توضیح کارمزد میکر و تیکر</a> و <a href="https://help.coinbase.com/en/coinbase/trading-and-funding/sending-or-receiving-cryptocurrency/destination-tag-memo-faq" target="_blank" rel="noopener noreferrer">راهنمای تگ و ممو</a> را بخوانید.</p>
                    </details>
                </article>
                <section class="pf-resource-panel pf-faq">
                    <h2>پرسش‌های متداول صرافی‌های ارز دیجیتال</h2>
                    <details><summary>کارمزد میکر و تیکر چه فرقی دارند؟</summary><p>سفارشی که در دفتر سفارش می‌ماند نقدشوندگی اضافه می‌کند و معمولاً با نرخ میکر محاسبه می‌شود. سفارشی که فوراً با سفارش موجود معامله می‌شود معمولاً نرخ تیکر دارد.</p></details>
                    <details><summary>بازار اسپات با فیوچرز چه فرقی دارد؟</summary><p>در اسپات خود دارایی معامله می‌شود. قرارداد آتی بر قیمت دارایی پایه استوار است و ممکن است قواعد مارجین و لیکوییدشدن داشته باشد.</p></details>
                    <details><summary>از کجا شبکه برداشت درست را پیدا کنم؟</summary><p>اول شبکه واریز دارایی را در مقصد ببینید، سپس همان شبکه را در مبدأ انتخاب کنید و آدرس و ممو را تطبیق دهید.</p></details>
                </section>
            <?php elseif ($broker) : ?>
                <article class="pf-resource-panel" id="<?php echo esc_attr($guide_id); ?>">
                    <h2>راهنمای بررسی بروکر فارکس</h2>
                    <p>قبل از افتتاح حساب، نام حقوقی شرکت طرف قرارداد، هزینه کل معامله و شرایط برداشت را برای همان نوع حساب بررسی کنید. امتیاز کاربران یک معیار مقایسه است و اعتبار مجوز را نشان نمی‌دهد.</p>
                    <details class="pf-guide-more">
                        <summary>چک‌لیست بررسی بروکر</summary>
                        <ol>
                            <li><strong>نام حقوقی و دامنه را تطبیق دهید.</strong> نام شرکت و اطلاعات تماس را در رجیستر رسمی نهاد ناظر کشور مربوطه جست‌وجو کنید.</li>
                            <li><strong>تعرفه همان حساب را بخوانید.</strong> اسپرد، کمیسیون، سواپ و هزینه تبدیل ارز را کنار هم بگذارید.</li>
                            <li><strong>روش برداشت را بررسی کنید.</strong> مدارک لازم، کشور محل اقامت، مهلت برداشت و حداقل مبلغ را از قرارداد همان حساب بخوانید.</li>
                        </ol>
                        <p class="pf-resource-note">برای شرکت‌های تحت نظارت بریتانیا، <a href="https://register.fca.org.uk/" target="_blank" rel="noopener noreferrer">رجیستر رسمی FCA</a> را ببینید.</p>
                    </details>
                </article>
                <section class="pf-resource-panel pf-faq">
                    <h2>پرسش‌های متداول درباره بروکرها</h2>
                    <details><summary>حداقل واریز با حداقل برداشت فرق دارد؟</summary><p>بله. مبلغ واریز و برداشت می‌تواند به نوع حساب، روش پرداخت و ارز حساب بستگی داشته باشد.</p></details>
                    <details><summary>اسپرد چه فرقی با کمیسیون دارد؟</summary><p>اسپرد اختلاف قیمت خرید و فروش است. کمیسیون هزینه جداگانه‌ای است که طبق تعرفه حساب دریافت می‌شود.</p></details>
                    <details><summary>پشتیبانی فارسی یعنی ساکنان ایران می‌توانند حساب باز کنند؟</summary><p>زبان پشتیبانی به‌تنهایی ملاک پذیرش نیست. شرایط کشور محل اقامت و احراز هویت را در قرارداد همان حساب بررسی کنید.</p></details>
                </section>
            <?php else : ?>
            <article class="pf-resource-panel" id="<?php echo esc_attr($guide_id); ?>">
                <h2>پراپ تریدینگ چگونه کار می‌کند؟</h2>
                <p>پراپ‌فرم‌ها معمولاً مهارت معامله‌گر را با یک برنامه ارزیابی می‌سنجند. هر پلن می‌تواند هدف سود، محدودیت افت سرمایه و شرایط متفاوتی برای پرداخت پاداش داشته باشد. نوع حساب را در قوانین همان پلن بررسی کنید؛ حساب معاملاتی ممکن است شبیه‌سازی‌شده باشد.</p>
                <details class="pf-guide-more">
                    <summary>چک‌لیست مقایسه پلن‌ها</summary>
                    <ol>
                        <li><strong>هزینه را کامل بخوانید.</strong> قیمت اولیه، هزینه تکرار آزمون و شرایط بازپرداخت را کنار هم بگذارید.</li>
                        <li><strong>فرمول افت سرمایه را بررسی کنید.</strong> افت روزانه و افت کلی دو حد جدا هستند. مبنای محاسبه، ساعت شروع روز و اثر سود و زیان باز را در قوانین پیدا کنید.</li>
                        <li><strong>شرایط برداشت و احراز هویت را ببینید.</strong> زمان اولین برداشت، مدارک لازم و محدودیت کشور محل اقامت ممکن است در هر پلن متفاوت باشد.</li>
                    </ol>
                    <p class="pf-resource-note">نمونه‌ای از قوانین یک پلن در <a href="https://ftmo.com/en/trading-objectives/" target="_blank" rel="noopener noreferrer">مستندات اهداف معاملاتی FTMO</a> آمده است.</p>
                </details>
            </article>

            <section class="pf-resource-panel pf-faq">
                <h2>پرسش‌های متداول درباره پراپ‌فرم‌ها</h2>
                <details>
                    <summary>فرق افت سرمایه روزانه و کلی چیست؟</summary>
                    <p>افت روزانه سقف زیان در یک روز معاملاتی است. افت کلی سقف زیان در طول برنامه است. شیوه محاسبه و ساعت مبنا را شرکت در قوانین هر پلن تعریف می‌کند.</p>
                </details>
                <details>
                    <summary>چالش تک‌مرحله‌ای و دومرحله‌ای چه فرقی دارند؟</summary>
                    <p>در چالش تک‌مرحله‌ای یک ارزیابی و در مدل دومرحله‌ای دو ارزیابی پشت سر هم انجام می‌شود. تعداد مراحل به‌تنهایی هزینه، زمان یا سختی پلن را تعیین نمی‌کند.</p>
                </details>
                <details>
                    <summary>پشتیبانی فارسی یعنی کاربران ایران می‌توانند ثبت‌نام کنند؟</summary>
                    <p>زبان پشتیبانی و شرایط پذیرش کاربران دو موضوع جدا هستند. پیش از پرداخت، شرایط کشور محل اقامت، احراز هویت و روش‌های پرداخت را از خود ارائه‌دهنده بررسی کنید.</p>
                </details>
            </section>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function pair(array $pair, bool $broker, bool $exchange, bool $stock): void {
        ?>
        <details class="pf-pair">
            <summary>
                <?php foreach ($pair as $i => $firm) : ?>
                    <?php if ($i) : ?><span class="pf-pair-mark" aria-hidden="true">↔</span><?php endif; ?>
                    <span class="pf-pair-firm">
                        <?php if ($firm['logo']) : ?>
                            <span class="pf-pair-logo"><?php Earnix_PF_Render::image($firm); ?></span>
                        <?php endif; ?>
                        <span><?php echo esc_html($firm['title']); ?></span>
                    </span>
                <?php endforeach; ?>
            </summary>
            <div class="pf-pair-values">
                <?php foreach ($pair as $firm) : ?>
                    <div>
                        <h3><a href="<?php echo esc_url($firm['url']); ?>"><?php echo esc_html($firm['title']); ?></a></h3>
                        <dl>
                            <dt>امتیاز کاربران</dt><dd><?php echo esc_html(self::number($firm['rating'])); ?></dd>
                            <?php if ($stock) : ?>
                                <dt>شعب فیزیکی</dt><dd><?php echo esc_html(self::number($firm['stock_branches'])); ?></dd>
                                <dt>سامانه اختصاصی</dt><dd><?php echo esc_html($firm['stock_platform'] ?: 'ثبت نشده'); ?></dd>
                            <?php elseif ($exchange) : ?>
                                <dt>کارمزد میکر</dt><dd><?php echo esc_html(self::number($firm['exchange_maker_fee'], '٪')); ?></dd>
                                <dt>بازارها</dt><dd><?php echo esc_html($firm['exchange_markets'] ?: 'ثبت نشده'); ?></dd>
                            <?php elseif ($broker) : ?>
                                <dt>حداقل واریز</dt><dd><?php echo esc_html(self::number($firm['min_deposit'], ' دلار')); ?></dd>
                                <dt>روش‌های پرداخت</dt><dd><?php echo esc_html($firm['payment_methods'] ?: 'ثبت نشده'); ?></dd>
                            <?php else : ?>
                                <dt>حد افت سرمایه</dt><dd><?php echo esc_html(self::number($firm['max_drawdown'], '٪')); ?></dd>
                                <dt>مراحل ارزیابی</dt><dd><?php echo esc_html($firm['eval_steps'] ?: 'ثبت نشده'); ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
        <?php
    }

    private static function number($value, string $suffix = ''): string {
        if ($value === null) return 'ثبت نشده';
        return Earnix_PF_Render::fa($value) . $suffix;
    }
}
