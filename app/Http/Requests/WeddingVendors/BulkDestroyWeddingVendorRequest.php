<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\ExpectsPlanningCycle;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class BulkDestroyWeddingVendorRequest extends FormRequest
{
    use ExpectsPlanningCycle;
    use WeddingVendorValidationRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        if (! $this->isJson()) {
            return $this->all();
        }
        $raw = json_decode($this->getContent());
        $data = json_decode($this->getContent(), true);
        if (! is_object($raw) || ! is_array($data)) {
            return [];
        }
        if (isset($raw->ids) && ! is_array($raw->ids)) {
            $data['ids'] = null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->planningCycleRules(), ...$this->vendorBulkDeletionRules($this->validationData(), requireFingerprints: true)];
    }
}
