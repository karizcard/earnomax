<?php
defined('ABSPATH') || exit;

const EARNIX_PLAN_MAX_AMOUNT = 999999999999999;
const EARNIX_PLAN_MARKETS = [
    'gold' => 'طلا', 'currency' => 'ارز', 'stocks' => 'بورس',
    'fixed_income' => 'صندوق درآمد ثابت', 'deposit' => 'سپرده بانکی',
    'property' => 'ملک', 'crypto' => 'رمزارز',
];

function earnix_plan_form(): array {
    return [
        ['وضعیت مالی', 'درآمد، هزینه و بدهی را به تومان وارد کنید. اگر مبلغی ندارید، صفر وارد کنید.', [
            'income' => ['درآمد ماهانه', 'money'],
            'expenses' => ['هزینهٔ ضروری ماهانه، بدون اقساط', 'money'],
            'debt' => ['ماندهٔ کل بدهی', 'money'],
            'payments' => ['اقساط و بازپرداخت ماهانهٔ بدهی', 'money'],
            'emergency' => ['پس‌انداز نقدی برای شرایط اضطراری', 'money'],
        ]],
        ['هدف و افق زمانی', 'زمانی را انتخاب کنید که احتمالاً به اصل سرمایه نیاز دارید.', [
            'goal' => ['هدف اصلی', 'choice', ['preserve' => 'حفظ ارزش پول', 'income' => 'درآمد دوره‌ای', 'growth' => 'رشد سرمایه', 'purchase' => 'خرید یا هزینهٔ مشخص']],
            'months' => ['افق سرمایه‌گذاری', 'range', [1, 120]],
        ]],
        ['ریسک‌پذیری', 'گزینه‌ای را بزنید که به واکنش واقعی شما نزدیک‌تر است.', [
            'decline' => ['اگر ارزش سرمایه در یک ماه ۱۵٪ افت کند، چه می‌کنید؟', 'choice', ['low' => 'بیشتر آن را می‌فروشم', 'mid' => 'شرایط را دوباره بررسی می‌کنم', 'high' => 'طبق برنامه نگه می‌دارم']],
            'liquidity' => ['اگر فردا به پول نیاز پیدا کنید، چقدر از این سرمایه باید در دسترس باشد؟', 'choice', ['low' => 'بیشتر آن', 'mid' => 'بخشی از آن', 'high' => 'از محل دیگری تأمین می‌کنم']],
            'volatility' => ['فرض کنید ۱۰۰ میلیون تومان سرمایه‌گذاری کرده‌اید. با کدام‌یک از این بالا و پایین شدن‌ها راحت‌ترید؟', 'choice', [
                'low' => 'تغییر کم، مثلاً بین ۹۵ تا ۱۰۵ میلیون تومان',
                'mid' => 'تغییر متوسط، مثلاً بین ۸۵ تا ۱۱۵ میلیون تومان',
                'high' => 'تغییر زیاد، مثلاً بین ۷۰ تا ۱۳۰ میلیون تومان',
            ]],
        ]],
        ['توان سرمایه‌گذاری', 'مبلغی را وارد کنید که برای هزینه‌های ضروری یا صندوق اضطراری کنار نگذاشته‌اید.', [
            'capital' => ['سرمایهٔ اولیه', 'money'],
            'monthly' => ['مبلغ قابل سرمایه‌گذاری ماهانه', 'money'],
            'experience' => ['تجربهٔ سرمایه‌گذاری', 'choice', ['none' => 'تازه‌کار', 'some' => 'کمی تجربه دارم', 'experienced' => 'باتجربه‌ام']],
        ]],
        ['پرتفوی فعلی', 'ارزش تقریبی دارایی‌هایتان را وارد کنید. خانهٔ محل سکونت را وارد نکنید.', [
            'holdings' => ['وضعیت پرتفوی', 'choice', ['none' => 'هنوز سرمایه‌گذاری ندارم', 'yes' => 'پرتفوی دارم']],
            'portfolio' => ['دارایی‌ها', 'portfolio'],
        ]],
        ['مرور و رضایت', 'پاسخ‌ها را مرور کنید. برای فرستادن اطلاعات مالی به سرویس تحلیل هوش مصنوعی رضایت شما لازم است.', []],
    ];
}

function earnix_plan_profile(array $input, bool $complete, bool $synced_portfolio = false): array|WP_Error {
    $clean = [];
    $invalid = static fn() => new WP_Error('earnix_plan_profile', 'مقادیر فرم را بررسی و دوباره تلاش کنید.', ['status' => 422]);
    foreach (earnix_plan_form() as [, , $fields]) {
        foreach ($fields as $key => $field) {
            $type = $field[1];
            $options = $field[2] ?? [];
            if ($type === 'portfolio' && ($clean['holdings'] ?? null) !== 'yes') {
                continue;
            }
            if (!array_key_exists($key, $input)) {
                if ($complete) {
                    return $invalid();
                }
                continue;
            }
            $value = $input[$key];
            if ($type === 'portfolio') {
                if (!is_array($value)) {
                    return $invalid();
                }
                $clean[$key] = [];
                foreach (EARNIX_PLAN_MARKETS as $market => $label) {
                    if (isset($value[$market])) {
                        if (!earnix_plan_amount($value[$market])) {
                            return $invalid();
                        }
                        $clean[$key][$market] = $value[$market];
                    }
                }
                if ($complete && !$synced_portfolio && array_sum($clean[$key]) <= 0) {
                    return $invalid();
                }
                continue;
            }
            $valid = match ($type) {
                'money' => earnix_plan_amount($value),
                'range' => is_int($value) && $value >= $options[0] && $value <= $options[1],
                'choice' => is_string($value) && array_key_exists($value, $options),
                default => false,
            };
            if (!$valid) {
                return $invalid();
            }
            $clean[$key] = $value;
        }
    }
    return $clean;
}

function earnix_plan_amount(mixed $value): bool {
    return is_int($value) && $value >= 0 && $value <= EARNIX_PLAN_MAX_AMOUNT;
}
