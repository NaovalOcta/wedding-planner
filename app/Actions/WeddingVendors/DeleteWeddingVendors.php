<?php

namespace App\Actions\WeddingVendors;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\WeddingVendorValidationRules;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DeleteWeddingVendors
{
    use WeddingVendorValidationRules;

    public function __construct(private DeleteLockedWeddingVendors $locked) {}

    /** @param array<string, mixed> $input */
    public function handle(User $user, Wedding $wedding, array $input): void
    {
        $weddingId = (new ParseChecklistTaskIdentifier)->modelKey($wedding);
        try {
            DB::transaction(function () use ($user, $weddingId, $input): void {
                $wedding = Wedding::query()->lockForUpdate()->findOrFail($weddingId);
                Gate::forUser($user)->authorize('update', $wedding);
                $validated = Validator::make($input, $this->vendorBulkDeletionRules($input))->validate();
                $vendors = $wedding->weddingVendors()->whereKey($validated['ids'])->orderBy('id')->lockForUpdate()->get();
                if ($vendors->count() !== count($validated['ids'])) {
                    throw ValidationException::withMessages(['ids' => __('The selected Vendors are unavailable. Reload the list.')]);
                }
                $fingerprints = $validated['deletion_fingerprints'] ?? null;
                if ($fingerprints !== null) {
                    $expectedIds = array_map('strval', $validated['ids']);
                    $fingerprintIds = array_map('strval', array_keys($fingerprints));
                    sort($expectedIds);
                    sort($fingerprintIds);
                    if ($expectedIds !== $fingerprintIds) {
                        throw ValidationException::withMessages(['deletion_fingerprints' => __('Reload the Vendor list and confirm the complete selection again.')]);
                    }
                }
                $this->locked->handle($wedding, $vendors, $fingerprints);
            }, 3);
        } catch (AuthorizationException|ModelNotFoundException $exception) {
            throw $exception;
        } catch (ValidationException $exception) {
            if (array_intersect(array_keys($exception->errors()), ['vendor', 'appointment', 'deletion_fingerprint', 'deletion_fingerprints'])) {
                throw ValidationException::withMessages(['ids' => __('The selected Vendors could not be deleted safely. No changes were saved.')]);
            }
            throw $exception;
        } catch (Throwable) {
            report(new RuntimeException('Vendor bulk deletion failed and was rolled back.'));
            throw ValidationException::withMessages(['ids' => __('The selected Vendors could not be deleted safely. No changes were saved.')]);
        }
    }
}
