<?php

namespace App\Services;

use App\Models\IncidentReport;
use App\Support\IncidentPriority;

class IncidentAlertRouter
{
    public function __construct(
        private SupervisorPushNotifier $push,
        private SupervisorEmailNotifier $email,
    ) {
    }

    public function dispatch(IncidentReport $incident): void
    {
        // NotificationFeed already includes every submitted incident in the supervisor's inbox.
        $priority = IncidentPriority::normalize($incident->priority);
        if ($priority === IncidentPriority::Low) {
            return;
        }

        // Keep delivery independent so an unavailable push provider cannot suppress email.
        rescue(fn () => $this->push->sendIncidentSubmitted($incident));

        if ($priority === IncidentPriority::Critical) {
            rescue(fn () => $this->email->sendIncidentSubmitted($incident));
        }
    }
}
