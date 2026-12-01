<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Notifications\PasswordChanged;
use App\Services\LoginLock;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        // Token yang sempat dibuat sebelum dinonaktifkan tidak boleh dipakai.
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }

        DB::transaction(function () use ($user, $input) {
            $user->forceFill(['password' => Hash::make($input['password'])])->save();
            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
            app(LoginLock::class)->clear($user->email);
            Activity::record('password_reset', "Password direset: $user->email", module: 'auth', actor: $user);
        });

        (new PasswordChanged)->sendTo($user);
    }
}
