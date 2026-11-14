<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\WeddingVendor;
use Illuminate\Foundation\Http\FormRequest;

class DestroyWeddingVendorRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use WeddingVendorValidationRules;

    public function authorize(): bool
    {
        $vendor = $this->route('weddingVendor');

        return $vendor instanceof WeddingVendor && (bool) $this->user()?->can('delete', $vendor);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->vendorDeletionRules()];
    }
}
