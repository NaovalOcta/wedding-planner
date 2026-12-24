<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class UpdateWeddingVendorRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use WeddingVendorValidationRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $this->route('weddingVendor'));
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

        return [...$this->planningCycleRules(), ...$this->vendorRules($wedding, true)];
    }
}
