<?php

namespace Tests\Feature\Workflow;

use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Support\Time\CompanyTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Aturan tukar shift yang diperketat.
 *
 * Status pengajuan dan jadwal nyata harus selalu sesuai: swap yang sudah
 * disetujui tidak boleh berubah menjadi "rejected" lewat aksi tolak biasa, satu
 * jadwal tidak boleh terlibat dua pengajuan aktif, persetujuan tidak boleh
 * menjadi jalan pintas menerbitkan draf, dan pembatalan swap yang sudah
 * disetujui memakai alur tersendiri yang mengembalikan jadwal.
 */
class ShiftSwapRulesTest extends TestCase
{
    use CreatesHadirWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHadirWorld();

        // Jadwal harus di masa depan agar lolos aturan 24 jam.
        $this->travelTo(CompanyTime::at('2026-03-10', '09:00:00'));
    }

    public function test_approved_swap_cannot_be_rejected_through_the_normal_action(): void
    {
        [$swap] = $this->approvedSwap();

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/reject", ['rejection_note' => 'Ditolak belakangan.'])
            ->assertSessionHas('error');

        $this->assertSame('approved', $swap->fresh()->status);
        $this->assertNull($swap->fresh()->rejection_note);
    }

    public function test_one_schedule_cannot_join_two_active_swaps_including_reversed_pairs(): void
    {
        $date = '2026-04-06';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());
        $third = $this->makeSchedule($this->outsider, $date, $this->shift);

        ShiftSwap::query()->create([
            'requester_id' => $this->employee->id,
            'partner_id' => $this->teammate->id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar shift karena keperluan keluarga.',
            'status' => 'pending_partner',
        ]);

        // Pasangan terbalik: rekan mengajukan jadwal yang sama dari arah sebaliknya.
        $this->actingAsVerified($this->teammate->user)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $theirs->id,
                'partner_schedule_id' => $mine->id,
                'reason' => 'Mencoba mengajukan arah sebaliknya juga.',
            ])
            ->assertSessionHasErrors('requester_schedule_id');

        // Pengajuan ketiga yang hanya berbagi satu sisi juga harus ditolak.
        $this->actingAsVerified($this->outsider->user)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $third->id,
                'partner_schedule_id' => $theirs->id,
                'reason' => 'Mencoba memakai jadwal yang sudah terpakai.',
            ])
            ->assertSessionHasErrors('requester_schedule_id');

        $this->assertSame(1, ShiftSwap::query()->count());
    }

    public function test_both_participants_must_have_a_department(): void
    {
        $date = '2026-04-07';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());

        // Departemen kosong membuat batas departemen tidak dapat dipastikan.
        $this->teammate->update(['department_id' => null]);

        $this->actingAsVerified($this->employeeUser)
            ->post('/shift-swaps', [
                'requester_schedule_id' => $mine->id,
                'partner_schedule_id' => $theirs->id,
                'reason' => 'Tukar shift tanpa departemen yang jelas.',
            ])
            ->assertSessionHasErrors('partner_schedule_id');

        $this->assertSame(0, ShiftSwap::query()->count());
    }

    public function test_approval_cannot_publish_a_draft_schedule(): void
    {
        $date = '2026-04-08';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());

        $swap = ShiftSwap::query()->create([
            'requester_id' => $this->employee->id,
            'partner_id' => $this->teammate->id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar shift karena keperluan keluarga.',
            'status' => 'pending_approval',
            'partner_accepted_at' => now('UTC'),
        ]);

        // Satu sisi kembali menjadi draf setelah pengajuan dibuat.
        $theirs->update(['status' => 'draft']);

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertSessionHas('error');

        $this->assertSame('pending_approval', $swap->fresh()->status);
        $this->assertSame('draft', $theirs->fresh()->status, 'Persetujuan tidak boleh menerbitkan draf.');
    }

    public function test_approving_never_republishes_or_changes_publication_metadata(): void
    {
        $date = '2026-04-11';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());

        $mineShiftBefore = $mine->shift_id;
        $theirsShiftBefore = $theirs->shift_id;
        $this->assertNotSame($mineShiftBefore, $theirsShiftBefore, 'Fixture harus memakai shift berbeda.');

        $swap = $this->pendingApprovalSwap($mine, $theirs);

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertSessionHas('success');

        // Kedua jadwal tetap terbit; persetujuan hanya menukar shift & lokasi.
        $this->assertSame('published', $mine->fresh()->status);
        $this->assertSame('published', $theirs->fresh()->status);

        // Shift benar-benar tertukar, bukan diterbitkan ulang.
        $this->assertSame($theirsShiftBefore, $mine->fresh()->shift_id);
        $this->assertSame($mineShiftBefore, $theirs->fresh()->shift_id);
    }

    public function test_approved_swap_can_be_reverted_with_schedules_restored(): void
    {
        $date = '2026-04-12';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());

        $originalMineShift = $mine->shift_id;
        $originalTheirsShift = $theirs->shift_id;

        $swap = $this->pendingApprovalSwap($mine, $theirs);

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertSessionHas('success');

        // Setelah disetujui shift sudah tertukar.
        $this->assertSame($originalTheirsShift, $mine->fresh()->shift_id);

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/revoke", ['reversal_note' => 'Kebutuhan mendadak dibatalkan.'])
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $swap->fresh()->status);

        // Jadwal kembali ke pemilik semula.
        $this->assertSame($originalMineShift, $mine->fresh()->shift_id);
        $this->assertSame($originalTheirsShift, $theirs->fresh()->shift_id);
    }

    public function test_reverting_a_swap_requires_publication_authority(): void
    {
        [$swap] = $this->approvedSwap();

        // Manajer memegang shift_swap.approve tetapi tidak memegang schedule.publish.
        $this->actingAsVerified($this->managerUser)
            ->post("/shift-swaps/{$swap->id}/revoke", ['reversal_note' => 'Coba membalik tanpa wewenang.'])
            ->assertForbidden();

        $this->assertSame('approved', $swap->fresh()->status);
    }

    public function test_only_approved_swaps_can_be_reverted(): void
    {
        $date = '2026-04-09';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());

        $swap = ShiftSwap::query()->create([
            'requester_id' => $this->employee->id,
            'partner_id' => $this->teammate->id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar shift karena keperluan keluarga.',
            'status' => 'pending_partner',
        ]);

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/revoke", ['reversal_note' => 'Belum disetujui.'])
            ->assertSessionHas('error');

        $this->assertSame('pending_partner', $swap->fresh()->status);
    }

    public function test_swap_dialog_only_offers_published_schedules_and_explains_draft_partners(): void
    {
        $publishedDate = '2026-03-12';
        $draftDate = '2026-03-13';

        $minePublished = $this->makeSchedule($this->employee, $publishedDate);
        $mineDraft = $this->makeSchedule($this->employee, $draftDate, status: 'draft');
        $partnerPublished = $this->makeSchedule($this->teammate, $publishedDate, $this->soreShift());
        $partnerDraft = $this->makeSchedule($this->teammate, $draftDate, $this->soreShift(), status: 'draft');

        $this->actingAsVerified($this->employeeUser)
            ->get('/shift-swaps')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('shift-swaps/index')
                ->has('mySchedules', 1)
                ->where('mySchedules.0.id', $minePublished->id)
                ->where('myDraftCount', 1)
                ->has('availableSchedules', 1)
                ->where('availableSchedules.0.id', $partnerPublished->id)
                ->where("draftPartnersByDate.{$draftDate}", 1));

        // The draft rows are deliberately not offered as selectable schedules:
        // the server would reject the request because both sides must be published.
        $this->assertSame('draft', $mineDraft->status);
        $this->assertSame('draft', $partnerDraft->status);
    }

    /**
     * Buat satu swap yang sudah disetujui penuh.
     *
     * @return array{0: ShiftSwap, 1: Schedule, 2: Schedule}
     */
    private function approvedSwap(): array
    {
        $date = '2026-04-10';
        $mine = $this->makeSchedule($this->employee, $date, $this->shift);
        $theirs = $this->makeSchedule($this->teammate, $date, $this->soreShift());

        $swap = $this->pendingApprovalSwap($mine, $theirs);

        $this->actingAsVerified($this->hrUser)
            ->post("/shift-swaps/{$swap->id}/approve")
            ->assertSessionHas('success');

        $this->assertSame('approved', $swap->fresh()->status);

        return [$swap->fresh(), $mine, $theirs];
    }

    private function pendingApprovalSwap(Schedule $mine, Schedule $theirs): ShiftSwap
    {
        return ShiftSwap::query()->create([
            'requester_id' => $mine->employee_id,
            'partner_id' => $theirs->employee_id,
            'requester_schedule_id' => $mine->id,
            'partner_schedule_id' => $theirs->id,
            'reason' => 'Tukar shift karena keperluan keluarga.',
            'status' => 'pending_approval',
            'partner_accepted_at' => now('UTC'),
        ]);
    }

    private function soreShift(): Shift
    {
        return Shift::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Sore'],
            [
                'start_time' => '16:00:00',
                'end_time' => '23:00:00',
                'crosses_midnight' => false,
                'break_minutes' => 60,
                'late_tolerance_minutes' => 10,
                'early_leave_tolerance_minutes' => 5,
                'overtime_tolerance_minutes' => 0,
                'color' => '#f97316',
                'is_active' => true,
            ],
        );
    }
}
