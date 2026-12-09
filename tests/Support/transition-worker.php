<?php

/**
 * Worker proses terpisah untuk membuktikan penguncian baris MySQL.
 *
 * Dipakai oleh RealConcurrencyMysqlTest: dua proses PHP dijalankan bersamaan
 * dan menabrak baris yang sama. Karena tiap proses punya koneksi MySQL sendiri,
 * hanya `SELECT ... FOR UPDATE` + compare-and-set yang dapat mencegah dua
 * keputusan sah atas satu pengajuan.
 *
 * Argumen: <model> <id> <status tujuan> <marker_file>
 */

use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Support\Workflow\StatusTransition;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $model, $id, $target, $markerFile] = $argv + [null, null, null, null, null];

$modelClass = match ($model) {
    'leave' => LeaveRequest::class,
    'overtime' => OvertimeRequest::class,
    'correction' => AttendanceCorrection::class,
    default => exit(2),
};

$record = $modelClass::query()->findOrFail((int) $id);

$attributes = $target === 'approved'
    ? ['approved_at' => now('UTC')]
    : ['rejection_note' => 'Ditolak oleh '.getmypid().'.'];

try {
    $result = StatusTransition::run($record, ['pending'], $target, $attributes, function () use ($markerFile): void {
        // Penanda efek samping: hanya boleh ada SATU baris untuk efek yang menang.
        file_put_contents($markerFile, getmypid().PHP_EOL, FILE_APPEND | LOCK_EX);
    });

    echo $result === null ? 'LOST' : 'WON';
} catch (Throwable $exception) {
    echo StatusTransition::lost($exception) ? 'LOST' : 'ERROR:'.$exception->getMessage();
}
