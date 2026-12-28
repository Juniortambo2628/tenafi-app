<?php

namespace App\Services\Billing;

use App\Models\LandingPage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cms\V2Pages;
use InvalidArgumentException;

/**
 * The single place TenaFi prices are worked out. A plan costs what the public
 * pricing says (Admin → Public Pages), so the site and the bill can't differ;
 * the discounts are in config/billing.php. Payments always charge a
 * server-side quote, never an amount sent by the browser.
 */
class PlanPricing
{
    /** Whose public pricing an account pays: a business its own, everyone else the hosts'. */
    public static function audience(?User $user): string
    {
        return $user?->isBusiness() ? 'business' : 'hosts';
    }

    /**
     * The plans you pay for, at the price the public pages show (the same
     * section /pricing shows: the audience page's v2 copy, else the page).
     *
     * @return array<string, array{name: string, price: int}>
     */
    public function plans(string $audience = 'hosts'): array
    {
        $content = $this->content($audience);
        $published = [];
        for ($i = 0; array_key_exists("plans.{$i}.id", $content); $i++) {
            // As the site reads it (pricingMath.js kesOf): the digits of "KES 1,500".
            $published[strtolower(trim(strip_tags((string) $content["plans.{$i}.id"])))] = (int) preg_replace('/\D/', '', strip_tags((string) ($content["plans.{$i}.price_kes"] ?? '')));
        }

        return collect(config('billing.plans'))
            ->map(fn ($plan, $id) => ['price' => ($published[$id] ?? 0) ?: $plan['price']] + $plan)
            ->all();
    }

    /** How many months are free at the start, as the pricing page says. */
    public function freeMonths(string $audience = 'hosts'): int
    {
        $published = $this->content($audience)['free_months'] ?? null;

        return is_numeric($published) ? max(0, (int) $published) : config('billing.free_months');
    }

    /** @return array<string, mixed> */
    private function content(string $audience): array
    {
        $section = collect(LandingPage::publicSections(V2Pages::audienceSlug($audience)) ?: LandingPage::publicSections($audience))
            ->firstWhere('section_key', 'pricing');

        return $section['content'] ?? [];
    }

    /**
     * @return array{plan: string, plan_name: string, units: int, cycle: string, cycle_label: string, months: int, unit_price: int, volume_discount: int, monthly_total: int, cycle_discount: int, free_months: int, total: int, currency: string}
     */
    public function quote(string $plan, int $units = 1, string $cycle = 'monthly', string $audience = 'hosts'): array
    {
        $plans = $this->plans($audience);
        $cycles = config('billing.cycles');

        if (! isset($plans[$plan])) {
            throw new InvalidArgumentException("Unknown plan [{$plan}].");
        }
        if (! isset($cycles[$cycle])) {
            throw new InvalidArgumentException("Unknown billing cycle [{$cycle}].");
        }

        $units = max(1, $units);
        $volumeDiscount = $this->volumeDiscount($units);
        $unitPrice = $plans[$plan]['price'];

        $monthly = $unitPrice * $units * (100 - $volumeDiscount) / 100;

        $c = $cycles[$cycle];
        $total = $monthly * ($c['months'] - $c['free_months']) * (100 - $c['discount']) / 100;

        return [
            'plan' => $plan,
            'plan_name' => $plans[$plan]['name'],
            'units' => $units,
            'cycle' => $cycle,
            'cycle_label' => $c['label'],
            'months' => $c['months'],
            'unit_price' => $unitPrice,
            'volume_discount' => $volumeDiscount,
            'monthly_total' => (int) round($monthly),
            'cycle_discount' => $c['discount'],
            'free_months' => $c['free_months'],
            'total' => (int) round($total),
            'currency' => config('billing.currency'),
        ];
    }

    public function volumeDiscount(int $units): int
    {
        foreach (collect(config('billing.volume_discounts'))->sortKeysDesc() as $minUnits => $percent) {
            if ($units >= $minUnits) {
                return $percent;
            }
        }

        return 0;
    }

    /**
     * Validation rules for a plan selection. Optional rules suit query
     * params, where missing values fall back to the saved selection.
     *
     * @return array<string, string>
     */
    public static function rules(bool $optional = false): array
    {
        $rules = [
            'plan' => 'required|in:'.implode(',', array_keys(config('billing.plans'))),
            'units' => 'required|integer|min:1|max:1000',
            'cycle' => 'required|in:'.implode(',', array_keys(config('billing.cycles'))),
        ];

        return $optional ? array_map(fn ($rule) => str_replace('required|', 'sometimes|', $rule), $rules) : $rules;
    }

    /**
     * Whether hosts must pay to use the dashboard. Only the billing switch
     * turns it on (Admin → Settings → Billing, see BillingSwitch): saving
     * payment keys never does.
     */
    public static function enforced(): bool
    {
        return Setting::getValue('billing_enabled') === 'enabled';
    }
}
