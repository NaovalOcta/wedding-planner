<?php

namespace App\Http\Requests\Guests;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Bulk removal contract: 1-50 distinct canonical Guest ids, each paired with the
 * moderation version the client rendered. Cycle fencing follows the visit pattern.
 */
class BulkRemoveGuestsRequest extends GuestOperationRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : $this->request->all();
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string,ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $maximum = (string) PHP_INT_MAX;

        return [
            'guest_ids' => ['required', 'array', 'min:1', 'max:50', function (string $attribute, mixed $value, Closure $fail) use ($maximum): void {
                if (! is_array($value)) {
                    return;
                }
                $seen = [];
                foreach ($value as $id) {
                    if (! self::isCanonicalIdentifier($id, $maximum)) {
                        $fail('One or more Guest identifiers are malformed.');

                        return;
                    }
                    if (isset($seen[$id])) {
                        $fail('Guest identifiers must be distinct.');

                        return;
                    }
                    $seen[$id] = true;
                }
            }],
            'moderation_versions' => ['required', 'array', 'min:1', 'max:50', function (string $attribute, mixed $value, Closure $fail) use ($maximum): void {
                if (! is_array($value)) {
                    return;
                }
                foreach ($value as $id => $version) {
                    if (! self::isCanonicalIdentifier((string) $id, $maximum)) {
                        $fail('One or more moderation version keys are malformed.');

                        return;
                    }
                    if (! is_int($version) || $version < 0) {
                        $fail('One or more moderation versions are malformed.');

                        return;
                    }
                }
            }],
            'reason_code' => ['required', 'in:NOT_RECOGNIZED,UNCLEAR_IDENTITY,DUPLICATE_ENTRY,ADMIN_CORRECTION'],
            'expected_cycle' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RequireCurrentWeddingCycle::isValid($value)) {
                    $fail('The planning cycle is invalid.');
                }
            }],
        ];
    }

    private static function isCanonicalIdentifier(mixed $id, string $maximum): bool
    {
        if (! is_string($id) || preg_match('/\A[1-9][0-9]*\z/', $id) !== 1
            || strlen($id) > strlen($maximum)
            || (strlen($id) === strlen($maximum) && strcmp($id, $maximum) > 0)) {
            return false;
        }

        return true;
    }
}
