<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LocationAddressController;
use App\Http\Controllers\MobileController;
use App\Http\Controllers\MobilePunchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PeriodLockController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftSwapController;
use App\Http\Controllers\WorkLocationController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check() ? redirect()->route('dashboard') : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'active', 'mfa', 'session.timeout'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::resource('employees', EmployeeController::class);
    Route::post('employees/{employee}/salary', [SalaryController::class, 'store'])
        ->middleware('password.confirm')
        ->name('employees.salary.store');

    Route::get('organization', [OrganizationController::class, 'index'])->name('organization.index');
    Route::post('organization/departments', [OrganizationController::class, 'storeDepartment'])->name('organization.departments.store');
    Route::put('organization/departments/{department}', [OrganizationController::class, 'updateDepartment'])->name('organization.departments.update');
    Route::delete('organization/departments/{department}', [OrganizationController::class, 'destroyDepartment'])->name('organization.departments.destroy');
    Route::post('organization/positions', [OrganizationController::class, 'storePosition'])->name('organization.positions.store');
    Route::put('organization/positions/{position}', [OrganizationController::class, 'updatePosition'])->name('organization.positions.update');
    Route::delete('organization/positions/{position}', [OrganizationController::class, 'destroyPosition'])->name('organization.positions.destroy');
    Route::post('organization/leave-types', [OrganizationController::class, 'storeLeaveType'])->name('organization.leave-types.store');
    Route::put('organization/leave-types/{leaveType}', [OrganizationController::class, 'updateLeaveType'])->name('organization.leave-types.update');
    Route::delete('organization/leave-types/{leaveType}', [OrganizationController::class, 'destroyLeaveType'])->name('organization.leave-types.destroy');
    Route::post('organization/holidays', [OrganizationController::class, 'storeHoliday'])->name('organization.holidays.store');
    Route::delete('organization/holidays/{holiday}', [OrganizationController::class, 'destroyHoliday'])->name('organization.holidays.destroy');

    Route::get('locations/reverse-geocode', LocationAddressController::class)
        ->middleware('throttle:20,1')->name('locations.reverse-geocode');
    Route::get('locations', [WorkLocationController::class, 'index'])->name('locations.index');
    Route::post('locations', [WorkLocationController::class, 'store'])->name('locations.store');
    Route::put('locations/{location}', [WorkLocationController::class, 'update'])->name('locations.update');
    Route::delete('locations/{location}', [WorkLocationController::class, 'destroy'])->name('locations.destroy');
    Route::get('locations/{location}/qr-token', [WorkLocationController::class, 'qrToken'])
        ->middleware('throttle:qr-token')
        ->name('locations.qr-token');

    Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
    Route::post('shifts', [ShiftController::class, 'store'])->name('shifts.store');
    Route::put('shifts/{shift}', [ShiftController::class, 'update'])->name('shifts.update');
    Route::delete('shifts/{shift}', [ShiftController::class, 'destroy'])->name('shifts.destroy');

    Route::get('schedules', [ScheduleController::class, 'index'])->name('schedules.index');
    Route::post('schedules', [ScheduleController::class, 'store'])->name('schedules.store');
    Route::put('schedules/{schedule}', [ScheduleController::class, 'update'])->name('schedules.update');
    Route::delete('schedules/{schedule}', [ScheduleController::class, 'destroy'])->name('schedules.destroy');
    Route::post('schedules/publish', [ScheduleController::class, 'publish'])->name('schedules.publish');
    Route::get('schedules/conflicts', [ScheduleController::class, 'conflicts'])->name('schedules.conflicts');

    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('attendance/board', [AttendanceController::class, 'board'])->name('attendance.board');
    Route::get('attendance/mine', [AttendanceController::class, 'mine'])->name('attendance.mine');
    Route::get('attendance/{attendance}', [AttendanceController::class, 'show'])->name('attendance.show');
    Route::post('attendance/{attendance}/review', [AttendanceController::class, 'review'])->name('attendance.review');
    Route::post('attendance/{attendance}/recalculate', [AttendanceController::class, 'recalculate'])->name('attendance.recalculate');
    Route::get('attendance/{attendance}/selfie/{punch}', [AttendanceController::class, 'selfie'])
        ->middleware('signed')
        ->name('attendance.selfie');

    Route::get('corrections', [CorrectionController::class, 'index'])->name('corrections.index');
    Route::post('corrections', [CorrectionController::class, 'store'])->name('corrections.store');
    Route::post('corrections/{correction}/approve', [CorrectionController::class, 'approve'])->name('corrections.approve');
    Route::post('corrections/{correction}/reject', [CorrectionController::class, 'reject'])->name('corrections.reject');
    Route::get('corrections/{correction}/attachment', [CorrectionController::class, 'attachment'])
        ->middleware('signed')
        ->name('corrections.attachment');

    Route::get('leave', [LeaveController::class, 'index'])->name('leave.index');
    Route::post('leave', [LeaveController::class, 'store'])->name('leave.store');
    Route::post('leave/{leave}/approve', [LeaveController::class, 'approve'])->name('leave.approve');
    Route::post('leave/{leave}/reject', [LeaveController::class, 'reject'])->name('leave.reject');
    Route::post('leave/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');
    Route::get('leave/{leave}/attachment', [LeaveController::class, 'attachment'])
        ->middleware('signed')
        ->name('leave.attachment');

    Route::get('overtime', [OvertimeController::class, 'index'])->name('overtime.index');
    Route::post('overtime', [OvertimeController::class, 'store'])->name('overtime.store');
    Route::post('overtime/{overtime}/approve', [OvertimeController::class, 'approve'])->name('overtime.approve');
    Route::post('overtime/{overtime}/reject', [OvertimeController::class, 'reject'])->name('overtime.reject');
    Route::post('overtime/{overtime}/cancel', [OvertimeController::class, 'cancel'])->name('overtime.cancel');

    Route::get('shift-swaps', [ShiftSwapController::class, 'index'])->name('shift-swaps.index');
    Route::post('shift-swaps', [ShiftSwapController::class, 'store'])->name('shift-swaps.store');
    Route::post('shift-swaps/{swap}/accept', [ShiftSwapController::class, 'accept'])->name('shift-swaps.accept');
    Route::post('shift-swaps/{swap}/approve', [ShiftSwapController::class, 'approve'])->name('shift-swaps.approve');
    Route::post('shift-swaps/{swap}/reject', [ShiftSwapController::class, 'reject'])->name('shift-swaps.reject');
    Route::post('shift-swaps/{swap}/cancel', [ShiftSwapController::class, 'cancel'])->name('shift-swaps.cancel');
    Route::post('shift-swaps/{swap}/revoke', [ShiftSwapController::class, 'revoke'])
        ->middleware('password.confirm')
        ->name('shift-swaps.revoke');

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])
        ->middleware('throttle:exports')
        ->name('reports.export');

    Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('payroll', [PayrollController::class, 'store'])->name('payroll.store');
    Route::get('payroll/{payroll}', [PayrollController::class, 'show'])->name('payroll.show');
    Route::post('payroll/{payroll}/recalculate', [PayrollController::class, 'recalculate'])->name('payroll.recalculate');
    Route::post('payroll/{payroll}/submit', [PayrollController::class, 'submit'])->name('payroll.submit');
    Route::post('payroll/{payroll}/approve', [PayrollController::class, 'approve'])
        ->middleware('password.confirm')
        ->name('payroll.approve');
    Route::post('payroll/{payroll}/cancel', [PayrollController::class, 'cancel'])->name('payroll.cancel');
    Route::get('payroll/{payroll}/export', [PayrollController::class, 'export'])
        ->middleware(['password.confirm', 'throttle:exports'])
        ->name('payroll.export');
    Route::get('payroll/{payroll}/export-bank', [PayrollController::class, 'exportBank'])
        ->middleware(['password.confirm', 'throttle:exports'])
        ->name('payroll.export-bank');
    Route::get('payroll/{payroll}/payslip/{employee}', [PayrollController::class, 'payslip'])->name('payroll.payslip');

    Route::post('period-locks', [PeriodLockController::class, 'lock'])->name('period-locks.lock');
    Route::post('period-locks/unlock', [PeriodLockController::class, 'unlock'])
        ->middleware('password.confirm')
        ->name('period-locks.unlock');

    Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
    Route::post('audit/verify', [AuditLogController::class, 'verify'])->name('audit.verify');
    Route::get('audit/export', [AuditLogController::class, 'export'])
        ->middleware('throttle:exports')
        ->name('audit.export');

    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('devices.revoke');

    Route::get('settings/system', [SettingsController::class, 'index'])->name('settings.system');
    Route::get('settings/access', [SettingsController::class, 'accessMatrix'])->name('settings.access');
    Route::put('settings/system', [SettingsController::class, 'update'])->name('settings.system.update');
    Route::put('settings/payroll', [SettingsController::class, 'updatePayroll'])->name('settings.payroll.update');
    Route::put('settings/roles/{role}', [SettingsController::class, 'updateRole'])
        ->middleware('password.confirm')
        ->name('settings.roles.update');

    Route::prefix('m')->name('mobile.')->group(function () {
        Route::get('/', [MobileController::class, 'home'])->name('home');
        Route::get('history', [MobileController::class, 'history'])->name('history');
        Route::get('requests', [MobileController::class, 'requests'])->name('requests');
        Route::get('profile', [MobileController::class, 'profile'])->name('profile');

        Route::prefix('api')->name('api.')->group(function () {
            Route::post('device', [MobilePunchController::class, 'registerDevice'])->name('device');
            Route::post('consent', [MobilePunchController::class, 'consent'])->name('consent');
            Route::post('punch', [MobilePunchController::class, 'punch'])->middleware('throttle:punch')->name('punch');
            Route::get('today', [MobilePunchController::class, 'today'])->name('today');
            Route::get('devices', [MobilePunchController::class, 'myDevices'])->name('devices');
            Route::post('devices/{device}/revoke', [MobilePunchController::class, 'revokeOwnDevice'])->name('devices.revoke');
        });
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
