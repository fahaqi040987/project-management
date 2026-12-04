<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();

            $user = User::where('google_id', $googleUser->id)->first();

            if ($user) {
                Auth::login($user);

                return redirect()->intended('/admin');
            }

            $existingUser = User::where('email', $googleUser->email)->first();

            if ($existingUser) {
                $existingUser->update([
                    'google_id' => $googleUser->id,
                    // Email sudah dibuktikan Google, jadi tidak perlu verifikasi manual.
                    'email_verified_at' => $existingUser->email_verified_at ?? now(),
                ]);
                Auth::login($existingUser);

                return redirect()->intended('/admin');
            }

            $newUser = User::create([
                'name' => $googleUser->name,
                'email' => $googleUser->email,
                'google_id' => $googleUser->id,
                // Kolom password NOT NULL, dan user ini login lewat Google.
                'password' => Str::random(40),
                'email_verified_at' => now(),
            ]);

            $newUser->assignDefaultRegistrationRole();

            Auth::login($newUser);

            return redirect()->intended('/admin');

        } catch (Exception $e) {
            Log::error('Google authentication failed: '.$e->getMessage());

            return redirect('/admin/login')->with('error', 'Something went wrong with Google authentication.');
        }
    }
}
