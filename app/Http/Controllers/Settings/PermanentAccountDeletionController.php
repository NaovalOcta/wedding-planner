<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Auth\PermanentlyDeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PermanentlyDeleteAccountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PermanentAccountDeletionController extends Controller
{
    public function show(Request $request): Response
    {
        abort_unless($request->user()->isEligibleForPermanentDeletion(), 403);

        return Inertia::render('auth/permanent-account-deletion', [
            'requiresGoogleReauthentication' => ! $request->user()->hasPasswordCapability(),
        ]);
    }

    public function destroy(
        PermanentlyDeleteAccountRequest $request,
        PermanentlyDeleteAccount $permanentlyDeleteAccount,
    ): RedirectResponse {
        $photoCleanupQueued = $permanentlyDeleteAccount->handle($request->user());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $photoCleanupQueued
            ? "Akun berhasil dihapus\n\nAkun Anda telah berhasil dihapus secara permanen. Penghapusan file foto profil sedang diproses secara otomatis oleh sistem.\n\nJika terjadi kendala, sistem akan mencoba kembali.\n\nJika Anda membutuhkan bantuan lebih lanjut, silakan hubungi tim dukungan melalui email resmi aplikasi."
            : __('Your account was permanently deleted.'));
    }
}
