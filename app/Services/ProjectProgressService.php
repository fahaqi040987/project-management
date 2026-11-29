<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Epic;
use App\Models\Project;
use App\Models\Ticket;
use Carbon\Carbon;

class ProjectProgressService
{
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
        $isNearDeadline = ! $isOverdue && $now->diffInDays($endDate) <= 7;
        $isNearlyComplete = $progress >= 0.8;

        if ($isOverdue) {
            $status = 'Overdue';
            $color = '#ef4444';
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
            'progress' => $progress,
            'total_days' => $totalDays,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }
}
