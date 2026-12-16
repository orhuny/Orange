<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Audit\Services\AuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class VerifyAuditLogCommand extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Check the audit log hash chain: every entry must follow the one before it and match its own hash';

    public function handle(AuditTrail $trail): int
    {
        $result = $trail->verify();

        if ($result['broken_at'] !== null) {
            Log::critical('audit.chain_broken', $result);
            $this->error("audit:verify: the chain breaks at entry #{$result['broken_at']}: {$result['reason']}. {$result['checked']} entries before it are intact.");

            return self::FAILURE;
        }

        $this->info("audit:verify: {$result['checked']} entries, chain intact.");

        return self::SUCCESS;
    }
}
