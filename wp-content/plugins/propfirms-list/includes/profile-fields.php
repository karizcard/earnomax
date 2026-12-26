<?php
defined('ABSPATH') || exit;

return [
    'broker' => [
        'حساب و معامله' => ['broker_platforms' => 'پلتفرم', 'broker_ecn' => 'حساب ECN', 'trading_tools' => 'بازارها و ابزارها'],
        'پرداخت و دسترسی' => ['min_deposit' => ['حداقل واریز ثبت‌شده در فهرست', ' دلار'], 'payment_methods' => 'روش‌های واریز و برداشت', 'serves_iran' => 'پذیرش کاربر ایرانی', 'persian_support' => 'پشتیبانی فارسی'],
        'سابقه' => ['founded_year' => 'سال تأسیس'],
    ],
    'exchange' => [
        'بازارها و هزینه معامله' => ['exchange_markets' => 'بازارها', 'exchange_maker_fee' => ['کارمزد میکر', '٪'], 'exchange_base' => 'ارزهای پایه', 'exchange_features' => 'امکانات'],
        'دسترسی و امنیت' => ['exchange_region' => 'حوزه فعالیت', 'exchange_type' => 'نوع صرافی', 'exchange_networks' => 'شبکه‌های انتقال', 'exchange_security' => 'امکانات امنیتی', 'exchange_kyc' => 'احراز هویت'],
        'سابقه' => ['founded_year' => 'سال تأسیس'],
    ],
    'bourse' => [
        'سامانه‌ها و خدمات' => ['stock_platform' => 'سامانه اختصاصی', 'stock_platforms' => 'سامانه‌های معاملاتی', 'stock_features' => 'امکانات', 'stock_portfolio' => 'سبدگردانی و خدمات سرمایه‌گذاری'],
        'افتتاح حساب و مراجعه' => ['stock_opening' => 'زمان افتتاح حساب', 'stock_branches' => 'تعداد شعب'],
        'سابقه و مجوزهای گزارش‌شده' => ['stock_founded_date' => 'تاریخ تأسیس', 'founded_year' => 'سال تأسیس', 'stock_licenses' => 'مجوزهای گزارش‌شده'],
    ],
    'prop' => [
        'ارزیابی و سقف حساب' => ['eval_steps' => 'مراحل ارزیابی', 'max_balance' => ['حداکثر بالانس حساب', ' دلار'], 'trading_tools' => 'ابزارهای معاملاتی'],
        'محدودیت‌های افت سرمایه' => ['daily_drawdown' => ['حداکثر افت روزانه', '٪'], 'max_drawdown' => ['حداکثر افت کل', '٪']],
        'دسترسی و سابقه' => ['serves_iran' => 'پذیرش کاربر ایرانی', 'persian_support' => 'پشتیبانی فارسی', 'founded_year' => 'سال تأسیس'],
    ],
    'funds' => [
        'مشخصات صندوق' => ['type' => 'نوع صندوق', 'manager' => 'مدیر', 'date' => 'آغاز فعالیت'],
        'خرید و فروش واحدها' => ['trade' => 'شیوه معامله'],
    ],
    'gold_platform' => [
        'محصولات و هزینه خرید' => ['products' => 'محصولات', 'minimum' => 'حداقل خرید', 'fee' => 'کارمزد'],
        'تحویل، مراجعه و خدمات' => ['branches' => 'تعداد شعب', 'features' => 'امکانات گزارش‌شده', 'trustmark' => 'اینماد گزارش‌شده'],
    ],
];
