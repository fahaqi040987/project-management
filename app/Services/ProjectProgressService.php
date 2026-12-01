<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Epic;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketStatus;
use Carbon\Carbon;
use Filament\Support\Colors\Color;

class ProjectProgressService
{
    /**
     * Fallback palette for statuses stored without a usable color.
     * Only the default/seeder names are listed here.
     */
    private const NAME_COLORS = [
        'backlog' => 'gray',
        'to do' => 'warning',
        'todo' => 'warning',
        'open' => 'warning',
        'new' => 'warning',
        'in progress' => 'info',
        'doing' => 'info',
        'review' => 'primary',
        'testing' => 'info',
        'done' => 'success',
        'completed' => 'success',
        'closed' => 'success',
        'resolved' => 'success',
        'cancelled' => 'danger',
        'canceled' => 'danger',
        'blocked' => 'danger',
        'rejected' => 'danger',
    ];

    public function percentage(Project $project): float
    {
        $totalTickets = $project->tickets()->count();

        if ($totalTickets === 0) {
            return 0.0;
        }

        $completedTickets = $project->tickets()
            ->whereHas('status', function ($query): void {
                $query->where('is_completed', true);
            })
            ->count();

        return round(($completedTickets / $totalTickets) * 100, 1);
    }

    public function bucket(Ticket $ticket, ?int $firstNonCompletedStatusId = null, bool $hasCompletedStatus = true): string
    {
        if ($ticket->status?->is_completed) {
            return 'completed';
        }

        if (! $hasCompletedStatus) {
            return 'todo';
        }

        if ($firstNonCompletedStatusId !== null && $ticket->ticket_status_id === $firstNonCompletedStatusId) {
            return 'todo';
        }

        return 'in_progress';
    }

    public function epicStats(Epic $epic): array
    {
        $tickets = $epic->relationLoaded('tickets')
            ? $epic->tickets
            : $epic->tickets()->with('status')->get();

        $totalTickets = $tickets->count();

        if ($totalTickets === 0) {
            return [
                'total' => 0,
                'completed' => 0,
                'in_progress' => 0,
                'todo' => 0,
                'progress_percentage' => 0.0,
            ];
        }

        $projectStatuses = $epic->project
            ->ticketStatuses()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $hasCompletedStatus = $projectStatuses->contains('is_completed', true);
        $firstNonCompletedId = $projectStatuses->where('is_completed', false)->first()?->id;

        $completed = 0;
        $inProgress = 0;
        $todo = 0;

        foreach ($tickets as $ticket) {
            if (! $ticket->relationLoaded('status')) {
                $ticket->load('status');
            }

            match ($this->bucket($ticket, $firstNonCompletedId, $hasCompletedStatus)) {
                'completed' => $completed++,
                'in_progress' => $inProgress++,
                default => $todo++,
            };
        }

        return [
            'total' => $totalTickets,
            'completed' => $completed,
            'in_progress' => $inProgress,
            'todo' => $todo,
            'progress_percentage' => round(($completed / $totalTickets) * 100),
        ];
    }

    public function timelineStatus(Project $project): array
    {
        $startDate = Carbon::parse($project->start_date);
        $endDate = Carbon::parse($project->end_date);
        $totalDays = $startDate->diffInDays($endDate) + 1;
        $pastDays = min($totalDays, max(0, $startDate->diffInDays(Carbon::now()) + 1));
        $progress = $totalDays > 0 ? min(1.0, $pastDays / $totalDays) : 0.0;

        $now = Carbon::now();
        $isOverdue = $now->gt($endDate);
        $isNotStarted = $now->lt($startDate);
        $isNearDeadline = ! $isOverdue && $now->diffInDays($endDate) <= 7;
        $isNearlyComplete = $progress >= 0.8;

        if ($isOverdue) {
            $status = 'Overdue';
            $color = '#ef4444';
        } elseif ($isNotStarted) {
            $status = 'Not Started';
            $color = '#6b7280';
        } elseif ($isNearlyComplete) {
            $status = 'Nearly Complete';
            $color = '#10b981';
        } elseif ($isNearDeadline) {
            $status = 'Approaching Deadline';
            $color = '#f59e0b';
        } else {
            $status = 'In Progress';
            $color = '#3b82f6';
        }

        return [
            'status' => $status,
            'color' => $color,
            'is_overdue' => $isOverdue,
            'is_not_started' => $isNotStarted,
            'progress' => $progress,
            'total_days' => $totalDays,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    /**
     * Filament badge color for a ticket status.
     *
     * The per-project `color` column wins, so custom status names (e.g. "Selesai")
     * still render the color picked by the user. A hex value is returned as a
     * Filament palette array; anything else falls back to the name map above.
     *
     * @return string|array<int, string>
     */
    public function badgeColor(?TicketStatus $status): string|array
    {
        if ($status === null) {
            return 'gray';
        }

        $color = trim((string) $status->color);

        if (preg_match('/^#[0-9a-f]{6}$/i', $color) === 1) {
            return Color::hex($color);
        }

        return self::NAME_COLORS[strtolower(trim((string) $status->name))] ?? 'gray';
    }
}
