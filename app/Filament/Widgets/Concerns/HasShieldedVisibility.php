<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Concerns;

use Illuminate\Support\Facades\Auth;

trait HasShieldedVisibility
{
    public static function canView(): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        return $user->can('widget_'.class_basename(static::class));
    }
}
