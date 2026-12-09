<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\PeriodLock;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizePermission($request, 'org.view');

        $companyId = Company::current()?->id;

        return Inertia::render('organization/index', [
            'departments' => Department::query()
                ->where('company_id', $companyId)
                ->withCount('employees')
                ->with(['positions' => fn ($q) => $q->withCount('employees')->orderBy('name')])
                ->orderBy('name')
                ->get()
                ->map(fn (Department $department) => [
                    'id' => $department->id,
                    'code' => $department->code,
                    'name' => $department->name,
                    'employees_count' => $department->employees_count,
                    'positions' => $department->positions->map(fn (Position $position) => [
                        'id' => $position->id,
                        'name' => $position->name,
                        'is_active' => $position->is_active,
                        'employees_count' => $position->employees_count,
                    ]),
                ]),
            'leaveTypes' => LeaveType::query()
                ->where('company_id', $companyId)
                ->withCount('requests')
                ->orderBy('name')
                ->get()
                ->map(fn (LeaveType $type) => [
                    'id' => $type->id,
                    'name' => $type->name,
                    'requires_attachment' => $type->requires_attachment,
                    'is_paid' => $type->is_paid,
                    'color' => $type->color,
                    'is_active' => $type->is_active,
                    'requests_count' => $type->requests_count,
                ]),
            'holidays' => Holiday::query()
                ->where('company_id', $companyId)
                ->orderByDesc('date')
                ->get()
                ->map(fn (Holiday $holiday) => [
                    'id' => $holiday->id,
                    'date' => $holiday->date->toDateString(),
                    'name' => $holiday->name,
                    'is_national' => $holiday->is_national,
                ]),
            'employeesCount' => Employee::query()->where('company_id', $companyId)->where('status', 'active')->count(),
            'canManage' => $request->user()->can('org.manage'),
        ]);
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');
        $companyId = Company::current()?->id;

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('departments', 'code')->where('company_id', $companyId)],
            'name' => ['required', 'string', 'max:120'],
        ]);

        $department = Department::query()->create(['company_id' => $companyId, ...$data]);
        AuditLog::record('organization.department_created', $department, [], $data);

        return back()->with('success', 'Departemen ditambahkan.');
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');
        $companyId = Company::current()?->id;

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('departments', 'code')->where('company_id', $companyId)->ignore($department->id)],
            'name' => ['required', 'string', 'max:120'],
        ]);

        $before = $department->only(['code', 'name']);
        $department->update($data);
        AuditLog::record('organization.department_updated', $department, $before, $data);

        return back()->with('success', 'Departemen diperbarui.');
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');

        if ($department->employees()->exists()) {
            return back()->with('error', 'Departemen masih memiliki karyawan. Pindahkan karyawan terlebih dahulu.');
        }

        $department->delete();
        AuditLog::record('organization.department_deleted', $department, $department->only(['code', 'name']), []);

        return back()->with('success', 'Departemen dihapus.');
    }

    public function storePosition(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');
        $companyId = Company::current()?->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $position = Position::query()->create([
            'company_id' => $companyId,
            'name' => $data['name'],
            'department_id' => $data['department_id'] ?? null,
            'is_active' => true,
        ]);
        AuditLog::record('organization.position_created', $position, [], $data);

        return back()->with('success', 'Jabatan ditambahkan.');
    }

    public function updatePosition(Request $request, Position $position): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'is_active' => ['boolean'],
        ]);

        $before = $position->only(['name', 'department_id', 'is_active']);
        $position->update($data);
        AuditLog::record('organization.position_updated', $position, $before, $data);

        return back()->with('success', 'Jabatan diperbarui.');
    }

    public function destroyPosition(Request $request, Position $position): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');

        if ($position->employees()->exists()) {
            return back()->with('error', 'Jabatan masih dipakai karyawan.');
        }

        $position->delete();
        AuditLog::record('organization.position_deleted', $position, $position->only(['name']), []);

        return back()->with('success', 'Jabatan dihapus.');
    }

    public function storeLeaveType(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');
        $companyId = Company::current()?->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'requires_attachment' => ['boolean'],
            'is_paid' => ['boolean'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);

        $type = LeaveType::query()->create([
            'company_id' => $companyId,
            'name' => $data['name'],
            'requires_attachment' => (bool) ($data['requires_attachment'] ?? false),
            'is_paid' => (bool) ($data['is_paid'] ?? true),
            'color' => $data['color'] ?? '#64748b',
            'is_active' => true,
        ]);
        AuditLog::record('organization.leave_type_created', $type, [], $type->only(['name', 'is_paid']));

        return back()->with('success', 'Jenis cuti ditambahkan.');
    }

    public function updateLeaveType(Request $request, LeaveType $leaveType): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'requires_attachment' => ['boolean'],
            'is_paid' => ['boolean'],
            'color' => ['nullable', 'string', 'max:16'],
            'is_active' => ['boolean'],
        ]);

        $before = $leaveType->only(['name', 'requires_attachment', 'is_paid', 'is_active']);
        $leaveType->update([
            'name' => $data['name'],
            'requires_attachment' => (bool) ($data['requires_attachment'] ?? false),
            'is_paid' => (bool) ($data['is_paid'] ?? true),
            'color' => $data['color'] ?? $leaveType->color,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        AuditLog::record('organization.leave_type_updated', $leaveType, $before, $leaveType->only(array_keys($before)));

        return back()->with('success', 'Jenis cuti diperbarui.');
    }

    public function destroyLeaveType(Request $request, LeaveType $leaveType): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');

        if ($leaveType->requests()->exists()) {
            return back()->with('error', 'Jenis cuti sudah dipakai pengajuan. Nonaktifkan saja.');
        }

        $leaveType->delete();
        AuditLog::record('organization.leave_type_deleted', $leaveType, $leaveType->only(['name']), []);

        return back()->with('success', 'Jenis cuti dihapus.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');
        $companyId = Company::current()?->id;

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->where('company_id', $companyId)],
            'name' => ['required', 'string', 'max:120'],
            'is_national' => ['boolean'],
        ]);

        if (PeriodLock::isDateLocked($data['date'])) {
            return back()->withErrors(['date' => 'Periode ini sudah dikunci. Hari libur tidak dapat diubah.']);
        }

        $holiday = Holiday::query()->create([
            'company_id' => $companyId,
            'date' => $data['date'],
            'name' => $data['name'],
            'is_national' => (bool) ($data['is_national'] ?? true),
        ]);
        AuditLog::record('organization.holiday_created', $holiday, [], $holiday->only(['date', 'name']));

        return back()->with('success', 'Hari libur ditambahkan.');
    }

    public function destroyHoliday(Request $request, Holiday $holiday): RedirectResponse
    {
        $this->authorizePermission($request, 'org.manage');

        if (PeriodLock::isDateLocked($holiday->date->toDateString())) {
            return back()->with('error', 'Periode ini sudah dikunci. Hari libur tidak dapat dihapus.');
        }

        $holiday->delete();
        AuditLog::record('organization.holiday_deleted', $holiday, $holiday->only(['date', 'name']), []);

        return back()->with('success', 'Hari libur dihapus.');
    }

    private function authorizePermission(Request $request, string $permission): void
    {
        abort_unless($request->user()->can($permission), 403);
    }
}
