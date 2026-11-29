<?php

namespace App\Livewire;

use App\Models\ExternalAccess;
use Livewire\Component;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;

class ExternalLogin extends Component
{
    public $token;
    public $password;
    public $error;

    private const MAX_LOGIN_ATTEMPTS = 5;

    public function mount($token)
    {
        $this->token = $token;

        if (Session::get('external_authenticated_' . $token)) {
            return redirect()->route('external.dashboard', $token);
        }

        $externalAccess = ExternalAccess::where('access_token', $token)
            ->where('is_active', true)
            ->first();

        if (!$externalAccess) {
            abort(404, 'External access not found');
        }
    }

    public function authenticate()
    {
        $this->login();
    }

    public function login()
    {
        $this->error = null;

        $rateLimitKey = 'external-login:' . sha1($this->token . '|' . request()->ip());

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            $this->error = "Too many attempts. Please try again in {$seconds} seconds.";

            return;
        }

        $externalAccess = ExternalAccess::where('access_token', $this->token)
            ->where('is_active', true)
            ->first();

        if (!$externalAccess || !Hash::check($this->password, $externalAccess->password)) {
            RateLimiter::hit($rateLimitKey);

            $this->error = 'Invalid password';

            return;
        }

        RateLimiter::clear($rateLimitKey);
        $externalAccess->updateLastAccessed();

        request()->session()->regenerate();

        Session::put('external_authenticated_' . $this->token, true);

        return redirect()->route('external.dashboard', $this->token);
    }

    public function render()
    {
        return view('livewire.external-login')
            ->layout('layouts.external');
    }
}