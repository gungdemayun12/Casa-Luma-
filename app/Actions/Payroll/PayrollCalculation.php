<?php

namespace App\Actions\Payroll;

final readonly class PayrollCalculation
{
    public function __construct(
        public int $workingDays,
        public int $entitledDays,
        public int $baseProrated,
        public int $fixedAllowance,
        public int $attendanceAllowance,
        public int $overtimePay,
        public int $lateDeduction,
        public int $absentDeduction,
        public int $unpaidLeaveDeduction,
        public int $gross,
        public int $deductions,
        public int $net,
        public array $lines,
        public array $snapshot,
    ) {}
}
