<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\NewPasswordController as FortifyNewPasswordController;

class NewPasswordController extends FortifyNewPasswordController
{
    public function store(Request $request): Responsable
    {
        $request->validate([
            'token' => 'required',
            Fortify::email() => 'required|email',
            'password' => 'required',
        ]);

        $email = (string) $request->input(Fortify::email());

        if (config('fortify.lowercase_usernames')) {
            $email = Str::lower($email);
        }

        $id = User::query()->where('email', $email)->value('id');

        return DB::transaction(function () use ($request, $id, $email): Responsable {
            if ($id !== null) {
                $account = User::query()->whereKey($id)->lockForUpdate()->first();

                if ($account === null || $account->email !== $email) {
                    return app(FailedPasswordResetResponse::class, ['status' => Password::INVALID_TOKEN]);
                }
            }

            return parent::store($request);
        });
    }
}
