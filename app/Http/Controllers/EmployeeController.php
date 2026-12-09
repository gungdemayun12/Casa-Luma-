<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDay;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Schedule;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Time\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Employee::class);

        $user = $request->user();

        // A self-only employee has no directory: their record lives on the
        // personal dashboard/profile, so the directory list is a 403 dead end.
        if (! $user->can('employee.view.any') && ! $user->can('employee.view.team')) {
            abort(403, 'Direktori karyawan hanya tersedia untuk peran dengan akses tim atau perusahaan.');
        }
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'department' => $request->query('department'),
            'status' => (string) $request->query('status', 'active'),
        ];

        $employees = Employee::query()
            ->with(['department:id,name', 'position:id,name', 'workLocation:id,name', 'manager:id,name', 'user:id,email,is_active'])
            ->visibleTo($user)
            ->when($filters['search'] !== '', function ($query) use ($filters) {
                $term = '%'.$filters['search'].'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('employee_code', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->when($filters['department'], fn ($q, $department) => $q->where('department_id', $department))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('status', '!=', 'active'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Employee $employee) => $this->summary($employee));

        return Inertia::render('employees/index', [
            'employees' => $employees,
            'filters' => $filters,
            'departments' => $this->departmentOptions(),
            'canManage' => $user->can('employee.manage'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Employee::class);

        return Inertia::render('employees/create', [
            'options' => $this->formOptions(),
            'suggestedCode' => $this->nextCode(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Employee::class);

        $company = Company::current();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'employee_code' => ['required', 'string', 'max:32', Rule::unique('employees', 'employee_code')->where('company_id', $company?->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'join_date' => ['required', 'date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'work_location_id' => ['nullable', 'integer', 'exists:work_locations,id'],
            'manager_id' => ['nullable', 'integer', 'exists:employees,id'],
            // Creating an account is limited to non-administrative roles. Granting
            // manager/admin authority needs a separate, audited role assignment.
            'role' => ['required', Rule::in(['employee'])],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
        ]);

        $temporaryPassword = Str::password(14, symbols: false);

        DB::transaction(function () use ($data, $company, $temporaryPassword) {
            $user = User::query()->create([
                'company_id' => $company?->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $temporaryPassword,
                'is_active' => true,
                'email_verified_at' => now('UTC'),
            ]);
            $user->assignRole($data['role']);

            $employee = Employee::query()->create([
                'company_id' => $company?->id,
                'user_id' => $user->id,
                'department_id' => $data['department_id'] ?? null,
                'position_id' => $data['position_id'] ?? null,
                'work_location_id' => $data['work_location_id'] ?? null,
                'manager_id' => $data['manager_id'] ?? null,
                'employee_code' => $data['employee_code'],
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'join_date' => $data['join_date'],
                'status' => 'active',
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
            ]);

            AuditLog::record('employee.created', $employee, [], [
                'employee_code' => $employee->employee_code,
                'name' => $employee->name,
                'role' => $data['role'],
            ]);
        });

        return redirect()->route('employees.index')->with(
            'success',
            "Karyawan {$data['name']} dibuat. Kata sandi sementara: {$temporaryPassword} (tampilkan sekali, minta karyawan menggantinya).",
        );
    }

    public function show(Request $request, Employee $employee): Response
    {
        $this->authorize('view', $employee);

        $user = $request->user();
        $employee->load(['department', 'position', 'workLocation', 'manager', 'user:id,email,is_active,last_login_at']);

        $canManage = $user->can('update', $employee);
        $canViewBank = $user->can('viewBankAccount', $employee);

        $days = AttendanceDay::query()
            ->with('schedule.shift:id,name,start_time,end_time,color')
            ->where('employee_id', $employee->id)
            ->orderByDesc('work_date')
            ->limit(30)
            ->get()
            ->map(fn (AttendanceDay $day) => [
                'id' => $day->id,
                'work_date' => $day->work_date->toDateString(),
                'status' => $day->status?->value,
                'first_in_at' => $day->first_in_at?->toIso8601String(),
                'last_out_at' => $day->last_out_at?->toIso8601String(),
                'late_minutes' => $day->late_minutes,
                'worked_minutes' => $day->worked_minutes,
                'trust_level' => $day->trust_level?->value,
                'shift' => $day->schedule?->shift?->only(['id', 'name', 'start_time', 'end_time', 'color']),
            ]);

        $salary = null;
        if ($user->can('payroll.view') || $user->can('payroll.manage')) {
            $current = $employee->currentSalary();
            $salary = [
                'base_salary' => $current?->base_salary ?? 0,
                'fixed_allowance' => $current?->fixed_allowance ?? 0,
                'effective_from' => $current?->effective_from?->toDateString(),
            ];
        }

        $devices = $user->can('device.view')
            ? $employee->devices()
                ->orderByDesc('last_seen_at')
                ->get(['id', 'name', 'platform', 'last_seen_at', 'revoked_at'])
                ->map(fn (Device $device) => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'platform' => $device->platform,
                    'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                    'revoked_at' => $device->revoked_at?->toIso8601String(),
                ])
            : [];

        $upcomingSchedules = Schedule::query()
            ->with(['shift:id,name,start_time,end_time,color', 'workLocation:id,name'])
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', CompanyTime::today()->toDateString())
            ->orderBy('work_date')
            ->limit(7)
            ->get()
            ->map(fn (Schedule $schedule) => [
                'id' => $schedule->id,
                'work_date' => $schedule->work_date->toDateString(),
                'status' => $schedule->status,
                'shift' => $schedule->shift?->only(['id', 'name', 'start_time', 'end_time', 'color']),
                'location' => $schedule->workLocation?->only(['id', 'name']),
            ]);

        return Inertia::render('employees/show', [
            'employee' => array_merge($this->summary($employee), [
                'email' => $employee->email,
                'phone' => $employee->phone,
                'join_date' => $employee->join_date?->toDateString(),
                // Bank details are payroll data: only payroll-authorized staff or
                // the owner receive them.
                'bank_name' => $canViewBank ? $employee->bank_name : null,
                'bank_account_number' => $canViewBank ? $employee->bank_account_number : null,
                'address' => null,
                'user' => $employee->user?->only(['id', 'email', 'is_active', 'last_login_at']),
            ]),
            'days' => $days,
            'devices' => $devices,
            'upcomingSchedules' => $upcomingSchedules,
            'salary' => $salary,
            'canManage' => $canManage,
            'canViewBank' => $canViewBank,
            'canManageSalary' => $user->can('payroll.manage'),
            'canRevokeDevice' => $user->can('device.revoke'),
        ]);
    }

    public function edit(Employee $employee): Response
    {
        $this->authorize('update', $employee);

        $user = request()->user();
        $employee->load(['user.roles']);

        return Inertia::render('employees/edit', [
            'employee' => array_merge($this->summary($employee), [
                'email' => $employee->email,
                'phone' => $employee->phone,
                'join_date' => $employee->join_date?->toDateString(),
                'bank_name' => $employee->bank_name,
                'bank_account_number' => $employee->bank_account_number,
                'role' => $employee->user?->getRoleNames()->first() ?? 'employee',
                'user_active' => (bool) $employee->user?->is_active,
            ]),
            'options' => $this->formOptions($employee->id),
            'can' => [
                'assignRole' => $user->can('assignRole', $employee),
                'manageAccount' => $user->can('manageAccount', $employee),
                'managePayrollFields' => $user->can('managePayrollFields', Employee::class),
            ],
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);

        $user = $request->user();
        $canAssignRole = $user->can('assignRole', $employee);
        $canManageAccount = $user->can('manageAccount', $employee);
        $canManagePayrollFields = $user->can('managePayrollFields', Employee::class);

        $company = Company::current();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($employee->user_id)],
            'employee_code' => ['required', 'string', 'max:32', Rule::unique('employees', 'employee_code')->where('company_id', $company?->id)->ignore($employee->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'join_date' => ['required', 'date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'position_id' => ['nullable', 'integer', 'exists:positions,id'],
            'work_location_id' => ['nullable', 'integer', 'exists:work_locations,id'],
            'manager_id' => ['nullable', 'integer', 'exists:employees,id', Rule::notIn([$employee->id])],
            'role' => [$canAssignRole ? 'required' : 'nullable', Rule::in(['employee', 'manager'])],
            'status' => ['required', Rule::in(['active', 'inactive', 'resigned'])],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'user_active' => ['boolean'],
        ]);

        // Role assignment and account activation are separate authorities from
        // editing an employee record; silently ignoring them is safer than
        // letting an employee manager grant a role or re-enable an account.
        abort_if(! $canAssignRole && isset($data['role']) && $data['role'] !== ($employee->user?->getRoleNames()->first() ?? 'employee'), 403);
        abort_if(! $canManageAccount && array_key_exists('user_active', $data) && (bool) $data['user_active'] !== (bool) $employee->user?->is_active, 403);

        $before = $employee->only(['name', 'email', 'department_id', 'position_id', 'manager_id', 'status']);
        $beforeRole = $employee->user?->getRoleNames()->first();
        $beforeActive = $employee->user?->is_active;

        DB::transaction(function () use ($data, $employee, $canManagePayrollFields) {
            $attributes = [
                'name' => $data['name'],
                'email' => $data['email'],
                'employee_code' => $data['employee_code'],
                'phone' => $data['phone'] ?? null,
                'join_date' => $data['join_date'],
                'department_id' => $data['department_id'] ?? null,
                'position_id' => $data['position_id'] ?? null,
                'work_location_id' => $data['work_location_id'] ?? null,
                'manager_id' => $data['manager_id'] ?? null,
                'status' => $data['status'],
            ];

            // Payroll-owned columns keep their stored value unless the actor
            // holds payroll.manage.
            if ($canManagePayrollFields) {
                $attributes['bank_name'] = $data['bank_name'] ?? null;
                $attributes['bank_account_number'] = $data['bank_account_number'] ?? null;
            }

            $employee->update($attributes);

            if ($employee->user) {
                $userAttributes = [
                    'name' => $data['name'],
                    'email' => $data['email'],
                ];

                if (array_key_exists('user_active', $data)) {
                    $userAttributes['is_active'] = (bool) $data['user_active'];
                }

                $employee->user->update($userAttributes);

                if (isset($data['role'])) {
                    $employee->user->syncRoles([$data['role']]);
                }
            }
        });

        $fresh = $employee->fresh();
        AuditLog::record('employee.updated', $fresh, [
            ...$before,
            'role' => $beforeRole,
            'user_active' => $beforeActive,
        ], [
            ...$fresh->only(array_keys($before)),
            'role' => $fresh->user?->getRoleNames()->first(),
            'user_active' => $fresh->user?->is_active,
        ]);

        return redirect()->route('employees.show', $employee)->with('success', 'Data karyawan diperbarui.');
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);

        if ($employee->id === auth()->user()?->employee?->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        DB::transaction(function () use ($employee) {
            $employee->update(['status' => 'inactive']);
            $employee->user?->update(['is_active' => false]);
            $employee->devices()->whereNull('revoked_at')->update(['revoked_at' => now('UTC')]);
        });

        AuditLog::record('employee.deactivated', $employee, ['status' => 'active'], ['status' => 'inactive']);

        return redirect()->route('employees.index')->with('success', 'Karyawan dinonaktifkan. Riwayat absensi tetap tersimpan.');
    }

    private function summary(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'join_date' => $employee->join_date?->toDateString(),
            'status' => $employee->status,
            'department' => $employee->department?->only(['id', 'name']),
            'position' => $employee->position?->only(['id', 'name']),
            'work_location' => $employee->workLocation?->only(['id', 'name']),
            'manager' => $employee->manager?->only(['id', 'name']),
            'user' => $employee->user?->only(['id', 'email', 'is_active']),
        ];
    }

    private function departmentOptions(): array
    {
        return Department::query()->orderBy('name')->get(['id', 'name'])->toArray();
    }

    private function formOptions(?int $ignoreEmployeeId = null): array
    {
        return [
            'departments' => Department::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'positions' => Position::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department_id'])->toArray(),
            'locations' => WorkLocation::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->toArray(),
            'managers' => Employee::query()
                ->where('status', 'active')
                ->when($ignoreEmployeeId, fn ($q) => $q->where('id', '!=', $ignoreEmployeeId))
                ->orderBy('name')
                ->get(['id', 'name', 'employee_code'])
                ->toArray(),
        ];
    }

    private function nextCode(): string
    {
        $companyId = Company::current()?->id;

        return 'EMP-'.str_pad((string) (Employee::query()->where('company_id', $companyId)->count() + 1), 4, '0', STR_PAD_LEFT);
    }
}
