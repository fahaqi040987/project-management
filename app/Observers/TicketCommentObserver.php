<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\TicketComment;
use App\Services\NotificationService;

class TicketCommentObserver
{
    public function __construct(
        protected NotificationService $notificationService,
    ) {}

    public function created(TicketComment $comment): void
    {
        $this->notificationService->notifyCommentAdded($comment);
    }

    public function updated(TicketComment $comment): void
    {
        if ($comment->wasChanged('comment')) {
            $this->notificationService->notifyCommentUpdated($comment);
        }
    }
}
