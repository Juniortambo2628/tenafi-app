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
    'plans' => [
        'basic' => ['name' => 'Basic', 'price' => 1500],
        'starter' => ['name' => 'Starter', 'price' => 3000],
        'growth' => ['name' => 'Growth', 'price' => 4500],
    ],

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
