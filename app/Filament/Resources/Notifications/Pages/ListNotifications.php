<?php

namespace App\Filament\Resources\Notifications\Pages;

use App\Filament\Resources\Notifications\NotificationResource;
use App\Models\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListNotifications extends ListRecords
{
    protected static string $resource = NotificationResource::class;

    public function getTabs(): array
    {
        $tabs = [];

        if (auth()->user()->isSuperAdmin()) {
            $tabs['all_notifications'] = Tab::make('All Notifications')
                ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'ticket.project']))
                ->badge(Notification::count())
                ->badgeColor('primary');
        }
        $tabs['all'] = Tab::make(auth()->user()->isSuperAdmin() ? 'My Notifications' : 'All')
            ->modifyQueryUsing(fn (Builder $query) => $query->forUser(auth()->id()))
            ->badge(Notification::forUser(auth()->id())->count());

        $tabs['unread'] = Tab::make('Unread')
            ->modifyQueryUsing(fn (Builder $query) => $query->forUser(auth()->id())->unread()
            )
            ->badge(Notification::forUser(auth()->id())->unread()->count())
            ->badgeColor('danger');

        $tabs['read'] = Tab::make('Read')
            ->modifyQueryUsing(fn (Builder $query) => $query->forUser(auth()->id())->read()
            )
            ->badge(Notification::forUser(auth()->id())->read()->count())
            ->badgeColor('success');

        return $tabs;
    }
}
