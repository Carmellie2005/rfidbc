<?php

namespace App\Jobs;

use App\Models\SosAlert;
use App\Services\SupervisorPushNotifier;
use Illuminate\Foundation\Bus\Dispatchable;

class SendSosPush
{
    use Dispatchable;

    public function __construct(public int $alertId)
    {
    }

    public function handle(SupervisorPushNotifier $notifier): void
    {
        $alert = SosAlert::find($this->alertId);
        if ($alert && ! $alert->resolved_at) {
            $notifier->sendSosAlert($alert);
        }
    }
}
