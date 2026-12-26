<?php
/**
 * Plugin Name: Earnix Chat Knowledge
 * Description: Read-only retrieval for the Earnix support chat.
 */

defined('ABSPATH') || exit;

final class Earnix_Chat_Knowledge {
    private const DIRECTORIES = [
        'crypto-exchanges' => ['صرافی ارز دیجیتال', 'crypto-exchange-directory', 'صرافی(?:ها(?:ی)?|ا)?|اکسچنج|exchanges?'],
        'brokers' => ['بروکر فارکس', 'broker-directory', 'بروکر(?:ها(?:ی)?|ا)?|brokers?'],
        'prop-firms' => ['پراپ‌فرم', 'prop-forms', '(?:پراپ(?: ?فرم)?)(?:ها(?:ی)?|ا)?|prop(?: firms?)?'],
        'stock-brokers' => ['کارگزاری بورس', 'stock-broker-directory', 'کارگزاری(?:ها(?:ی)?|ا)?|کارگزار(?:ان)?'],
        'gold-platforms' => ['پلتفرم طلا', '', 'پلتفرم(?: ?های)? (?:خرید(?: و فروش)? )?طلا|سایت(?: ?های)? (?:خرید(?: و فروش)? )?طلا'],
        'investment-funds' => ['صندوق سرمایه‌گذاری', '', 'صندوق(?:ها(?:ی)?|ا)?|صنادیق|funds?'],
    ];

    private const FUND_TYPES = [
        'کالایی|کالا' => ['کالایی', 'اوراق بهادار مبتنی بر سپرده کالایی'],
        'درامد ثابت' => ['درآمد ثابت', 'اوراق بهادار با درآمد ثابت'],
        'سهامی' => ['سهامی', 'سهامی'],
        'مختلط' => ['مختلط', 'مختلط'],
        'املاک|مستغلات' => ['املاک و مستغلات', 'املاک و مستغلات'],
        'بخشی' => ['بخشی', 'در سهام - بخشی'],
        'شاخصی' => ['شاخصی', 'در سهام - شاخصی'],
        'تضمین اصل (?:مبلغ )?سرمایه' => ['تضمین اصل سرمایه', 'با تضمین اصل مبلغ سرمایه‌گذاری'],
    ];

    private const PROFILE_FIELDS = [
        'founded_year' => 'سال تأسیس', 'rating' => 'امتیاز کاربران از ۵', 'reviews_count' => 'تعداد نظرها',
        'min_deposit' => 'حداقل واریز (دلار)', 'broker_platforms' => 'پلتفرم معاملاتی', 'broker_ecn' => 'حساب ECN',
        'exchange_region' => 'ایرانی یا خارجی', 'exchange_markets' => 'بازارهای معاملاتی',
        'exchange_maker_fee' => 'کارمزد میکر (درصد)', 'exchange_kyc' => 'احراز هویت',
        'eval_steps' => 'مراحل ارزیابی', 'max_balance' => 'حداکثر بالانس (دلار)',
        'max_drawdown' => 'حداکثر افت کل (درصد)', 'daily_drawdown' => 'حداکثر افت روزانه (درصد)',
        'stock_branches' => 'تعداد شعب', 'stock_platform' => 'سامانه معاملاتی',
    ];

    public static function register(): void {
        register_rest_route('earnix/v1', '/chat-knowledge', [
            'methods' => WP_REST_Server::CREATABLE,
            'permission_callback' => '__return_true',
            'args' => ['question' => ['type' => 'string', 'required' => true, 'maxLength' => 1200]],
            'callback' => [self::class, 'lookup'],
        ]);
    }

    private static function normalize(string $text): string {
        $text = mb_strtolower(strtr($text, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', '‌' => ' ', 'ۀ' => 'ه', 'ة' => 'ه', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا']));
        $text = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
        return preg_replace('/(?<!\S)(?:چن|چنتا|چندتا)(?!\S)/u', 'چند', $text);
    }

    private static function public_page(string $slug): ?WP_Post {
        $page = get_page_by_path($slug);
        return $page && $page->post_status === 'publish' && $page->post_password === '' ? $page : null;
    }

    private static function directory_records(string $slug): ?array {
        static $records = [];
        if (array_key_exists($slug, $records)) return $records[$slug];
        $file = WP_PLUGIN_DIR . '/propfirms-list/data/' . $slug . '.json';
        if (!is_readable($file)) return $records[$slug] = null;
        $data = json_decode(file_get_contents($file), true);
        $items = $data[$slug === 'gold-platforms' ? 'platforms' : 'funds'] ?? null;
        return $records[$slug] = is_array($items) ? $items : null;
    }

    private static function count_posts(string $category, array $meta_query = []): ?int {
        if (!get_category_by_slug($category)) return null;
        $args = [
            'post_type' => 'post', 'post_status' => 'publish', 'category_name' => $category,
            'has_password' => false, 'fields' => 'ids', 'posts_per_page' => 1, 'ignore_sticky_posts' => true,
        ];
        if ($meta_query) $args['meta_query'] = $meta_query;
        return (int) (new WP_Query($args))->found_posts;
    }

    private static function fa_number(int $number): string {
        return strtr((string) $number, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']);
    }

    private static function directory_stat(string $slug, string $label, string $category, string $question): ?array {
        if ($category === '') {
            $records = self::directory_records($slug);
            if ($records === null) return null;
            if ($slug === 'investment-funds') return self::fund_stat($records, $label, $question);
            $count = count($records);
            return ['summary' => self::fa_number($count) . " {$label} ثبت‌شده در فهرست", 'count' => $count];
        }

        if ($slug === 'crypto-exchanges') {
            $region_question = preg_replace('/(?:^| )غیر ?ایرانی(?: |$)/u', ' خارجی ', $question);
            $regions = [];
            foreach (['ایرانی' => 'ایرانی|داخلی|iranian', 'خارجی' => 'خارجی|foreign'] as $region => $pattern) {
                if (!preg_match('/(?:^| )(?:' . $pattern . ')(?: |$)/u', $region_question)) continue;
                $count = self::count_posts($category, [['key' => 'exchange_region', 'value' => $region]]);
                if ($count !== null) $regions[] = ['summary' => self::fa_number($count) . " نمایهٔ {$label} {$region} با موقعیت ثبت‌شده", 'count' => $count];
            }
            if (count($regions) === 1) return $regions[0];
            if ($regions) return ['summary' => implode('، و ', array_column($regions, 'summary'))];
        }
        $count = self::count_posts($category);
        if ($count === null) return null;
        return ['summary' => self::fa_number($count) . " نمایهٔ منتشرشدهٔ {$label}", 'count' => $count];
    }

    private static function fund_stat(array $records, string $label, string $question): array {
        if (preg_match('/(?:صندوق(?: ?های)?|صنادیق)(?: سرمایه گذاری)?(?: مبتنی بر| کالایی)? (?:طلا|نقره|نفت)(?: |$)|(?:gold|silver|oil) funds?(?: |$)/u', $question)) {
            $commodity = count(array_filter($records, static fn(array $record): bool => ($record['type'] ?? '') === 'اوراق بهادار مبتنی بر سپرده کالایی'));
            return ['summary' => 'تعداد دقیق صندوق‌ها بر اساس کالای پایه جداگانه ثبت نشده است. در فهرست، ' . self::fa_number($commodity) . ' صندوق با نوع «کالایی» ثبت شده است.'];
        }

        $types = array_filter(self::FUND_TYPES, static fn(string $pattern): bool => (bool) preg_match('/(?:^| )(?:' . $pattern . ')(?: |$)/u', $question), ARRAY_FILTER_USE_KEY);
        $trade = match (true) {
            (bool) preg_match('/(?:^| )etf(?: |$)|قابل معامله/u', $question) => 'قابل معامله در بورس (ETF)',
            str_contains($question, 'صدور و ابطال') => 'صدور و ابطال',
            default => null,
        };
        if ($trade) $records = array_filter($records, static fn(array $record): bool => ($record['trade'] ?? '') === $trade);
        $method = $trade ? " با روش معاملهٔ ثبت‌شدهٔ «{$trade}»" : '';
        if (!$types) {
            $count = count($records);
            return ['summary' => self::fa_number($count) . " {$label} ثبت‌شده در فهرست{$method}", 'count' => $count];
        }

        $summaries = [];
        $counts = [];
        foreach ($types as [$name, $type]) {
            $count = count(array_filter($records, static fn(array $record): bool => ($record['type'] ?? '') === $type));
            $counts[] = $count;
            $summaries[] = self::fa_number($count) . " صندوق با نوع ثبت‌شدهٔ «{$name}»{$method}";
        }
        return count($counts) === 1 ? ['summary' => $summaries[0], 'count' => $counts[0]] : ['summary' => implode('، و ', $summaries)];
    }

    private static function overview(string $question): array {
        $entries = [];
        $overview = preg_match('/موسسات مالی|مؤسسات مالی|همه دسته|چه اطلاعاتی|چه داده ای|financial institutions/u', $question);
        foreach (self::DIRECTORIES as $slug => [$label, $category, $pattern]) {
            if (!$overview && !preg_match('/(?:^| )(?:' . $pattern . ')(?: |$)/u', $question)) continue;
            $page = self::public_page($slug);
            if (!$page) continue;
            $stat = self::directory_stat($slug, $label, $category, $question);
            if ($stat) $entries[] = ['title' => get_the_title($page), 'url' => get_permalink($page)] + $stat;
        }
        return $entries;
    }

    private static function catalog_stats(string $question): array {
        $stats = [];
        if (function_exists('earnix_live_catalog') && preg_match('/نماد|جفت ارز|دارایی|رمزارز|رمز ارز|ارز دیجیتال/u', $question)
            && !preg_match('/صرافی|بروکر|صندوق/u', $question)) {
            $page = self::public_page('trading-symbols');
            if ($page) {
                $group = match (true) {
                    (bool) preg_match('/رمزارز|رمز ارز|ارز دیجیتال/u', $question) => 'crypto',
                    (bool) preg_match('/طلا|سکه/u', $question) => 'gold',
                    (bool) preg_match('/جهانی/u', $question) => 'world',
                    (bool) preg_match('/ارز داخلی/u', $question) => 'fx',
                    default => null,
                };
                $items = earnix_live_catalog();
                if ($group) $items = array_filter($items, static fn(array $item): bool => $item[2] === $group);
                $name = $group ? ' در گروه «' . earnix_live_groups()[$group] . '»' : '';
                $stats[] = ['title' => get_the_title($page), 'url' => get_permalink($page), 'summary' => self::fa_number(count($items)) . " نماد{$name} در فهرست نمادهای ارنومکس", 'count' => count($items)];
            }
        }

        if (function_exists('earnix_tools_pages') && preg_match('/ابزار(?:های)? مالی|ماشین حساب|محاسبه گر/u', $question)) {
            $page = self::public_page('financial-tools');
            if ($page) {
                $calculators = (bool) preg_match('/ماشین حساب|محاسبه گر/u', $question);
                $count = 0;
                foreach (earnix_tools_pages() as $slug => $tool) {
                    if ($tool['kind'] === 'hub' || $calculators && !in_array($tool['kind'], ['spread', 'leverage', 'trade'], true)) continue;
                    if (self::public_page($slug)) ++$count;
                }
                $label = $calculators ? 'صفحهٔ ماشین‌حساب معاملاتی' : 'صفحهٔ ابزار مالی';
                $stats[] = ['title' => get_the_title($page), 'url' => get_permalink($page), 'summary' => self::fa_number($count) . " {$label} منتشرشده", 'count' => $count];
            }
        }

        foreach ([
            'financial-news' => ['financial-news', 'خبر(?:ها(?:ی)?)?|اخبار', 'نوشتهٔ خبری', 'earnix_editorial_news_items', 'مرور خبری در صفحه'],
            'market-analysis' => ['market-analysis', 'تحلیل(?:ها(?:ی)?)?|سناریو(?:ها(?:ی)?)?', 'تحلیل منتشرشدهٔ وردپرس', 'earnix_editorial_scenarios', 'سناریوی آموزشی در صفحه'],
            'magazine' => ['financial-education', 'مقاله(?:ها(?:ی)?)?|اموزش(?:ی)?|مجله|راهنما(?:ها(?:ی)?|ی)?', 'نوشتهٔ آموزشی', 'earnix_editorial_guides', 'راهنمای تحریریه در مجله'],
            'regulators' => ['', 'نهاد(?: ?های)? ناظر|مراجع رسمی نظارت', '', 'earnix_editorial_registers', 'مرجع رسمی نظارتی در فهرست'],
        ] as $slug => [$category, $pattern, $label, $provider, $extra_label]) {
            if (!preg_match('/(?:^| )(?:' . $pattern . ')(?: |$)/u', $question)) continue;
            $page = self::public_page($slug);
            if (!$page) continue;
            $extras = function_exists($provider) ? count($provider()) : 0;
            $posts = $category === '' ? null : self::count_posts($category);
            $counts = [];
            if ($posts !== null) $counts[] = self::fa_number($posts) . " {$label}";
            if ($extras) $counts[] = self::fa_number($extras) . " {$extra_label}";
            if ($counts) $stats[] = ['title' => get_the_title($page), 'url' => get_permalink($page), 'summary' => implode(' و ', $counts)];
        }
        return $stats;
    }

    private static function terms(string $text): array {
        $stop = ['از','در','تو','تا','به','برای','درباره','توی','چه','چند','چقدر','چطوره','چی','چیه','چندتا','سایت','ارنومکس','earnomax','ارنیکس','earnix','هست','دارید','داره','داریم','را','رو','و','یا','های','ها','این','یک','the','is','of','in','how','many'];
        return array_diff(array_unique(explode(' ', $text)), $stop, ['']);
    }

    private static function catalog_records(string $question): array {
        $matches = [];
        $question = ' ' . $question . ' ';
        foreach ([
            'investment-funds' => ['type' => 'نوع صندوق', 'manager' => 'مدیر صندوق', 'date' => 'تاریخ آغاز فعالیت', 'trade' => 'روش معامله'],
            'gold-platforms' => ['minimum' => 'حداقل خرید', 'fee' => 'کارمزد', 'branches' => 'تعداد شعب', 'products' => 'محصولات'],
        ] as $slug => $fields) {
            $page = self::public_page($slug);
            if (!$page) continue;
            foreach (self::directory_records($slug) ?? [] as $record) {
                $name = self::normalize($record['name']);
                $alias = self::normalize($record['latin'] ?? '');
                if (($name === 'طلا' || mb_strlen($name) < 3 || !str_contains($question, ' ' . $name . ' '))
                    && (mb_strlen($alias) < 3 || !str_contains($question, ' ' . $alias . ' '))) continue;
                $facts = [];
                foreach ($fields as $key => $label) {
                    $value = $record[$key] ?? '';
                    if ($value !== '' && $value !== []) $facts[$label] = is_array($value) ? implode('، ', $value) : $value;
                }
                $matches[] = [
                    'title' => $record['name'],
                    'url' => get_permalink($page) . '#:~:text=' . rawurlencode($record['name']),
                    'summary' => 'رکورد ثبت‌شده در «' . get_the_title($page) . '»',
                    'facts' => $facts,
                ];
                if (count($matches) === 4) return $matches;
            }
        }
        if (!function_exists('earnix_live_catalog') || !self::public_page('trading-symbols')) return $matches;
        foreach (earnix_live_catalog() as $key => [$code, $name, $group, $unit, , $summary]) {
            if (!str_contains($question, ' ' . self::normalize($name) . ' ')
                && !str_contains($question, ' ' . self::normalize($code) . ' ')) continue;
            $matches[] = ['title' => $name . ' (' . $code . ')', 'url' => earnix_live_symbol_url($key), 'summary' => $summary,
                'facts' => ['گروه نماد' => earnix_live_groups()[$group], 'واحد نرخ' => $unit]];
            if (count($matches) === 4) break;
        }
        return $matches;
    }

    private static function candidates(string $question): array {
        global $wpdb;
        $terms = self::terms($question);
        if (!$terms) return [];
        // Search a small, public title index. Fetch the matched records and their fields afterwards.
        $rows = $wpdb->get_results("SELECT p.ID, p.post_title, name.meta_value AS alias FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} name ON name.post_id = p.ID AND name.meta_key = 'en_name'
            WHERE p.post_type IN ('post', 'page') AND p.post_status = 'publish' AND p.post_password = ''");
        $scores = [];
        foreach ($rows as $row) {
            foreach ([$row->post_title, $row->alias ?? ''] as $label) {
                $name = self::normalize($label);
                if ($name === '') continue;
                $words = self::terms($name);
                $overlap = count(array_intersect($words, $terms));
                $exact = mb_strlen($name) >= 3 && str_contains(' ' . $question . ' ', ' ' . $name . ' ');
                if (!$exact && (!$overlap || ($overlap === 1 && count($words) > 2))) continue;
                $score = ($exact ? 20 : 0) + $overlap * 4 - max(0, count($words) - $overlap);
                $scores[$row->ID] = max($scores[$row->ID] ?? 0, $score);
            }
        }
        arsort($scores);
        if (reset($scores) >= 20) $scores = array_filter($scores, static fn(int $score): bool => $score >= 20);
        return array_slice($scores, 0, 4, true);
    }

    private static function source(WP_Post $post, array $pages): array {
        $result = ['title' => get_the_title($post), 'url' => get_permalink($post)];
        $page = $post->post_type === 'page' ? ($pages[$post->post_name] ?? []) : [];
        $summary = $page['intro'] ?? ($post->post_excerpt ?: $post->post_content);
        $result['summary'] = mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(strip_shortcodes($summary), true))), 0, 580);

        if ($post->post_type === 'post' && class_exists(Earnix_PF_Meta::class)) {
            foreach (self::PROFILE_FIELDS as $key => $label) {
                $value = Earnix_PF_Meta::read($post->ID, $key);
                if ($value === null || $value === '' || $value === false || ($key === 'rating' && !$value)) continue;
                $result['facts'][$label] = $value === true ? 'گزارش شده' : $value;
            }
            $status = get_post_meta($post->ID, '_earnix_pf_source_status', true);
            if ($status) $result['facts']['وضعیت ثبت‌شده در نمایه'] = sanitize_text_field($status);
        }
        return $result;
    }

    private static function direct_fact(string $question, array $source): string {
        if (preg_match('/چرا|چطور|مقایسه|بهتر|کدام|فرق|بیشتر|کمتر/u', $question)) return '';
        $fields = [
            'حداقل واریز' => ['حداقل واریز (دلار)', ' دلار'],
            'کارمزد میکر' => ['کارمزد میکر (درصد)', '٪'],
            'حداکثر بالانس|سقف بالانس' => ['حداکثر بالانس (دلار)', ' دلار'],
            'افت مجاز روزانه|دراودان روزانه' => ['حداکثر افت روزانه (درصد)', '٪'],
            'افت مجاز کل|دراودان کل' => ['حداکثر افت کل (درصد)', '٪'],
        ];
        $matching = array_filter($fields, static fn(string $pattern): bool => (bool) preg_match('/(?:' . $pattern . ')/u', $question), ARRAY_FILTER_USE_KEY);
        if (count($matching) !== 1 || empty($source['facts'])) return '';
        [$label, $suffix] = reset($matching);
        if (!isset($source['facts'][$label])) return "در نمایهٔ {$source['title']} در ارنومکس، «{$label}» ثبت نشده است.";
        $value = class_exists(Earnix_PF_Render::class) ? Earnix_PF_Render::fa($source['facts'][$label]) : $source['facts'][$label];
        return "در نمایهٔ {$source['title']} در ارنومکس، «{$label}» {$value}{$suffix} ثبت شده است.";
    }

    private static function direct_catalog_fact(string $question, array $source): string {
        if (preg_match('/چرا|چطور|مقایسه|بهتر|کدام|فرق/u', $question)) return '';
        $fields = array_filter([
            'نوع صندوق' => 'نوع(?: صندوق|یه|ش|ی)?(?: |$)|چه مدل',
            'مدیر صندوق' => 'مدیر',
            'تاریخ آغاز فعالیت' => 'تاریخ اغاز|شروع فعالیت|زمان تاسیس',
            'روش معامله' => 'روش معامله|(?:^| )etf(?: |$)|صدور و ابطال|قابل معامله',
            'حداقل خرید' => 'حداقل خرید',
            'کارمزد' => 'کارمزد',
        ], static fn(string $pattern): bool => (bool) preg_match('/(?:' . $pattern . ')/u', $question));
        if (count($fields) !== 1) return '';
        $label = array_key_first($fields);
        $value = $source['facts'][$label] ?? '';
        return $value !== '' ? "در فهرست ارنومکس، «{$label}» برای «{$source['title']}» به‌صورت «{$value}» ثبت شده است." : '';
    }

    public static function lookup(WP_REST_Request $request): WP_REST_Response {
        $question = self::normalize($request->get_param('question'));
        $entries = self::overview($question);
        $wants_count = preg_match('/(?:^| )(چند|تعداد|شمار|how many|count)(?: |$)/u', $question);
        // Questions with extra qualifiers require the specific records, not a directory total.
        $filtered = preg_match('/کارمزد|مجوز|(?:^| )(?:فعال|غیرفعال)(?: |$)|امتیاز|حداقل|پشتیبانی|واریز|اهرم|شعبه|ادرس|بازار(?: ?های)? معاملاتی|بیشتر|کمتر|بالای|بدون|دارای|(?:^| )که |درصد|معتبر|قابل اعتماد/u', $question);
        $answer = '';
        if ($wants_count) $entries = [...$entries, ...self::catalog_stats($question)];
        if ($wants_count && $entries) {
            if ($filtered) {
                $answer = 'برای این شرط، تعداد قابل‌تأیید در داده‌های ارنومکس در دسترس نیست. می‌توانید فهرست مربوط را از پیوند زیر بررسی کنید.';
            } elseif (preg_match('/(?:^| )(?:دسته(?: بندی)?|نوع|گروه)(?: از)? (?:موسسات|مؤسسات) مالی/u', $question)) {
                $answer = 'در ارنومکس ' . self::fa_number(count(self::overview($question))) . ' دستهٔ مؤسسات مالی در دسترس است.';
            } else {
                $answer = implode("\n", array_map(static fn(string $summary): string => rtrim($summary, '.') . '.', array_column($entries, 'summary')));
            }
        } elseif ($wants_count && preg_match('/(?:^| )(?:دارید|داریم|ارنومکس|earnomax|ارنیکس|earnix|(?:تو|توی|در) سایت)(?: |$)/u', $question)) {
            $answer = 'برای این سؤال آمار قابل‌تأییدی در فهرست‌های ارنومکس پیدا نکردم.';
        } else {
            $pages = [];
            foreach (['earnix_tools_pages', 'earnix_live_pages', 'earnix_editorial_pages'] as $catalog) {
                if (function_exists($catalog)) $pages += $catalog();
            }
            $matches = self::candidates($question);
            $matched = [];
            foreach ($matches as $id => $score) {
                $post = get_post($id);
                if ($post && $post->post_status === 'publish' && $post->post_password === '') $matched[$id] = self::source($post, $pages);
            }
            $catalog_records = self::catalog_records($question);
            $entries = [...$catalog_records, ...array_values($matched), ...$entries];
            if (count($catalog_records) === 1) $answer = self::direct_catalog_fact($question, $catalog_records[0]);
            $first_id = array_key_first($matched);
            if ($answer === '' && $first_id && $matches[$first_id] >= 20) {
                $first = $matched[$first_id];
                if (count($matched) === 1) $answer = self::direct_fact($question, $first);
                if ($answer === '' && preg_match('/(?:^| )(لینک|پیوند|ادرس|link)(?: |$)/u', $question)
                    && !preg_match('/چطور|چگونه|چرا|مقایسه/u', $question)) $answer = "صفحهٔ «{$first['title']}» در ارنومکس.";
                if ($answer !== '') $entries = [$first];
            }
            if (!$entries && preg_match('/(?:^| )(ارنومکس|earnomax|ارنیکس|earnix)(?: |$)/u', $question)) {
                $answer = 'برای این سؤال اطلاعات مرتبطی در محتوای منتشرشدهٔ ارنومکس پیدا نکردم.';
            }
        }

        $sources = [];
        foreach ($entries as $entry) {
            $sources[$entry['url'] . '|' . $entry['title']] ??= $entry;
            if (count($sources) === 6) break;
        }
        $response = new WP_REST_Response(['answer' => $answer, 'sources' => array_values($sources)]);
        $response->header('Cache-Control', 'no-store');
        return $response;
    }
}

add_action('rest_api_init', [Earnix_Chat_Knowledge::class, 'register']);
