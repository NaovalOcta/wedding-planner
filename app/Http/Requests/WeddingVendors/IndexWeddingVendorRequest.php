<?php

namespace App\Http\Requests\WeddingVendors;

use App\Concerns\WeddingVendorQueryRules;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class IndexWeddingVendorRequest extends FormRequest
{
    use WeddingVendorQueryRules;

    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('viewAny', [WeddingVendor::class, $wedding]);
    }

    protected function prepareForValidation(): void
    {
        $this->replace($this->normalizeVendorQuery($this->query()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $wedding = $this->route('wedding');
        abort_unless($wedding instanceof Wedding, 404);

        return $this->vendorQueryRules($wedding, $this->all());
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->vendorQueryDefaults($this->validated());
    }

    protected function failedValidation(Validator $validator): void
    {
        $valid = Arr::except($this->all(), array_keys($validator->errors()->messages()));
        throw (new ValidationException($validator))->redirectTo(route('weddings.vendors.index', ['wedding' => $this->route('wedding'), ...$valid]));
    }
}
