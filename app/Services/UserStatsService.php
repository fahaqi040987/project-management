<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class UserStatsService
{
    public function getSuperAdminStats(): array
    {
        $totalProjects = Project::count();
        $totalTickets = Ticket::count();
        $usersCount = User::count();
        $myTickets = DB::table('tickets')
            ->join('ticket_users', 'tickets.id', '=', 'ticket_users.ticket_id')
            ->where('ticket_users.user_id', auth()->id())
            ->count();

        return [
            'total_projects' => $totalProjects,
            'total_tickets' => $totalTickets,
            'my_tickets' => $myTickets,
            'team_members' => $usersCount,
        ];
    }

    public function getUserStats(User $user): array
    {
        $myProjects = $user->projects()->count();
        $myProjectIds = $user->projects()->pluck('projects.id')->toArray();

        $projectTickets = Ticket::whereIn('project_id', $myProjectIds)->count();
        $myAssignedTickets = $user->assignedTickets()->count();
        $myCreatedTickets = $user->createdTickets()->count();

        $newTicketsThisWeek = Ticket::whereIn('project_id', $myProjectIds)
            ->where('tickets.created_at', '>=', Carbon::now()->subDays(7))
            ->count();

        $myOverdueTickets = DB::table('tickets')
            ->join('ticket_users', 'tickets.id', '=', 'ticket_users.ticket_id')
            ->join('ticket_statuses', 'tickets.ticket_status_id', '=', 'ticket_statuses.id')
            ->where('ticket_users.user_id', $user->id)
            ->where('tickets.due_date', '<', Carbon::now())
            ->where('ticket_statuses.is_completed', false)
            ->count();

        $myCompletedThisWeek = DB::table('tickets')
            ->join('ticket_users', 'tickets.id', '=', 'ticket_users.ticket_id')
            ->join('ticket_statuses', 'tickets.ticket_status_id', '=', 'ticket_statuses.id')
            ->where('ticket_users.user_id', $user->id)
            ->where('ticket_statuses.is_completed', true)
            ->where('tickets.updated_at', '>=', Carbon::now()->subDays(7))
            ->count();

        $teamMembers = User::whereHas('projects', function ($query) use ($myProjectIds): void {
            $query->whereIn('projects.id', $myProjectIds);
        })->where('id', '!=', $user->id)->count();

        return [
            'my_projects' => $myProjects,
            'my_assigned_tickets' => $myAssignedTickets,
            'my_created_tickets' => $myCreatedTickets,
            'project_tickets' => $projectTickets,
            'my_completed_this_week' => $myCompletedThisWeek,
            'new_tickets_this_week' => $newTicketsThisWeek,
            'my_overdue_tickets' => $myOverdueTickets,
            'team_members' => $teamMembers,
        ];
    }
}
