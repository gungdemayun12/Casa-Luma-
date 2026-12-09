<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SalaryController extends Controller
{
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('create', EmployeeSalary::class);

        $data = $request->validate([
            'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'fixed_allowance' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'effective_from' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $salary = EmployeeSalary::query()->create([
            'employee_id' => $employee->id,
            'base_salary' => $data['base_salary'],
            'fixed_allowance' => $data['fixed_allowance'],
            'effective_from' => $data['effective_from'],
            'created_by' => $request->user()->id,
            'note' => $data['note'] ?? null,
        ]);

        AuditLog::record('salary.created', $salary, [], [
            'employee_id' => $employee->id,
            'base_salary' => $salary->base_salary,
            'fixed_allowance' => $salary->fixed_allowance,
            'effective_from' => $salary->effective_from->toDateString(),
        ]);

        return back()->with('success', 'Komponen gaji baru disimpan dan berlaku sesuai tanggal efektif.');
    }
}
