<?php

use App\Models\LandingContent;
use App\Models\LandingPage;
use Illuminate\Database\Migrations\Migration;

/**
 * The rentals sign-up form asks for the property's name (optional), after
 * "How many units?". Only the question is added: the admin's wording, order
 * and other questions stay. It can be edited or removed in Public Pages.
 */
return new class extends Migration
{
    private const FIELD = ['key' => 'businessName', 'label' => 'Property name', 'type' => 'text', 'required' => false, 'options' => [], 'placeholder' => 'e.g. Kilimani Garden Apartments', 'hint' => '(optional)'];

    public function up(): void
    {
        $this->change(function (array $fields): array {
            $keys = array_column($fields, 'key');
            $units = array_search('units', $keys, true);
            if ($units === false || in_array('businessName', $keys, true)) {
                return $fields;
            }
            array_splice($fields, $units + 1, 0, [self::FIELD]);

            return $fields;
        });
    }

    public function down(): void
    {
        $this->change(fn (array $fields): array => array_values(array_filter($fields, fn ($f) => ($f['key'] ?? null) !== 'businessName')));
    }

    /** Every rentals form: /hosts and its copies. */
    private function change(callable $edit): void
    {
        LandingContent::where('content_key', 'like', 'steps.%.fields')
            ->whereHas('section', fn ($q) => $q->where('section_key', 'signup')
                ->whereHas('contents', fn ($c) => $c->where('content_key', 'signup_type')->where('value', 'host')))
            ->get()
            ->each(function (LandingContent $row) use ($edit) {
                $fields = json_decode((string) $row->value, true);
                if (is_array($fields) && ($new = $edit($fields)) !== $fields) {
                    $row->update(['value' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                }
            });

        LandingPage::clearCache();
    }
};
