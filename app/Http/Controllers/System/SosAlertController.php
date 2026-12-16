<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Jobs\SendSosPush;
use App\Models\Guard;
use App\Models\SosAlert;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SosAlertController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $guard = $this->guard($request);
        $data = $request->validate(['request_id' => ['required', 'regex:/^[a-f0-9]{32}$/']]);

        $alert = DB::transaction(function () use ($guard, $data) {
            // Serialize taps from multiple tabs and make retries safe after a lost response.
            $guard = Guard::whereKey($guard->id)->where('status', 'active')->lockForUpdate()->firstOrFail();
            $existing = SosAlert::where('guard_id', $guard->id)
                ->where(fn ($query) => $query->where('request_id', $data['request_id'])->orWhereNull('resolved_at'))
                ->latest('id')->first();

            if ($existing) {
                return $existing;
            }

            $alert = SosAlert::create([
                'guard_id' => $guard->id,
                'guard_name' => $guard->name,
                'employee_no' => $guard->employee_no,
                'request_id' => $data['request_id'],
            ]);

            foreach (User::where('role', 'admin')->pluck('id') as $supervisorId) {
                SystemNotification::create([
                    'user_id' => $supervisorId,
                    'type' => 'SOS',
                    'title' => 'SOS · Assistance requested',
                    'body' => $guard->name.' requested emergency assistance.',
                    'href' => route('sos.index').'#sos-'.$alert->id,
                    'badge' => 'Emergency',
                ]);
            }

            AuditLogger::record('sos_sent', 'Guard requested emergency assistance.', $alert);

            return $alert;
        }, 3);

        if ($alert->wasRecentlyCreated) {
            // A slow or unreachable push provider must not delay the server receipt.
            SendSosPush::dispatchAfterResponse($alert->id);
        }

        return $this->receipt($alert, $alert->wasRecentlyCreated ? 201 : 200);
    }

    public function status(Request $request): JsonResponse
    {
        $guard = $this->guard($request);
        $data = $request->validate(['request_id' => ['sometimes', 'regex:/^[a-f0-9]{32}$/']]);
        $alert = SosAlert::where('guard_id', $guard->id)
            ->when(isset($data['request_id']),
                fn ($query) => $query->where('request_id', $data['request_id']),
                fn ($query) => $query->whereNull('resolved_at'))
            ->latest('id')->first();

        return $this->receipt($alert);
    }

    public function details(Request $request, SosAlert $alert): JsonResponse
    {
        abort_unless($alert->guard_id === $this->guard($request)->id, 403);
        $data = $request->validate([
            'category' => ['required_without:latitude', 'string', Rule::in(SosAlert::CATEGORIES)],
            'latitude' => ['required_with:longitude,accuracy_m', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude,accuracy_m', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['sometimes', 'numeric', 'between:0,50000000'],
        ]);

        $alert = DB::transaction(function () use ($alert, $data) {
            $alert = SosAlert::lockForUpdate()->findOrFail($alert->id);
            abort_if($alert->resolved_at, 409, 'This SOS has already been resolved.');

            if (isset($data['category'])) {
                $alert->category = $data['category'];
            }
            if (isset($data['latitude'])) {
                $alert->latitude = $data['latitude'];
                $alert->longitude = $data['longitude'];
                $alert->accuracy_m = isset($data['accuracy_m']) ? ceil($data['accuracy_m']) : null;
                $alert->location_received_at = now();
            }
            $alert->save();
            AuditLogger::record('sos_updated', 'Guard updated SOS details.', $alert, [
                'location_shared' => isset($data['latitude']),
                'category' => $alert->category,
            ]);

            return $alert;
        });

        return $this->receipt($alert);
    }

    public function index(): Response
    {
        return response()->view('system.sos.index', [
            'alerts' => $this->activeAlerts(),
            'history' => SosAlert::with(['responder', 'resolver'])->whereNotNull('resolved_at')
                ->latest('resolved_at')->paginate(15),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function active(Request $request): JsonResponse
    {
        $result = $request->boolean('summary')
            ? ['count' => SosAlert::whereNull('resolved_at')->count()]
            : ['alerts' => $this->activeAlerts()];

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function acknowledge(Request $request, SosAlert $alert): RedirectResponse
    {
        return $this->respond($request, $alert, false);
    }

    public function resolve(Request $request, SosAlert $alert): RedirectResponse
    {
        return $this->respond($request, $alert, true);
    }

    private function respond(Request $request, SosAlert $alert, bool $resolve): RedirectResponse
    {
        $message = DB::transaction(function () use ($request, $alert, $resolve) {
            $alert = SosAlert::lockForUpdate()->findOrFail($alert->id);

            if ($alert->resolved_at) {
                return 'This SOS has already been resolved.';
            }
            if ($resolve && ! $alert->acknowledged_at) {
                return 'Acknowledge this SOS before resolving it.';
            }
            if (! $resolve && $alert->acknowledged_at) {
                return 'A supervisor has already acknowledged this SOS.';
            }

            $action = $resolve ? 'resolved' : 'acknowledged';
            $alert->{$action.'_by'} = $request->user()->id;
            $alert->{$action.'_at'} = now();
            $alert->save();
            AuditLogger::record('sos_'.$action, "Supervisor {$action} the SOS from {$alert->guard_name}.", $alert);

            if ($userId = Guard::whereKey($alert->guard_id)->value('user_id')) {
                SystemNotification::create([
                    'user_id' => $userId,
                    'type' => 'SOS',
                    'title' => 'SOS '.$action,
                    'body' => $request->user()->name." {$action} your SOS.",
                    'href' => route('patrol.scan'),
                    'badge' => 'Emergency',
                ]);
            }

            return "SOS from {$alert->guard_name} {$action}.";
        });

        return redirect()->route('sos.index')->with('status', $message);
    }

    private function guard(Request $request): Guard
    {
        abort_unless($request->user()->role === 'guard', 403);
        $guard = $request->user()->guardProfile;
        abort_unless($guard?->status === 'active', 403);

        return $guard;
    }

    private function receipt(?SosAlert $alert, int $status = 200): JsonResponse
    {
        return response()->json(['alert' => $alert ? [
            'id' => $alert->id,
            'request_id' => $alert->request_id,
            'status' => $alert->status(),
            'received' => $alert->created_at->timezone('Asia/Manila')->format('M j, g:i A'),
            'category' => $alert->category,
            'located' => (bool) $alert->location_received_at,
            'responder' => $alert->responder?->name,
            'details_url' => route('sos.details', $alert),
        ] : null], $status)->header('Cache-Control', 'private, no-store');
    }

    private function activeAlerts(): array
    {
        return SosAlert::with('responder')->whereNull('resolved_at')
            ->orderByRaw('acknowledged_at IS NOT NULL')->oldest('id')->get()
            ->map(fn (SosAlert $alert) => [
                'id' => $alert->id,
                'name' => $alert->guard_name,
                'employee_no' => $alert->employee_no,
                'category' => $alert->category,
                'received' => $alert->created_at->timezone('Asia/Manila')->format('M j, g:i A'),
                'location_time' => $alert->location_received_at?->timezone('Asia/Manila')->format('g:i A'),
                'latitude' => $alert->latitude,
                'longitude' => $alert->longitude,
                'accuracy' => $alert->accuracy_m,
                'acknowledged' => $alert->acknowledged_at?->timezone('Asia/Manila')->format('g:i A'),
                'responder' => $alert->responder?->name,
                'action' => route($alert->acknowledged_at ? 'sos.resolve' : 'sos.acknowledge', $alert),
            ])->all();
    }
}
