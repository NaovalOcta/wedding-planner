<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Http\FormRequest;

class StoreWeddingVendorRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use WeddingVendorValidationRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('create', [WeddingVendor::class, $wedding]);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeVendorInput($this->all()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');
        abort_unless($wedding instanceof Wedding, 404);

        return [...$this->planningCycleRules(), ...$this->vendorRules($wedding, false)];
    }
}
