<?php

namespace Tests\Feature\Payroll;

use App\Actions\Payroll\GeneratePayrollRun;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\PeriodLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * PRD 7.15: payroll is only generated from locked periods, the creator cannot
 * approve their own run, approved runs are immutable, and cancelling an
 * approval creates a fresh draft revision instead of mutating history.
 */
class PayrollWorkflowTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    private const PERIOD = '2026-03';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();
    }

    public function test_payroll_cannot_be_generated_from_an_unlocked_period(): void
    {
        $this->expectException(ValidationException::class);

        app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);
    }

    public function test_payroll_is_generated_from_a_locked_period(): void
    {
        $this->lockPeriod();

        $run = app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);

        $this->assertSame(self::PERIOD, $run->period);
        $this->assertSame('draft', $run->status);
        $this->assertSame(1, $run->revision);
        $this->assertSame($this->superAdminUser->id, $run->created_by);
        $this->assertGreaterThan(0, $run->items()->count());
        $this->assertSame(5, $run->items()->count());
    }

    public function test_payroll_index_loads_period_lock_actors(): void
    {
        $lock = $this->lockPeriod();
        $lock->update([
            'status' => 'unlocked',
            'unlocked_by' => $this->superAdminUser->id,
            'unlocked_at' => now('UTC'),
            'unlock_reason' => 'Koreksi periode untuk uji relasi.',
        ]);

        $this->actingAsVerified($this->superAdminUser)
            ->get('/payroll')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('locks.0.locked_by.id', $this->hrUser->id)
                ->where('locks.0.unlock_reason', 'Koreksi periode untuk uji relasi.'));

        $this->assertSame($this->superAdminUser->id, $lock->fresh()->unlockedBy->id);
    }

    public function test_duplicate_payroll_for_the_same_period_is_rejected(): void
    {
        $this->lockPeriod();
        $generator = app(GeneratePayrollRun::class);
        $generator->execute(self::PERIOD, $this->superAdminUser);

        $this->expectException(ValidationException::class);
        $generator->execute(self::PERIOD, $this->superAdminUser);
    }

    public function test_creator_cannot_approve_their_own_payroll(): void
    {
        $this->lockPeriod();
        $run = app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);

        $this->expectException(ValidationException::class);
        app(GeneratePayrollRun::class)->approve($run, $this->superAdminUser);
    }

    public function test_self_approval_is_blocked_over_http(): void
    {
        $this->lockPeriod();
        $run = app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);

        $this->actingAsVerified($this->superAdminUser)
            ->post("/payroll/{$run->id}/approve")
            ->assertForbidden();

        $this->assertSame('draft', $run->fresh()->status);
    }

    public function test_another_approver_can_approve_and_then_the_run_is_immutable(): void
    {
        $this->lockPeriod();
        $run = app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);

        $approver = $this->makeUser('approver@hadir.test', 'super_admin', privileged: true);

        $this->actingAsVerified($approver)
            ->post("/payroll/{$run->id}/approve")
            ->assertRedirect();

        $run->refresh();
        $this->assertSame('approved', $run->status);
        $this->assertSame($approver->id, $run->approved_by);

        // Approved runs reject recalculation even for payroll managers.
        $this->actingAsVerified($this->hrUser)
            ->post("/payroll/{$run->id}/recalculate")
            ->assertForbidden();

        $this->assertSame('approved', $run->fresh()->status);
    }

    public function test_recalculating_a_draft_run_refreshes_its_items(): void
    {
        $this->lockPeriod();
        $generator = app(GeneratePayrollRun::class);
        $run = $generator->execute(self::PERIOD, $this->superAdminUser);
        $before = $run->items()->count();

        $fresh = $generator->recalculate($run, $this->superAdminUser);

        $this->assertSame('draft', $fresh->status);
        $this->assertSame($before, $fresh->items()->count());
    }

    public function test_cancelling_an_approved_run_creates_a_draft_revision(): void
    {
        $this->lockPeriod();
        $generator = app(GeneratePayrollRun::class);
        $run = $generator->execute(self::PERIOD, $this->superAdminUser);

        $approver = $this->makeUser('approver@hadir.test', 'super_admin', privileged: true);
        $generator->approve($run, $approver);

        $revision = $generator->cancelApproval(
            $run->fresh(),
            $this->superAdminUser,
            'Koreksi data absensi setelah persetujuan.',
        );

        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertSame($run->id, $revision->parent_id);
        $this->assertSame(2, $revision->revision);
        $this->assertSame('draft', $revision->status);
        $this->assertGreaterThan(0, $revision->items()->count());
    }

    public function test_cancel_approval_over_http_returns_the_new_revision(): void
    {
        $this->lockPeriod();
        $generator = app(GeneratePayrollRun::class);
        $run = $generator->execute(self::PERIOD, $this->superAdminUser);
        $approver = $this->makeUser('approver@hadir.test', 'super_admin', privileged: true);
        $generator->approve($run, $approver);

        $response = $this->actingAsVerified($this->superAdminUser)
            ->post("/payroll/{$run->id}/cancel", [
                'reason' => 'Data absensi perlu diperbaiki sebelum dibayarkan.',
            ]);

        $response->assertRedirect();

        $revision = PayrollRun::query()->where('parent_id', $run->id)->firstOrFail();
        $response->assertRedirect("/payroll/{$revision->id}");
        $this->assertSame('draft', $revision->status);
    }

    public function test_payroll_handles_unpaid_leave_carbon_dates_and_payslip_pdf_with_array_overtime_snapshot(): void
    {
        $unpaidType = LeaveType::query()->create([
            'company_id' => $this->company->id,
            'name' => 'Izin Tidak Dibayar',
            'is_paid' => false,
            'is_active' => true,
        ]);

        LeaveRequest::query()->create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'leave_type_id' => $unpaidType->id,
            'start_date' => self::PERIOD.'-10',
            'end_date' => self::PERIOD.'-11',
            'days' => 2,
            'reason' => 'Keperluan pribadi',
            'status' => 'approved',
            'decided_by' => $this->hrUser->id,
            'decided_at' => now('UTC'),
        ]);

        $this->lockPeriod();
        $run = app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);

        $this->assertGreaterThan(0, $run->items()->count());

        $this->actingAsVerified($this->superAdminUser)
            ->get("/payroll/{$run->id}/payslip/{$this->employee->id}")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_zero_net_payslip_renders_terbilang_as_nol_rupiah(): void
    {
        $this->lockPeriod();
        $run = app(GeneratePayrollRun::class)->execute(self::PERIOD, $this->superAdminUser);
        $item = $run->items()->firstOrFail();
        $item->update(['net' => 0]);

        $html = view('payslips.pdf', [
            'run' => $run,
            'item' => $item->load(['employee.department', 'employee.position', 'lines']),
            'company' => $this->company,
        ])->render();

        $this->assertStringContainsString('Terbilang: <strong>Nol rupiah</strong>', $html);
    }

    private function lockPeriod(): PeriodLock
    {
        return PeriodLock::query()->create([
            'company_id' => $this->company->id,
            'period' => self::PERIOD,
            'status' => 'locked',
            'locked_by' => $this->hrUser->id,
            'locked_at' => now('UTC'),
        ]);
    }
}
