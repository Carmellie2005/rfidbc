<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Guard;
use App\Models\User;
use App\Rules\UsernameOrEmail;
use App\Support\AuditLogger;
use App\Support\DutyRoster;
use App\Support\PatrolChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class GuardController extends Controller
{
    private const DEFAULT_SHIFT = 'Night Shift';

    public function index(): View
    {
        $dutyDate = now(config('duty_roster.timezone', config('app.timezone')));
        $rotationGuardCodes = collect(config('duty_roster.rotation_guards', []))
            ->map(fn (string $employeeNo) => DutyRoster::normalizeEmployeeNo($employeeNo))
            ->all();
        $dutyAssignments = collect(DutyRoster::assignedCodes($dutyDate))
            ->mapWithKeys(function (string $employeeNo) use ($rotationGuardCodes): array {
                $normalizedEmployeeNo = DutyRoster::normalizeEmployeeNo($employeeNo);

                return [$normalizedEmployeeNo => [
                    'on_duty' => true,
                    'label' => 'On duty today',
                    'schedule' => in_array($normalizedEmployeeNo, $rotationGuardCodes, true)
                        ? '24-hour duty'
                        : 'Evening duty',
                ]];
            })
            ->all();

        return view('system.guards.index', [
            'guards' => Guard::with('user')
                ->where('employee_no', '!=', 'UNKNOWN')
                ->latest()
                ->paginate(10),
            'dutyAssignments' => $dutyAssignments,
            'newGuard' => new Guard([
                'shift' => self::DEFAULT_SHIFT,
                'status' => 'active',
            ]),
        ]);
    }

    public function records(Guard $guard): JsonResponse
    {
        abort_if($guard->employee_no === 'UNKNOWN', 404);

        $guard->loadMissing('user');

        $patrolLogs = $guard->patrolLogs()
            ->with([
                'checkpoint:id,code,name,location',
                'checklistResponse:id,patrol_log_id',
                'incidentReport:id,patrol_log_id,title,status,priority',
            ])
            ->latest('scanned_at')
            ->paginate(6, ['*'], 'patrol_page');

        $incidents = $guard->incidentReports()
            ->with('checkpoint:id,code,name,location')
            ->latest('reported_at')
            ->latest()
            ->limit(5)
            ->get();

        return response()->json([
            'guard' => [
                'id' => $guard->id,
                'name' => $guard->name,
                'employee_no' => $guard->employee_no,
                'email' => $guard->email,
                'phone' => $guard->phone,
                'username' => $guard->user?->username,
                'role' => $guard->user?->role,
                'rfid_uid' => $guard->rfid_uid,
                'shift' => $guard->shift,
                'status' => $guard->status,
                'status_label' => $this->labelFor($guard->status),
                'notes' => $guard->notes,
            ],
            'stats' => [
                'total_scans' => $guard->patrolLogs()->count(),
                'completed_patrols' => $guard->patrolLogs()->where('status', 'completed')->count(),
                'suspicious_patrols' => $guard->patrolLogs()->where('status', 'suspicious')->count(),
                'incident_reports' => $guard->incidentReports()->count(),
            ],
            'patrol_logs' => $patrolLogs->getCollection()->map(fn ($log) => [
                'id' => $log->id,
                'scanned_at' => $this->formatDate($log->scanned_at),
                'checkpoint' => $log->checkpoint?->name ?? $log->checkpoint_code ?? 'Unknown checkpoint',
                'checkpoint_code' => $log->checkpoint?->code ?? $log->checkpoint_code,
                'rfid_status' => $log->rfid_status,
                'rfid_status_label' => $this->labelFor($log->rfid_status),
                'status' => $log->status,
                'status_label' => $this->labelFor($log->status),
                'incident_title' => $log->incidentReport?->title,
                'incident_status' => $log->incidentReport?->status,
            ]),
            'patrol_pagination' => [
                'current_page' => $patrolLogs->currentPage(),
                'last_page' => $patrolLogs->lastPage(),
                'per_page' => $patrolLogs->perPage(),
                'total' => $patrolLogs->total(),
                'from' => $patrolLogs->firstItem(),
                'to' => $patrolLogs->lastItem(),
                'has_more_pages' => $patrolLogs->hasMorePages(),
                'on_first_page' => $patrolLogs->onFirstPage(),
            ],
            'incidents' => $incidents->map(fn ($incident) => [
                'id' => $incident->id,
                'title' => $incident->title,
                'type' => $incident->incident_type ?? $incident->category,
                'priority' => $incident->priority ?? $incident->severity,
                'priority_label' => PatrolChecklist::priorityLabel($incident->priority ?? $incident->severity),
                'status' => $incident->status,
                'status_label' => $this->labelFor($incident->status),
                'checkpoint' => $incident->checkpoint?->name ?? 'Unknown checkpoint',
                'reported_at' => $this->formatDate($incident->reported_at ?? $incident->created_at),
            ]),
        ]);
    }

    public function create(): View
    {
        return view('system.guards.form', [
            'guard' => new Guard([
                'shift' => self::DEFAULT_SHIFT,
                'status' => 'active',
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedData($request);
        $guard = null;

        DB::transaction(function () use ($validated, &$guard) {
            $user = $this->saveGuardAccount(null, $validated['guard'], $validated['account']);
            $guardData = $validated['guard'];
            $guardData['user_id'] = $user->id;

            $guard = Guard::create($guardData);
        });

        AuditLogger::record('guard_created', 'Guard profile and login account created.', $guard, [
            'employee_no' => $guard?->employee_no,
            'rfid_uid' => $guard?->rfid_uid,
            'status' => $guard?->status,
        ]);

        return redirect()->route('guards.index')->with('status', 'Guard profile and login account created.');
    }

    public function edit(Guard $guard): View
    {
        $guard->loadMissing('user');

        return view('system.guards.form', compact('guard'));
    }

    public function update(Request $request, Guard $guard): RedirectResponse
    {
        $validated = $this->validatedData($request, $guard);
        $before = $guard->only(['employee_no', 'name', 'email', 'phone', 'rfid_uid', 'shift', 'status']);

        DB::transaction(function () use ($guard, $validated) {
            $guard->loadMissing('user');

            $user = $this->saveGuardAccount($guard->user, $validated['guard'], $validated['account']);
            $guardData = $validated['guard'];
            $guardData['user_id'] = $user->id;

            $guard->update($guardData);
        });

        AuditLogger::record('guard_updated', 'Guard profile and login account updated.', $guard, [
            'before' => $before,
            'after' => $guard->fresh()?->only(['employee_no', 'name', 'email', 'phone', 'rfid_uid', 'shift', 'status']),
        ]);

        return redirect()->route('guards.index')->with('status', 'Guard profile and login account updated.');
    }

    public function resetPassword(Request $request, Guard $guard): RedirectResponse
    {
        abort_if($guard->employee_no === 'UNKNOWN', 404);

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        DB::transaction(function () use ($guard, $data) {
            $guard->loadMissing('user');

            $username = Str::lower(trim($guard->employee_no));
            $user = $guard->user ?? new User();

            $user->forceFill([
                'name' => $guard->name,
                'username' => $username,
                'email' => $this->accountEmail($guard->email, $username),
                'role' => 'guard',
                'password' => Hash::make($data['password']),
                'must_change_password' => true,
                'guard_tutorial_completed_at' => null,
            ]);

            $user->save();

            if (! $guard->user_id) {
                $guard->forceFill(['user_id' => $user->id])->save();
            }
        });

        AuditLogger::record('guard_password_reset', 'Guard temporary password reset by supervisor.', $guard, [
            'employee_no' => $guard->employee_no,
            'guard_name' => $guard->name,
        ]);

        return redirect()
            ->route('guards.index')
            ->with('status', "Temporary password assigned to {$guard->name}. The guard must change it after login.");
    }

    public function destroy(Guard $guard): RedirectResponse
    {
        AuditLogger::record('guard_deleted', 'Guard profile and login account removed.', $guard, [
            'employee_no' => $guard->employee_no,
            'rfid_uid' => $guard->rfid_uid,
            'status' => $guard->status,
        ]);

        DB::transaction(function () use ($guard) {
            $guard->loadMissing('user');
            $user = $guard->user;

            $guard->delete();

            if ($user && $user->role === 'guard') {
                $user->delete();
            }
        });

        return redirect()->route('guards.index')->with('status', 'Guard profile and login account removed.');
    }

    private function validatedData(Request $request, ?Guard $guard = null): array
    {
        $guardId = $guard?->id;
        $userId = $guard?->user_id;
        $passwordRules = $guard?->user_id
            ? ['nullable', 'confirmed', Password::min(8)]
            : ['required', 'confirmed', Password::min(8)];
        $employeeNoRules = ['required', 'string', 'max:50', 'regex:/^[A-Z0-9._-]+$/i', Rule::unique('guards', 'employee_no')->ignore($guardId)];

        if ($request->filled('rfid_uid')) {
            $request->merge([
                'rfid_uid' => strtoupper(trim((string) $request->input('rfid_uid'))),
            ]);
        }

        if ($request->filled('employee_no')) {
            $employeeNo = strtoupper(trim((string) $request->input('employee_no')));

            $request->merge([
                'employee_no' => $employeeNo,
                'username' => Str::lower($employeeNo),
            ]);
        }

        if (! $guard?->exists) {
            $employeeNoRules[] = 'regex:/^BCP-[A-Z0-9]+$/i';
        }

        $data = $request->validate([
            'employee_no' => $employeeNoRules,
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'rfid_uid' => ['required', 'string', 'max:100', Rule::unique('guards', 'rfid_uid')->ignore($guardId)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'username' => ['required', 'string', 'max:255', new UsernameOrEmail, Rule::unique('users', 'username')->ignore($userId), Rule::unique('users', 'email')->ignore($userId)],
            'password' => $passwordRules,
        ], [
            'employee_no.regex' => $guard?->exists
                ? 'The guard number may only contain letters, numbers, dots, underscores, and dashes.'
                : 'Use the BCP guard number format, for example BCP-001.',
            'rfid_uid.unique' => 'This RFID card is already assigned to another guard. Please use another card or update the existing guard profile.',
        ]);

        $username = Str::lower(trim($data['employee_no']));

        $guardData = collect($data)->only([
            'employee_no',
            'name',
            'email',
            'rfid_uid',
            'status',
            'notes',
        ])->all();

        $guardData['email'] = filled($guardData['email'] ?? null) ? Str::lower(trim($guardData['email'])) : null;
        $guardData['rfid_uid'] = strtoupper(trim($guardData['rfid_uid']));
        $guardData['shift'] = self::DEFAULT_SHIFT;

        return [
            'guard' => $guardData,
            'account' => [
                'username' => $username,
                'email' => $this->accountEmail($guardData['email'], $username),
                'password' => $data['password'] ?? null,
            ],
        ];
    }

    private function saveGuardAccount(?User $user, array $guardData, array $accountData): User
    {
        $user ??= new User();

        $user->forceFill([
            'name' => $guardData['name'],
            'username' => $accountData['username'],
            'email' => $accountData['email'],
            'role' => 'guard',
        ]);

        if (filled($accountData['password'])) {
            $user->password = Hash::make($accountData['password']);
            $user->must_change_password = true;
            $user->guard_tutorial_completed_at = null;
        }

        $user->save();

        return $user;
    }

    private function accountEmail(?string $email, string $username): string
    {
        if (filled($email)) {
            return $email;
        }

        return "{$username}@guards.campusrfid.local";
    }

    private function labelFor(?string $value): string
    {
        if ($value === 'expired') {
            return 'Replaced Scan';
        }

        return Str::of($value ?: 'unknown')
            ->replace('_', ' ')
            ->title()
            ->toString();
    }

    private function formatDate($date): ?string
    {
        return $date?->timezone(config('app.timezone'))->format('M d, Y h:i A');
    }
}
