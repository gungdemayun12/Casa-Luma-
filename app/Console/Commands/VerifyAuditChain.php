<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class VerifyAuditChain extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Verifikasi rantai hash audit log';

    public function handle(): int
    {
        $valid = AuditLog::verifyChain();

        if (! $valid) {
            Log::critical('Audit log hash chain verification failed.');
            $this->error('Rantai hash audit log RUSAK.');

            return self::FAILURE;
        }

        $this->info('Rantai hash audit log valid.');

        return self::SUCCESS;
    }
}
