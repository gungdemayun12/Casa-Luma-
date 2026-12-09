<?php

namespace Tests\Feature\Workflow;

use App\Enums\RequestStatus;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesHadirWorld;
use Tests\TestCase;

/**
 * Konkurensi nyata di MySQL.
 *
 * Tes lain memakai SQLite yang mengabaikan `FOR UPDATE`, sehingga tidak dapat
 * membuktikan perilaku penguncian. Di sini dua proses PHP terpisah menabrak
 * baris pengajuan yang sama secara bersamaan; setiap proses memakai koneksi
 * MySQL sendiri, persis seperti dua pengguna menekan tombol pada waktu sama.
 *
 * Tes dilewati (skipped) bila koneksi bukan MySQL, agar suite SQLite tetap
 * dapat dijalankan tanpa server database.
 */
class RealConcurrencyMysqlTest extends TestCase
{
    use CreatesHadirWorld;

    // Bukan RefreshDatabase: tes ini membungkus dirinya dalam transaksi, sehingga
    // proses worker tidak akan pernah melihat data yang dibuat. Migrasi ulang
    // per tes membuat baris benar-benar ter-commit dan terlihat oleh worker.
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Konkurensi nyata hanya diuji pada MySQL.');
        }

        $this->setUpHadirWorld();
    }

    public function test_two_parallel_approvals_produce_exactly_one_winner(): void
    {
        $leave = $this->makeLeave('2026-06-01');
        $marker = tempnam(sys_get_temp_dir(), 'hadir-effect-');

        // Dua proses berbeda, satu menyetujui dan satu menolak baris yang sama.
        $jobs = [
            ['leave', $leave->id, 'approved'],
            ['leave', $leave->id, 'rejected'],
        ];
        $results = $this->runParallel($jobs, $marker);

        $this->assertSame(
            1,
            count(array_filter($results, fn (string $r) => $r === 'WON')),
            'Tepat satu proses boleh memenangkan transisi. Hasil: '.json_encode($results)
        );

        // Efek samping hanya berjalan untuk pemenang.
        $effects = array_values(array_filter(array_map('trim', file($marker) ?: [])));
        $this->assertCount(1, $effects, 'Efek samping tidak boleh berjalan dua kali.');

        // Status tersimpan harus konsisten dengan pemenang, tidak campur.
        $winnerIndex = (int) array_search('WON', $results, true);
        $expected = $jobs[$winnerIndex][2] === 'approved' ? RequestStatus::Approved : RequestStatus::Rejected;

        $this->assertSame($expected, $leave->fresh()->status);

        // Keputusan yang kalah tidak boleh meninggalkan jejaknya.
        if ($expected === RequestStatus::Rejected) {
            $this->assertNotNull($leave->fresh()->rejection_note);
        } else {
            $this->assertNull($leave->fresh()->rejection_note);
        }

        @unlink($marker);
    }

    public function test_repeated_parallel_runs_never_double_apply(): void
    {
        // Diulang agar kebetulan penjadwalan tidak membuat tes lulus secara acak.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $leave = $this->makeLeave('2026-06-0'.($attempt + 2));
            $marker = tempnam(sys_get_temp_dir(), 'hadir-effect-');

            $results = $this->runParallel([
                ['leave', $leave->id, 'approved'],
                ['leave', $leave->id, 'approved'],
            ], $marker);

            $this->assertSame(1, count(array_filter($results, fn (string $r) => $r === 'WON')), 'Putaran '.$attempt);
            $this->assertCount(1, array_filter(array_map('trim', file($marker) ?: [])), 'Efek ganda pada putaran '.$attempt);

            @unlink($marker);
        }
    }

    /**
     * Jalankan beberapa worker PHP secara bersamaan dan kembalikan keluarannya.
     *
     * @param  array<int, array{0: string, 1: int, 2: string}>  $jobs
     * @return array<int, string>
     */
    private function runParallel(array $jobs, string $marker): array
    {
        $php = PHP_BINARY;
        $script = base_path('tests/Support/transition-worker.php');
        $processes = [];
        $pipes = [];

        foreach ($jobs as $index => [$model, $id, $target]) {
            $command = [$php, $script, $model, (string) $id, $target, $marker];

            $processes[$index] = proc_open(
                $command,
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$index],
                base_path(),
                $this->workerEnvironment(),
            );
        }

        $results = [];

        foreach ($processes as $index => $process) {
            $output = stream_get_contents($pipes[$index][1]);
            $errors = stream_get_contents($pipes[$index][2]);
            fclose($pipes[$index][1]);
            fclose($pipes[$index][2]);
            proc_close($process);

            $results[$index] = trim($output) !== '' ? trim($output) : 'ERROR:'.trim($errors);
        }

        return $results;
    }

    /**
     * Lingkungan worker harus memakai database MySQL yang sama dengan tes.
     *
     * `proc_open` mengganti seluruh lingkungan bila argumen env diberikan, dan
     * di Windows itu menghapus PATH serta variabel sistem lain. Lingkungan induk
     * karena itu digabung lebih dulu.
     *
     * @return array<string, string>
     */
    private function workerEnvironment(): array
    {
        $config = config('database.connections.mysql');

        $inherited = [];
        foreach (getenv() as $key => $value) {
            if (is_string($value)) {
                $inherited[$key] = $value;
            }
        }

        return array_merge($inherited, [
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) $config['host'],
            'DB_PORT' => (string) $config['port'],
            'DB_DATABASE' => (string) $config['database'],
            'DB_USERNAME' => (string) $config['username'],
            'DB_PASSWORD' => (string) $config['password'],
            'DB_URL' => '',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ]);
    }

    private function makeLeave(string $date): LeaveRequest
    {
        $type = LeaveType::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Cuti Tahunan'],
            ['is_paid' => true, 'is_active' => true],
        );

        return LeaveRequest::query()->create([
            'employee_id' => $this->teammate->id,
            'leave_type_id' => $type->id,
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Keperluan keluarga yang tidak dapat ditunda.',
            'status' => RequestStatus::Pending->value,
        ]);
    }
}
