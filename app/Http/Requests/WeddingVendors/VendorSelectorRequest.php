<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\WeddingVendorQueryRules;
use App\Models\Wedding;
use Illuminate\Foundation\Http\FormRequest;

class VendorSelectorRequest extends FormRequest
{
    use WeddingVendorQueryRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('view', $wedding);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeVendorQuery($this->query()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->vendorSelectorRules($this->all());
    }

    protected function getRedirectUrl(): string
    {
        return route('weddings.budgets.show', [$this->route('wedding'), $this->route('budget')]);
    }
}
