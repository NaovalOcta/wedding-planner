<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class DestroyWeddingVendorRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use WeddingVendorValidationRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');
        $vendorId = $this->route('weddingVendor');
        $vendorExists = $wedding instanceof Wedding
            && $vendorId !== null
            && $wedding->weddingVendors()->whereKey($vendorId)->exists();

        return [...$this->planningCycleRules(), ...$this->vendorDeletionRules(requireFingerprint: $vendorExists)];
    }
}
