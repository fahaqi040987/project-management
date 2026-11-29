<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasShieldedVisibility;
use App\Services\UserStatsService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    use HasShieldedVisibility;

    protected ?string $pollingInterval = '30s';

    protected ?string $heading = 'Overview';

    protected function getStats(): array
    {
        $user = auth()->user();

        if ($user->isSuperAdmin()) {
            return $this->getSuperAdminStats();
        }

        return $this->getUserStats();
    }

    protected function getSuperAdminStats(): array
    {
        $stats = app(UserStatsService::class)->getSuperAdminStats();

        return [
            Stat::make('Total Projects', $stats['total_projects'])
                ->description('Active projects in the system')
                ->descriptionIcon('heroicon-m-rectangle-stack')
                ->color('primary'),

            Stat::make('Total Tickets', $stats['total_tickets'])
                ->description('Tickets across all projects')
                ->descriptionIcon('heroicon-m-ticket')
                ->color('success'),

            Stat::make('My Assigned Tickets', $stats['my_tickets'])
                ->description('Tickets assigned to you')
                ->descriptionIcon('heroicon-m-user-circle')
                ->color('info'),

            Stat::make('Team Members', $stats['team_members'])
                ->description('Registered users')
                ->descriptionIcon('heroicon-m-users')
                ->color('gray'),
        ];
    }

    protected function getUserStats(): array
    {
        $stats = app(UserStatsService::class)->getUserStats(auth()->user());
        $myAssignedTickets = $stats['my_assigned_tickets'];
        $myCompletedThisWeek = $stats['my_completed_this_week'];
        $myOverdueTickets = $stats['my_overdue_tickets'];

        return [
            Stat::make('My Projects', $stats['my_projects'])
                ->description('Projects you are member of')
                ->descriptionIcon('heroicon-m-rectangle-stack')
                ->color('primary'),

            Stat::make('My Assigned Tickets', $myAssignedTickets)
                ->description('Tickets assigned to you')
                ->descriptionIcon('heroicon-m-user-circle')
                ->color($myAssignedTickets > 10 ? 'danger' : ($myAssignedTickets > 5 ? 'warning' : 'success')),

            Stat::make('My Created Tickets', $stats['my_created_tickets'])
                ->description('Tickets you created')
                ->descriptionIcon('heroicon-m-pencil-square')
                ->color('info'),

            Stat::make('Project Tickets', $stats['project_tickets'])
                ->description('Total tickets in your projects')
                ->descriptionIcon('heroicon-m-ticket')
                ->color('success'),

            Stat::make('Completed This Week', $myCompletedThisWeek)
                ->description('Your completed tickets')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color($myCompletedThisWeek > 0 ? 'success' : 'gray'),

            Stat::make('New Tasks This Week', $stats['new_tickets_this_week'])
                ->description('Created in your projects')
                ->descriptionIcon('heroicon-m-plus-circle')
                ->color('info'),

            Stat::make('My Overdue Tasks', $myOverdueTickets)
                ->description('Your past due tickets')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($myOverdueTickets > 0 ? 'danger' : 'success'),

            Stat::make('Team Members', $stats['team_members'])
                ->description('People in your projects')
                ->descriptionIcon('heroicon-m-users')
                ->color('gray'),
        ];
    }
}
