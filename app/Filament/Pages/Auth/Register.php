<?php

namespace App\Filament\Pages\Auth;

use App\Services\NotificationService;
use Filament\Auth\Pages\Register as BaseRegister;
use Illuminate\Database\Eloquent\Model;

class Register extends BaseRegister
{
    /**
     * Setelah user dibuat: beri role default terbatas & beri tahu admin.
     */
    protected function handleRegistration(array $data): Model
    {
        $user = parent::handleRegistration($data);

        $user->assignDefaultRegistrationRole();

        app(NotificationService::class)->notifyNewUserRegistration($user);

        return $user;
    }
}
