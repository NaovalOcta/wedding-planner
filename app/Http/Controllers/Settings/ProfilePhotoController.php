<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Weddings\ResolveNavigationContext;
use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfilePhotoUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

class ProfilePhotoController extends Controller
{
    /**
     * Store a new profile photo and safely replace the previous file.
     */
    public function update(ProfilePhotoUpdateRequest $request, ResolveNavigationContext $navigationContext): RedirectResponse
    {
        $user = $request->user();
        $disk = Storage::disk('public');
        $newPath = $disk->putFile('profile-photos', $request->file('photo'));

        if ($newPath === false) {
            throw new RuntimeException('Profile photo could not be stored.');
        }

        try {
            $oldPath = $user->getConnection()->transaction(function () use ($user, $newPath): ?string {
                $account = User::query()->lockForUpdate()->findOrFail($user->id);
                abort_unless($account->account_status === AccountStatus::Active, 403);
                $oldPath = $account->profile_photo;
                $account->profile_photo = $newPath;

                if (! $account->save()) {
                    throw new RuntimeException('Profile photo could not be saved.');
                }

                return $oldPath;
            });
        } catch (Throwable $exception) {
            $this->cleanUpPhoto($newPath);

            throw $exception;
        }

        if ($oldPath !== null) {
            $this->cleanUpPhoto($oldPath);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile photo updated.')]);

        return to_route('profile.edit', $navigationContext->profileReturnQuery($request));
    }

    /**
     * Remove the current profile photo without restoring a failed cleanup.
     */
    public function destroy(Request $request, ResolveNavigationContext $navigationContext): RedirectResponse
    {
        $user = $request->user();
        $oldPath = $user->getConnection()->transaction(function () use ($user): ?string {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($account->account_status === AccountStatus::Active, 403);
            $oldPath = $account->profile_photo;

            if ($oldPath !== null) {
                $account->profile_photo = null;

                if (! $account->save()) {
                    throw new RuntimeException('Profile photo could not be removed.');
                }
            }

            return $oldPath;
        });

        if ($oldPath !== null) {
            $this->cleanUpPhoto($oldPath);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile photo removed.')]);

        return to_route('profile.edit', $navigationContext->profileReturnQuery($request));
    }

    /**
     * Attempt cleanup without invalidating a database state that has committed.
     */
    private function cleanUpPhoto(string $path): void
    {
        try {
            if (User::query()->where('profile_photo', $path)->exists()) {
                return;
            }

            if (! Storage::disk('public')->delete($path)) {
                throw new RuntimeException('Profile photo cleanup failed.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
