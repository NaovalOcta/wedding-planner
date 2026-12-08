<?php

namespace App\Http\Requests\Weddings;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Actions\Weddings\ResolveNavigationContext;
use App\Concerns\WeddingValidationRules;
use App\Models\Wedding;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use UnexpectedValueException;

class UpdateWeddingRequest extends FormRequest
{
    use WeddingValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $wedding = $this->route('wedding');

        return $wedding instanceof Wedding && (bool) $this->user()?->can('update', $wedding);
    }

    protected function getRedirectUrl(): string
    {
        $wedding = $this->route('wedding');
        if ($wedding instanceof Wedding && ($this->query()['settings_context'] ?? null) === 'wedding-information') {
            return app(ResolveNavigationContext::class)->informationReturnFrom($this, $wedding)
                ?? route('dashboard');
        }

        return parent::getRedirectUrl();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The cycle estimate is reserved for onboarding and the reset lifecycle;
     * a key present in the payload is rejected outright (even when null).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [...$this->weddingRules(),
            'initial_guest_count' => ['prohibited'],
            'expected_cycle' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RequireCurrentWeddingCycle::isValid($value)) {
                    $fail('The planning cycle is invalid.');
                }
            }]];
    }

    /**
     * Validated Information fields plus the authoritative cycle epoch the
     * form was rendered with. The estimate never reaches the domain action
     * from a normal Wedding update.
     *
     * @return array{wedding_name: string, bride_name: string, groom_name: string, wedding_date: string, wedding_end_date: string, description: string|null, venue: string, address: string, city: string, expected_cycle: string}
     */
    public function weddingData(): array
    {
        $data = [
            'wedding_name' => $this->validatedString('wedding_name'),
            'bride_name' => $this->validatedString('bride_name'),
            'groom_name' => $this->validatedString('groom_name'),
            'wedding_date' => $this->validatedString('wedding_date'),
            'wedding_end_date' => $this->validatedString('wedding_end_date'),
            'description' => $this->validatedNullableString('description'),
            'venue' => $this->validatedString('venue'),
            'address' => $this->validatedString('address'),
            'city' => $this->validatedString('city'),
        ];

        $cycle = $this->validated('expected_cycle');

        if (! is_string($cycle) || ! RequireCurrentWeddingCycle::isValid($cycle)) {
            throw new UnexpectedValueException('The planning cycle is invalid.');
        }
        $data['expected_cycle'] = $cycle;

        return $data;
    }
}
