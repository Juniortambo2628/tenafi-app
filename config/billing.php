<?php

/*
| TenaFi subscription pricing (KES).
|
| The plan prices hosts are charged are the ones on the public pricing (Admin →
| Public Pages → pricing): PlanPricing reads them from there. The prices below
| are the ones a fresh install ships and are used only when a page has none;
| tests/Feature/TrueBillingTest.php fails if the two differ.
*/

return [
    'currency' => 'KES',

    // Price per unit (a rental unit or a business location) per month.
    // What each includes is what the pricing page says (App\Services\Billing\AccountPlan
    // applies it): "messages" are WhatsApp and SMS messages to guests per unit in
    // a month, "campaigns" the WhatsApp and SMS campaigns in a "month" or
    // "quarter". Email campaigns are included on all three.
    'plans' => [
        'basic' => ['name' => 'Basic', 'price' => 1500, 'messages' => 100, 'campaigns' => [1, 'quarter'], 'channels' => ['sms'],
            'features' => ['campaigns', 'reviews']],
        'starter' => ['name' => 'Starter', 'price' => 3000, 'messages' => 300, 'campaigns' => [1, 'month'], 'channels' => ['sms', 'whatsapp'],
            'features' => ['campaigns', 'reviews', 'report', 'extras']],
        'growth' => ['name' => 'Growth', 'price' => 4500, 'messages' => 700, 'campaigns' => [4, 'month'], 'channels' => ['sms', 'whatsapp'],
            'features' => ['campaigns', 'reviews', 'report', 'extras', 'birthdays']],
    ],

    // Without a paid plan: the WiFi page, the guest list and the dashboard.
    'free' => ['name' => 'Free', 'price' => 0, 'messages' => 0, 'campaigns' => [0, 'month'], 'channels' => [], 'features' => []],

    // The free months at the start (how many is on the pricing page) are on this plan.
    'free_months_plan' => 'basic',
    'free_months' => 3,

    // Days a plan keeps working after it ends, before the account moves to Free.
    'grace_days' => 7,

    'default_plan' => 'starter',

    // Minimum units => percent off the unit price. Highest match wins.
    'volume_discounts' => [
        50 => 30,
        10 => 20,
    ],

    // discount: percent off; free_months: months not charged.
    'cycles' => [
        'monthly' => ['label' => 'Monthly', 'months' => 1, 'discount' => 0, 'free_months' => 0],
        'quarterly' => ['label' => 'Quarterly', 'months' => 3, 'discount' => 5, 'free_months' => 0],
        'yearly' => ['label' => 'Yearly', 'months' => 12, 'discount' => 0, 'free_months' => 2],
    ],
];
