<?php

namespace Database\Seeders;

use App\Actions\Attendance\CalculateDailyAttendance;
use App\Actions\Attendance\EvaluateGeofence;
use App\Actions\Payroll\GeneratePayrollRun;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\DayType;
use App\Enums\RequestStatus;
use App\Enums\TrustLevel;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LocationProofToken;
use App\Models\NotificationPreference;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\PeriodLock;
use App\Models\Position;
use App\Models\Schedule;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use App\Models\WorkLocation;
use App\Support\Time\CompanyTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    private FakeName $names;

    public function run(): void
    {
        $this->names = new FakeName();

        DB::transaction(function () {
            $company = $this->company();
            $departments = $this->departments($company);
            $positions = $this->positions($company, $departments);
            $locations = $this->locations($company);
            $shifts = $this->shifts($company);
            $leaveTypes = $this->leaveTypes($company);
            $this->holidays($company);

            $employees = $this->employees($company, $departments, $positions, $locations);
            $this->salaries($employees);
            $this->devices($employees);
            $this->preferences($employees);
            $this->leaves($employees, $leaveTypes);
            $this->schedules($employees, $shifts, $locations);
            $this->attendance($employees, $locations);
            $this->corrections($employees);
            $this->overtime($employees);
            $this->shiftSwaps($employees);
            $this->locationsTokens($locations);
            $this->periodLocks($company);
            $this->payroll($company);
            $this->auditTrail($company);
        });
    }

    private function company(): Company
    {
        return Company::query()->create([
            'name' => 'Hadir Nusantara',
            'address' => 'Jl. Danau Buyan No. 12, Sanur, Denpasar, Bali',
            'timezone' => 'Asia/Makassar',
        ]);
    }

    private function departments(Company $company): array
    {
        $rows = [
            ['OPS', 'Operasional'],
            ['FIN', 'Keuangan'],
            ['HRD', 'Sumber Daya Manusia'],
            ['TEC', 'Teknologi'],
            ['SLS', 'Penjualan'],
        ];

        $result = [];
        foreach ($rows as [$code, $name]) {
            $result[$code] = Department::query()->create([
                'company_id' => $company->id,
                'code' => $code,
                'name' => $name,
            ]);
        }

        return $result;
    }

    private function positions(Company $company, array $departments): array
    {
        $rows = [
            ['Staff Operasional', 'OPS'],
            ['Supervisor Operasional', 'OPS'],
            ['Staf Keuangan', 'FIN'],
            ['Akuntan', 'FIN'],
            ['Staf HR', 'HRD'],
            ['HR Manager', 'HRD'],
            ['Software Engineer', 'TEC'],
            ['Engineering Manager', 'TEC'],
            ['QA Engineer', 'TEC'],
            ['Account Executive', 'SLS'],
            ['Sales Manager', 'SLS'],
            ['Admin Umum', 'OPS'],
        ];

        $result = [];
        foreach ($rows as [$name, $deptCode]) {
            $result[] = Position::query()->create([
                'company_id' => $company->id,
                'department_id' => $departments[$deptCode]->id,
                'name' => $name,
            ]);
        }

        return $result;
    }

    private function locations(Company $company): array
    {
        return [
            'pusat' => WorkLocation::query()->create([
                'company_id' => $company->id,
                'name' => 'Kantor Pusat Sanur',
                'address' => 'Jl. Danau Buyan No. 12, Sanur',
                'latitude' => -8.6704580,
                'longitude' => 115.2126290,
                'radius_m' => 100,
                'mode' => 'gps_and_qr',
                'wifi_ssid' => 'Hadir-Office',
                'is_active' => true,
            ]),
            'gudang' => WorkLocation::query()->create([
                'company_id' => $company->id,
                'name' => 'Gudang Denpasar',
                'address' => 'Jl. Cargo Permai No. 8, Denpasar',
                'latitude' => -8.6512000,
                'longitude' => 115.2169000,
                'radius_m' => 300,
                'mode' => 'gps_only',
                'is_active' => true,
            ]),
            'cabang' => WorkLocation::query()->create([
                'company_id' => $company->id,
                'name' => 'Cabang Kuta',
                'address' => 'Jl. Raya Kuta No. 55, Kuta',
                'latitude' => -8.7201000,
                'longitude' => 115.1686000,
                'radius_m' => 75,
                'mode' => 'gps_qr_and_wifi',
                'wifi_ssid' => 'Hadir-Kuta',
                'is_active' => true,
            ]),
        ];
    }

    private function shifts(Company $company): array
    {
        $rows = [
            ['Pagi', '08:00:00', '17:00:00', 60, '#2563eb'],
            ['Siang', '14:00:00', '22:00:00', 45, '#0f766e'],
            ['Malam', '23:00:00', '07:00:00', 60, '#4338ca'],
            ['Pagi Pendek', '07:00:00', '15:00:00', 30, '#b45309'],
            ['Gudang Pagi', '06:00:00', '14:00:00', 30, '#0e7490'],
            ['Gudang Sore', '14:00:00', '22:00:00', 30, '#7c3aed'],
        ];

        $result = [];
        foreach ($rows as [$name, $start, $end, $break, $color]) {
            $result[$name] = Shift::query()->create([
                'company_id' => $company->id,
                'name' => $name,
                'start_time' => $start,
                'end_time' => $end,
                'crosses_midnight' => Shift::detectCrossesMidnight($start, $end),
                'break_minutes' => $break,
                'late_tolerance_minutes' => 10,
                'early_leave_tolerance_minutes' => 5,
                'overtime_tolerance_minutes' => 0,
                'color' => $color,
                'is_active' => true,
            ]);
        }

        return $result;
    }

    private function leaveTypes(Company $company): array
    {
        return [
            'annual' => LeaveType::query()->create([
                'company_id' => $company->id, 'name' => 'Cuti tahunan',
                'requires_attachment' => false, 'is_paid' => true, 'color' => '#2563eb',
            ]),
            'sick' => LeaveType::query()->create([
                'company_id' => $company->id, 'name' => 'Sakit',
                'requires_attachment' => true, 'is_paid' => true, 'color' => '#b45309',
            ]),
            'unpaid' => LeaveType::query()->create([
                'company_id' => $company->id, 'name' => 'Izin tidak berbayar',
                'requires_attachment' => false, 'is_paid' => false, 'color' => '#64748b',
            ]),
            'maternity' => LeaveType::query()->create([
                'company_id' => $company->id, 'name' => 'Cuti melahirkan',
                'requires_attachment' => true, 'is_paid' => true, 'color' => '#be185d',
            ]),
        ];
    }

    private function holidays(Company $company): void
    {
        $year = (int) date('Y');
        $rows = [
            [$year.'-01-01', 'Tahun Baru', true],
            [$year.'-02-17', 'Hari Raya Nyepi', true],
            [$year.'-03-20', 'Hari Raya Idul Fitri', true],
            [$year.'-03-21', 'Cuti Bersama Idul Fitri', true],
            [$year.'-04-18', 'Wafat Isa Al Masih', true],
            [$year.'-05-01', 'Hari Buruh Internasional', true],
            [$year.'-05-12', 'Hari Raya Waisak', true],
            [$year.'-06-01', 'Hari Lahir Pancasila', true],
            [$year.'-06-27', 'Hari Raya Idul Adha', true],
            [$year.'-08-17', 'Hari Kemerdekaan RI', true],
            [$year.'-12-25', 'Hari Raya Natal', true],
            [$year.'-12-24', 'Cuti Bersama Natal', false],
        ];

        foreach ($rows as [$date, $name, $national]) {
            Holiday::query()->create([
                'company_id' => $company->id,
                'date' => $date,
                'name' => $name,
                'is_national' => $national,
            ]);
        }
    }

    private function employees(Company $company, array $departments, array $positions, array $locations): array
    {
        $password = password_hash('Password123!', PASSWORD_BCRYPT, ['cost' => 4]);
        $employees = [];

        $demo = [
            ['superadmin@hadir.test', 'Super Admin', 'TEC', 'Engineering Manager', 'pusat', null],
            ['hr@hadir.test', 'Rina Kartika', 'HRD', 'HR Manager', 'pusat', null],
            ['manager@hadir.test', 'Budi Santoso', 'TEC', 'Engineering Manager', 'pusat', null],
            ['employee@hadir.test', 'Ayu Lestari', 'TEC', 'Software Engineer', 'pusat', null],
            ['auditor@hadir.test', 'Dewi Auditor', 'FIN', 'Akuntan', 'pusat', null],
        ];

        $usedEmails = [];
        foreach ($demo as $index => [$email, $name, $deptCode, $positionName, $locationKey, $managerId]) {
            $role = match ($index) {
                0 => 'super_admin',
                1 => 'hr_admin',
                2 => 'manager',
                3 => 'employee',
                default => 'auditor',
            };

            $user = User::query()->create([
                'company_id' => $company->id,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now('UTC'),
                'is_active' => true,
                'is_super_admin' => $role === 'super_admin',
            ]);
            $user->assignRole($role);

            $position = collect($positions)->firstWhere('name', $positionName);

            $employee = Employee::query()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'department_id' => $departments[$deptCode]->id,
                'position_id' => $position?->id,
                'work_location_id' => $locations[$locationKey]->id,
                'manager_id' => $managerId,
                'employee_code' => 'EMP-'.str_pad((string) (count($employees) + 1), 4, '0', STR_PAD_LEFT),
                'name' => $name,
                'email' => $email,
                'phone' => '0812'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                'join_date' => now()->subYears(random_int(1, 5))->startOfMonth()->toDateString(),
                'status' => 'active',
                'bank_name' => 'Bank Mandiri',
                'bank_account_number' => '13700'.random_int(100000, 999999),
            ]);

            $employees[] = $employee;
            $usedEmails[$email] = true;
        }

        $deptManagers = [];
        foreach ($departments as $code => $department) {
            $managerPosition = collect($positions)->first(fn (Position $position) => $position->department_id === $department->id && str_contains($position->name, 'Manager'))
                ?? collect($positions)->first(fn (Position $position) => $position->department_id === $department->id);

            if (! $managerPosition) {
                continue;
            }

            $existingManager = collect($employees)->first(fn (Employee $employee) => $employee->department_id === $department->id && $employee->position_id === $managerPosition->id);
            if ($existingManager && $code === 'TEC') {
                $deptManagers[$code] = $existingManager;
                continue;
            }
            if ($existingManager) {
                $deptManagers[$code] = $existingManager;
                continue;
            }

            $name = $this->names->next();
            $email = $this->uniqueEmail($name, $usedEmails);
            $user = User::query()->create([
                'company_id' => $company->id,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now('UTC'),
                'is_active' => true,
            ]);
            $user->assignRole('manager');

            $employee = Employee::query()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'department_id' => $department->id,
                'position_id' => $managerPosition->id,
                'work_location_id' => collect($locations)->random()->id,
                'manager_id' => null,
                'employee_code' => 'EMP-'.str_pad((string) (count($employees) + 1), 4, '0', STR_PAD_LEFT),
                'name' => $name,
                'email' => $email,
                'phone' => '0813'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                'join_date' => now()->subYears(random_int(2, 6))->startOfMonth()->toDateString(),
                'status' => 'active',
                'bank_name' => 'Bank BCA',
                'bank_account_number' => '01412'.random_int(100000, 999999),
            ]);
            $employees[] = $employee;
            $deptManagers[$code] = $employee;
        }

        $target = 123;
        while (count($employees) < $target) {
            $deptCode = array_rand($departments);
            $department = $departments[$deptCode];
            $position = collect($positions)->first(fn (Position $position) => $position->department_id === $department->id)
                ?? collect($positions)->random();

            $name = $this->names->next();
            $email = $this->uniqueEmail($name, $usedEmails);
            $isActive = count($employees) < 120;

            $user = User::query()->create([
                'company_id' => $company->id,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now('UTC'),
                'is_active' => $isActive,
            ]);
            $user->assignRole('employee');

            $employee = Employee::query()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'department_id' => $department->id,
                'position_id' => $position->id,
                'work_location_id' => collect($locations)->random()->id,
                'manager_id' => $deptManagers[$deptCode]->id ?? null,
                'employee_code' => 'EMP-'.str_pad((string) (count($employees) + 1), 4, '0', STR_PAD_LEFT),
                'name' => $name,
                'email' => $email,
                'phone' => '0819'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                'join_date' => now()->subMonths(random_int(1, 60))->startOfMonth()->toDateString(),
                'status' => $isActive ? 'active' : 'inactive',
                'bank_name' => collect(['Bank Mandiri', 'Bank BCA', 'Bank BNI', 'Bank BRI'])->random(),
                'bank_account_number' => (string) random_int(1000000000, 1999999999),
            ]);
            $employees[] = $employee;
        }

        // Make the demo manager account manager of a visible team.
        $demoManager = collect($employees)->firstWhere('email', 'manager@hadir.test');
        if ($demoManager) {
            $team = collect($employees)
                ->where('department_id', $demoManager->department_id)
                ->where('id', '!=', $demoManager->id)
                ->take(8);
            foreach ($team as $member) {
                $member->update(['manager_id' => $demoManager->id]);
            }
        }

        return $employees;
    }

    private function salaries(array &$employees): void
    {
        foreach ($employees as $employee) {
            $base = match ($employee->department?->code) {
                'TEC' => random_int(9, 18) * 1_000_000,
                'FIN' => random_int(7, 14) * 1_000_000,
                'HRD' => random_int(7, 12) * 1_000_000,
                'SLS' => random_int(6, 11) * 1_000_000,
                default => random_int(5, 9) * 1_000_000,
            };

            EmployeeSalary::query()->create([
                'employee_id' => $employee->id,
                'base_salary' => $base,
                'fixed_allowance' => (int) round($base * 0.15),
                'effective_from' => now()->subYear()->startOfYear()->toDateString(),
                'note' => 'Data contoh, nominal fiktif.',
            ]);
        }
    }

    private function devices(array $employees): void
    {
        foreach (collect($employees)->random(30) as $employee) {
            Device::query()->create([
                'employee_id' => $employee->id,
                'name' => collect(['Chrome Android', 'Safari iOS', 'Chrome Desktop'])->random(),
                'platform' => 'web',
                'token_hash' => hash('sha256', Str::random(64)),
                'last_seen_at' => now('UTC')->subHours(random_int(1, 72)),
            ]);
        }
    }

    private function preferences(array $employees): void
    {
        foreach ($employees as $employee) {
            if (! $employee->user_id) {
                continue;
            }
            foreach (['schedule_reminder', 'approval_result', 'punch_status'] as $type) {
                NotificationPreference::query()->updateOrCreate(
                    ['user_id' => $employee->user_id, 'channel' => 'database', 'type' => $type],
                    ['enabled' => true],
                );
            }
        }
    }

    private function leaves(array $employees, array $leaveTypes): void
    {
        $today = CarbonTimeFactory::today();
        $types = array_values($leaveTypes);

        for ($i = 0; $i < 12; $i++) {
            $employee = $employees[array_rand($employees)];
            $start = $today->subDays(random_int(5, 60))->addDays(random_int(0, 20));
            $end = $start->addDays(random_int(0, 2));
            $status = $i < 7 ? RequestStatus::Approved : ($i < 10 ? RequestStatus::Pending : RequestStatus::Rejected);

            LeaveRequest::query()->create([
                'employee_id' => $employee->id,
                'leave_type_id' => $types[array_rand($types)]->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'reason' => collect(['Keperluan keluarga', 'Pemeriksaan kesehatan', 'Urusan administrasi', 'Acara keluarga'])->random(),
                'status' => $status->value,
                'approved_by' => $status === RequestStatus::Approved ? User::query()->where('email', 'hr@hadir.test')->value('id') : null,
                'approved_at' => $status === RequestStatus::Approved ? now('UTC')->subDays(random_int(1, 20)) : null,
                'rejection_note' => $status === RequestStatus::Rejected ? 'Dokumen pendukung tidak lengkap.' : null,
            ]);
        }
    }

    private function schedules(array $employees, array $shifts, array $locations): void
    {
        $today = CarbonTimeFactory::today();
        $start = $today->subDays(92);
        $end = $today->addDays(14);
        $holidays = Holiday::query()->pluck('date')->map(fn ($date) => CarbonImmutable::parse($date)->toDateString())->all();
        $shiftsList = array_values($shifts);
        $rotating = [$shifts['Pagi'], $shifts['Siang'], $shifts['Malam'], $shifts['Pagi Pendek']];
        $gudang = [$shifts['Gudang Pagi'], $shifts['Gudang Sore']];

        foreach ($employees as $employee) {
            if ($employee->status !== 'active') {
                continue;
            }

            $cursor = $start->copy();
            while ($cursor->lessThanOrEqualTo($end)) {
                if ($cursor->isWeekend() || in_array($cursor->toDateString(), $holidays, true)) {
                    $cursor = $cursor->addDay();
                    continue;
                }

                $pool = $employee->department?->code === 'OPS' ? $gudang : $rotating;
                $shift = $pool[($employee->id + $cursor->dayOfYear) % count($pool)];

                if (($employee->id + $cursor->dayOfYear) % 13 === 0) {
                    $cursor = $cursor->addDay();
                    continue;
                }

                Schedule::query()->create([
                    'company_id' => $employee->company_id,
                    'employee_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'work_location_id' => $employee->work_location_id ?? collect($locations)->random()->id,
                    'work_date' => $cursor->toDateString(),
                    'status' => $cursor->lessThanOrEqualTo($today->addDays(7)) ? 'published' : 'draft',
                    'published_at' => $cursor->lessThanOrEqualTo($today->addDays(7)) ? now('UTC')->subDays(3) : null,
                    'published_by' => $cursor->lessThanOrEqualTo($today->addDays(7)) ? User::query()->where('email', 'hr@hadir.test')->value('id') : null,
                ]);

                $cursor = $cursor->addDay();
            }
        }
    }

    private function attendance(array $employees, array $locations): void
    {
        $today = CarbonTimeFactory::today();
        $companyTz = CompanyTime::timezone();
        $leaves = LeaveRequest::query()
            ->where('status', 'approved')
            ->get()
            ->groupBy('employee_id');

        $schedules = Schedule::query()
            ->with(['shift', 'employee'])
            ->whereDate('work_date', '<=', $today->toDateString())
            ->whereDate('work_date', '>=', $today->subDays(92)->toDateString())
            ->where('status', 'published')
            ->get();

        foreach ($schedules as $schedule) {
            $employee = $schedule->employee;
            $date = $schedule->work_date->toDateString();
            $onLeave = isset($leaves[$employee->id]) && $leaves[$employee->id]->contains(
                fn (LeaveRequest $leave) => $leave->start_date->toDateString() <= $date && $leave->end_date->toDateString() >= $date
            );

            if ($onLeave) {
                AttendanceDay::query()->create([
                    'employee_id' => $employee->id,
                    'schedule_id' => $schedule->id,
                    'work_date' => $date,
                    'status' => AttendanceStatus::OnLeave,
                    'late_minutes' => 0,
                    'worked_minutes' => 0,
                    'overtime_minutes' => 0,
                    'break_minutes' => 0,
                    'trust_level' => TrustLevel::Verified,
                    'flags' => [],
                    'calculated_at' => now('UTC'),
                ]);
                continue;
            }

            $roll = ($employee->id * 31 + $schedule->shift_id * 7 + (int) date('d', strtotime($date))) % 100;

            if ($roll < 4) {
                AttendanceDay::query()->create([
                    'employee_id' => $employee->id,
                    'schedule_id' => $schedule->id,
                    'work_date' => $date,
                    'status' => AttendanceStatus::Absent,
                    'late_minutes' => 0,
                    'worked_minutes' => 0,
                    'overtime_minutes' => 0,
                    'break_minutes' => 0,
                    'trust_level' => TrustLevel::Verified,
                    'flags' => [],
                    'calculated_at' => now('UTC'),
                ]);
                continue;
            }

            $shift = $schedule->shift;
            $start = $shift->startAt($date);
            $end = $shift->endAt($date);
            $late = $roll < 20;
            $inAt = $start->addMinutes($late ? random_int(11, 45) : random_int(-12, 8));
            $missingOut = $roll >= 96;
            $outAt = $missingOut ? null : $end->addMinutes(random_int(-10, 70));
            $evening = $roll >= 20 && $roll < 23;
            $unregistered = $roll >= 23 && $roll < 25;

            $flags = [];
            $trust = TrustLevel::Verified;
            $distance = 20;

            if ($evening) {
                $flags[] = 'low_accuracy';
                $trust = TrustLevel::Review;
                $distance = random_int(101, 240);
            }
            if ($unregistered) {
                $flags[] = 'unregistered_device';
                $trust = TrustLevel::Blocked;
            }
            if ($missingOut) {
                $flags[] = 'missing_out';
                $trust = TrustLevel::Review;
            }
            if ($late) {
                $flags[] = 'late';
            }

            $lateMinutes = max(0, (int) floor($start->addMinutes($shift->late_tolerance_minutes)->diffInMinutes($inAt, false)));
            $worked = $outAt ? max(0, (int) $inAt->diffInMinutes($outAt, false) - $shift->break_minutes) : 0;
            $overtime = $outAt ? max(0, (int) $end->diffInMinutes($outAt, false)) : 0;
            $status = $lateMinutes > 0 ? AttendanceStatus::Late : AttendanceStatus::Present;

            $day = AttendanceDay::query()->create([
                'employee_id' => $employee->id,
                'schedule_id' => $schedule->id,
                'work_date' => $date,
                'status' => $status,
                'first_in_at' => $inAt->setTimezone('UTC'),
                'last_out_at' => $outAt?->setTimezone('UTC'),
                'late_minutes' => $lateMinutes,
                'early_leave_minutes' => $outAt ? max(0, (int) $outAt->diffInMinutes($end->subMinutes($shift->early_leave_tolerance_minutes), false)) : 0,
                'worked_minutes' => $worked,
                'overtime_minutes' => $overtime,
                'break_minutes' => $shift->break_minutes,
                'trust_level' => $trust,
                'flags' => $flags,
                'calculated_at' => now('UTC'),
            ]);

            $location = $schedule->workLocation ?? $employee->workLocation ?? collect($locations)->random();
            $lat = (float) $location->latitude + (random_int(-80, 80) / 100000);
            $lng = (float) $location->longitude + (random_int(-80, 80) / 100000);

            AttendancePunch::query()->create([
                'employee_id' => $employee->id,
                'attendance_day_id' => $day->id,
                'schedule_id' => $schedule->id,
                'type' => 'in',
                'punched_at' => $inAt->setTimezone('UTC'),
                'work_date' => $date,
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy_m' => $evening ? 120 : random_int(8, 40),
                'distance_m' => $distance,
                'clock_skew_seconds' => random_int(-30, 30),
                'signature_valid' => ! $unregistered,
                'risk_flags' => $flags,
                'trust_level' => $trust,
                'status' => 'accepted',
                'idempotency_key' => (string) Str::uuid(),
                'payload_hash' => hash('sha256', Str::uuid()->toString()),
                'source' => 'pwa',
            ]);

            if ($outAt) {
                AttendancePunch::query()->create([
                    'employee_id' => $employee->id,
                    'attendance_day_id' => $day->id,
                    'schedule_id' => $schedule->id,
                    'type' => 'out',
                    'punched_at' => $outAt->setTimezone('UTC'),
                    'work_date' => $date,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy_m' => random_int(8, 40),
                    'distance_m' => $distance,
                    'clock_skew_seconds' => random_int(-30, 30),
                    'signature_valid' => ! $unregistered,
                    'risk_flags' => $flags,
                    'trust_level' => $trust,
                    'status' => 'accepted',
                    'idempotency_key' => (string) Str::uuid(),
                    'payload_hash' => hash('sha256', Str::uuid()->toString()),
                    'source' => 'pwa',
                ]);
            }
        }
    }

    private function corrections(array $employees): void
    {
        $today = CarbonTimeFactory::today();
        $types = [CorrectionType::MissingIn, CorrectionType::MissingOut, CorrectionType::WrongTime, CorrectionType::WrongLocation];
        $statuses = [
            CorrectionStatus::Pending, CorrectionStatus::Pending, CorrectionStatus::Pending,
            CorrectionStatus::Approved, CorrectionStatus::Approved,
            CorrectionStatus::Rejected, CorrectionStatus::Rejected, CorrectionStatus::Pending,
        ];

        for ($i = 0; $i < 8; $i++) {
            $employee = $employees[array_rand($employees)];
            $date = $today->subDays(random_int(1, 6));
            $schedule = Schedule::query()->where('employee_id', $employee->id)->whereDate('work_date', $date->toDateString())->first();
            $start = $schedule?->shift?->startAt($date->toDateString()) ?? CompanyTime::at($date->toDateString(), '08:00:00');

            AttendanceCorrection::query()->create([
                'employee_id' => $employee->id,
                'work_date' => $date->toDateString(),
                'type' => $types[$i % count($types)]->value,
                'requested_in_at' => $i % 2 === 0 ? $start->addMinutes(5) : null,
                'requested_out_at' => $i % 2 === 1 ? $start->addHours(9) : null,
                'reason' => collect(['Lupa melakukan absen pulang.', 'Sinyal terputus saat absen.', 'Jam perangkat berubah.', 'Salah memilih lokasi.'])->random(),
                'status' => $statuses[$i]->value,
                'approved_by' => in_array($statuses[$i], [CorrectionStatus::Approved, CorrectionStatus::Rejected], true)
                    ? User::query()->where('email', 'hr@hadir.test')->value('id') : null,
                'approved_at' => in_array($statuses[$i], [CorrectionStatus::Approved, CorrectionStatus::Rejected], true) ? now('UTC')->subDay() : null,
                'rejection_note' => $statuses[$i] === CorrectionStatus::Rejected ? 'Bukti tidak mendukung perubahan jam.' : null,
                'original_snapshot' => ['in' => null, 'out' => null],
                'adjusted_snapshot' => $statuses[$i] === CorrectionStatus::Approved ? ['in' => $start->toIso8601String(), 'out' => null] : null,
            ]);
        }
    }

    private function overtime(array $employees): void
    {
        $today = CarbonTimeFactory::today();
        for ($i = 0; $i < 15; $i++) {
            $employee = $employees[array_rand($employees)];
            $date = $today->subDays(random_int(1, 45));
            $status = $i < 9 ? RequestStatus::Approved : RequestStatus::Pending;
            OvertimeRequest::query()->create([
                'employee_id' => $employee->id,
                'work_date' => $date->toDateString(),
                'planned_minutes' => collect([60, 90, 120, 150])->random(),
                'approved_minutes' => $status === RequestStatus::Approved ? collect([60, 90, 120])->random() : null,
                'day_type' => collect([DayType::Workday, DayType::Workday, DayType::Holiday, DayType::DayOff])->random()->value,
                'reason' => collect(['Menyelesaikan laporan bulanan.', 'Persiapan audit.', 'Pekerjaan mendesak dari atasan.'])->random(),
                'status' => $status->value,
                'approved_by' => $status === RequestStatus::Approved ? User::query()->where('email', 'manager@hadir.test')->value('id') : null,
                'approved_at' => $status === RequestStatus::Approved ? now('UTC')->subDays(random_int(1, 10)) : null,
            ]);
        }
    }

    private function shiftSwaps(array $employees): void
    {
        $today = CarbonTimeFactory::today();
        $pairs = collect($employees)->random(6)->values();

        for ($i = 0; $i < 3; $i++) {
            $requester = $pairs[$i * 2];
            $partner = $pairs[$i * 2 + 1];
            $date = $today->addDays(random_int(2, 10));
            $requesterSchedule = Schedule::query()->where('employee_id', $requester->id)->whereDate('work_date', $date->toDateString())->first();
            $partnerSchedule = Schedule::query()->where('employee_id', $partner->id)->whereDate('work_date', $date->toDateString())->first();

            if (! $requesterSchedule || ! $partnerSchedule) {
                continue;
            }

            ShiftSwap::query()->create([
                'requester_id' => $requester->id,
                'partner_id' => $partner->id,
                'requester_schedule_id' => $requesterSchedule->id,
                'partner_schedule_id' => $partnerSchedule->id,
                'reason' => collect(['Ada urusan keluarga.', 'Keperluan kuliah.', 'Ingin menukar jadwal dengan rekan.'])->random(),
                'status' => $i === 0 ? 'approved' : ($i === 1 ? 'pending_approval' : 'pending_partner'),
                'partner_accepted_at' => $i > 0 ? now('UTC')->subHours(2) : null,
                'approved_by' => $i === 0 ? User::query()->where('email', 'manager@hadir.test')->value('id') : null,
                'approved_at' => $i === 0 ? now('UTC')->subHour() : null,
            ]);
        }
    }

    private function locationsTokens(array $locations): void
    {
        foreach ($locations as $location) {
            LocationProofToken::query()->create([
                'work_location_id' => $location->id,
                'token_hash' => hash('sha256', Str::random(64)),
                'signature' => Str::random(64),
                'expires_at' => now('UTC')->subSeconds(1),
            ]);
        }
    }

    private function periodLocks(Company $company): void
    {
        $today = CarbonTimeFactory::today();
        foreach ([2, 1] as $monthsAgo) {
            $period = $today->subMonths($monthsAgo)->format('Y-m');
            PeriodLock::query()->create([
                'company_id' => $company->id,
                'period' => $period,
                'status' => 'locked',
                'locked_by' => User::query()->where('email', 'hr@hadir.test')->value('id'),
                'locked_at' => now('UTC')->subDays(3),
            ]);
        }
    }

    private function payroll(Company $company): void
    {
        $generator = app(GeneratePayrollRun::class);
        $hr = User::query()->where('email', 'hr@hadir.test')->first();
        $sa = User::query()->where('email', 'superadmin@hadir.test')->first();
        $today = CarbonTimeFactory::today();

        $approvedPeriod = $today->subMonths(2)->format('Y-m');
        $draftPeriod = $today->subMonth()->format('Y-m');

        $run = $generator->execute($approvedPeriod, $hr, $company->id);
        $generator->approve($run, $sa);

        $generator->execute($draftPeriod, $hr, $company->id);

        PayrollSetting::current();
    }

    private function auditTrail(Company $company): void
    {
        AuditLog::record('company.seeded', $company, [], ['name' => $company->name, 'timezone' => $company->timezone]);
        AuditLog::record('settings.updated', null, [], ['action' => 'seed demo settings']);
        AuditLog::record('period.locked', null, [], ['period' => CarbonTimeFactory::today()->subMonth()->format('Y-m')]);
    }

    private function uniqueEmail(string $name, array &$used): string
    {
        $slug = Str::slug($name, '.');
        $email = $slug.'@hadir.test';
        $i = 2;
        while (isset($used[$email])) {
            $email = $slug.$i.'@hadir.test';
            $i++;
        }
        $used[$email] = true;

        return $email;
    }
}

class CarbonTimeFactory
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(CompanyTime::timezone())->startOfDay();
    }
}

class FakeName
{
    private array $first = ['Adi', 'Ayu', 'Bagus', 'Budi', 'Citra', 'Dewi', 'Eka', 'Fajar', 'Gita', 'Hendra', 'Indah', 'Joko', 'Kartika', 'Lukman', 'Maya', 'Nanda', 'Oki', 'Putri', 'Raka', 'Rina', 'Sari', 'Teguh', 'Umar', 'Vina', 'Wayan', 'Yudi', 'Zahra', 'Agus', 'Bella', 'Candra', 'Dian', 'Erwin', 'Fitri', 'Galih', 'Hana', 'Iwan', 'Jihan', 'Kadek', 'Lestari', 'Made', 'Nia', 'Oka', 'Pande', 'Rani', 'Sinta', 'Tari', 'Umi', 'Vito', 'Wulan', 'Yani'];

    private array $last = ['Pratama', 'Lestari', 'Santoso', 'Wijaya', 'Maharani', 'Kusuma', 'Saputra', 'Anggraini', 'Permana', 'Sari', 'Hidayat', 'Nugroho', 'Putra', 'Dewi', 'Wibowo', 'Rahayu', 'Suryana', 'Purnama', 'Setiawan', 'Handayani', 'Firmansyah', 'Ayu', 'Kurniawan', 'Safitri', 'Maulana'];

    private int $index = 0;

    public function next(): string
    {
        $first = $this->first[$this->index % count($this->first)];
        $last = $this->last[intdiv($this->index, count($this->first)) % count($this->last)];
        $this->index++;

        return $first.' '.$last;
    }
}
