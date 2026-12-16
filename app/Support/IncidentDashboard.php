<?php

namespace App\Support;

use App\Models\IncidentReport;
use App\Models\PatrolLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class IncidentDashboard
{
    public static function revision(): string
    {
        // Compare small rows before rebuilding the dashboard and notification list.
        $changes = IncidentReport::query()->latest('updated_at')->latest('id')->limit(5)
            ->get(['id', 'updated_at', 'priority', 'category', 'status']);

        return hash('sha256', $changes->toJson());
    }

    public static function recent(): Collection
    {
        return IncidentReport::with('checkpoint:id,name')
            ->latest('incident_at')->latest('id')->limit(5)->get();
    }

    public static function priorityCounts(): array
    {
        $counts = IncidentReport::query()->selectRaw('priority, count(*) as total')
            ->groupBy('priority')->pluck('total', 'priority');

        return [
            (int) $counts->get('low', 0),
            $counts->get('normal', 0) + $counts->get('medium', 0),
            $counts->get('high', 0) + $counts->get('critical', 0),
        ];
    }

    public static function updates(User $user, string $previous): ?array
    {
        $revision = self::revision();
        if ($revision === $previous) {
            return null;
        }

        $today = now(config('app.timezone'));

        return [
            'revision' => $revision,
            'unread' => NotificationFeed::unreadCountFor($user),
            'incidents' => IncidentReport::whereIn('status', NotificationFeed::SUPERVISOR_INCIDENT_STATUSES)->count(),
            'patrols' => PatrolLog::where('status', 'valid')
                ->whereBetween('scanned_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])->count(),
            'priorities' => self::priorityCounts(),
            'recent' => view('system.incidents.recent', ['recentIncidents' => self::recent()])->render(),
            'notifications' => view('partials.notification-items', [
                'notificationItems' => NotificationFeed::unreadItemsFor($user),
            ])->render(),
        ];
    }
}
