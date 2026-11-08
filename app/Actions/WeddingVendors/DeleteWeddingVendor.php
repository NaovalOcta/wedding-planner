<?php

namespace App\Actions\WeddingVendors;

use App\Concerns\WeddingVendorValidationRules;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DeleteWeddingVendor
{
    use WeddingVendorValidationRules;

    public function __construct(private DeleteLockedWeddingVendors $locked) {}

    /** @param array<string, mixed> $confirmation */
    public function handle(User $user, WeddingVendor $vendor, array $confirmation): void
    {
        $persisted = WeddingVendor::query()->findOrFail($vendor->id);
        try {
            DB::transaction(function () use ($user, $persisted, $confirmation): void {
                $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
                Gate::forUser($user)->authorize('update', $wedding);
                Validator::make($confirmation, $this->vendorDeletionRules())->validate();
                $vendor = $wedding->weddingVendors()->lockForUpdate()->findOrFail($persisted->id);
                $this->locked->handle($wedding, new Collection([$vendor]));
            }, 3);
        } catch (AuthorizationException|ModelNotFoundException|ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            report(new RuntimeException('Vendor deletion failed and was rolled back.'));
            throw ValidationException::withMessages(['vendor' => __('Vendor deletion could not be completed safely. No changes were saved.')]);
        }
    }
}
