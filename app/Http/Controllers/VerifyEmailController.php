<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();

        abort_unless((string) $user->getKey() === $id && hash_equals(sha1($user->email), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            Activity::record('email_verified', 'Mengonfirmasi alamat email sendiri.', $user, module: 'users');
        }

        return redirect()->route('profile')->with('toast', 'Email terkonfirmasi.');
    }
}
