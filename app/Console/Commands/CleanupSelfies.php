<?php

namespace App\Console\Commands;

use App\Models\AttendancePunch;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupSelfies extends Command
{
    protected $signature = 'attendance:cleanup-selfies';

    protected $description = 'Hapus berkas selfie yang melewati masa retensi';

    public function handle(): int
    {
        $retention = (int) Setting::get('selfie_retention_days', 90);
        $cutoff = now('UTC')->subDays($retention);
        $deleted = 0;

        AttendancePunch::query()
            ->whereNotNull('selfie_path')
            ->where('punched_at', '<', $cutoff)
            ->chunkById(200, function ($punches) use (&$deleted) {
                foreach ($punches as $punch) {
                    if ($punch->selfie_path && Storage::disk('local')->exists($punch->selfie_path)) {
                        Storage::disk('local')->delete($punch->selfie_path);
                        $deleted++;
                    }
                    $punch->update(['selfie_path' => null]);
                }
            });

        $this->info("Selfie dihapus: {$deleted}. Retensi {$retention} hari.");

        return self::SUCCESS;
    }
}
