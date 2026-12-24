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

    public function __construct(
        private DeleteLockedWeddingVendors $locked,
        private ResolveVendorObligation $resolutions,
    ) {}

    /**
     * Return the stored outcome of an identical termination whose Vendor no
     * longer exists. Anything else stays an ordinary 404.
     *
     * @param  array<string, mixed>  $confirmation
     */
    public function replay(User $user, Wedding $wedding, string $vendorId, array $confirmation): void
    {
        if (filter_var($confirmation['terminate_obligation'] ?? false, FILTER_VALIDATE_BOOL) !== true) {
            $this->missing($vendorId);
        }

        $resolution = $this->resolutions->replay(
            $wedding,
            $user,
            ResolveVendorObligation::OPERATION_VENDOR_DELETE,
            (string) ($confirmation['idempotency_key'] ?? ''),
            (string) ($confirmation['obligation_fingerprint'] ?? ''),
        );

        if ($resolution === null || (int) $resolution->vendor_id_snapshot !== (int) $vendorId) {
            $this->missing($vendorId);
        }
    }

    /** @param array<string, mixed> $confirmation */
    public function handle(User $user, WeddingVendor $vendor, array $confirmation): void
    {
        $persisted = WeddingVendor::query()->findOrFail($vendor->id);
        try {
            DB::transaction(function () use ($user, $persisted, $confirmation): void {
                $wedding = Wedding::query()->lockForUpdate()->findOrFail($persisted->wedding_id);
                Gate::forUser($user)->authorize('update', $wedding);
                Validator::make($confirmation, $this->vendorDeletionRules())->validate();
                $vendor = $wedding->weddingVendors()->lockForUpdate()->find($persisted->id);
                if ($vendor === null) {
                    $this->replay($user, $wedding, (string) $persisted->id, $confirmation);

                    return;
                }
                $fingerprints = isset($confirmation['deletion_fingerprint'])
                    ? [(string) $vendor->id => $confirmation['deletion_fingerprint']]
                    : null;
                $termination = filter_var($confirmation['terminate_obligation'] ?? false, FILTER_VALIDATE_BOOL)
                    ? [
                        'fingerprint' => (string) ($confirmation['obligation_fingerprint'] ?? ''),
                        'idempotency_key' => (string) ($confirmation['idempotency_key'] ?? ''),
                    ]
                    : null;
                $this->locked->handle($wedding, new Collection([$vendor]), $fingerprints, $user, $termination);
            }, 3);
        } catch (AuthorizationException|ModelNotFoundException|ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            report(new RuntimeException('Vendor deletion failed and was rolled back.'));
            throw ValidationException::withMessages(['vendor' => __('Vendor deletion could not be completed safely. No changes were saved.')]);
        }
    }

    private function missing(string $vendorId): never
    {
        throw (new ModelNotFoundException)->setModel(WeddingVendor::class, [$vendorId]);
    }
}
