<?php

namespace App\Console\Commands\Messaging;

use App\Models\Messaging\OtpChallenge;
use App\Models\Messaging\SmsMessage;
use Illuminate\Console\Command;

final class PruneMessagingCommand extends Command
{
    protected $signature = 'messaging:prune';

    protected $description = 'Prune expired OTP challenges and old SMS message logs while strictly preserving consent and suppression ledgers';

    public function handle(): int
    {
        $this->info('Starting messaging pruning...');

        // 1. Prune OTP challenges older than 7 days
        $challengesCutoff = now()->subDays(7);
        $deletedChallenges = OtpChallenge::where('created_at', '<', $challengesCutoff)->delete();
        $this->line("Pruned {$deletedChallenges} OTP challenge(s) older than 7 days.");

        // 2. Prune SMS message logs older than 180 days
        $smsCutoff = now()->subDays(180);
        $deletedSms = SmsMessage::where('created_at', '<', $smsCutoff)->delete();
        $this->line("Pruned {$deletedSms} SMS message(s) older than 180 days.");

        $this->info('Pruning complete. Note: Communication consent ledger and suppression records are never pruned.');

        return Command::SUCCESS;
    }
}
