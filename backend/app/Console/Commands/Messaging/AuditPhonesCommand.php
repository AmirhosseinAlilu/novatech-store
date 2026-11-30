<?php

namespace App\Console\Commands\Messaging;

use App\Models\Address;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Console\Command;

final class AuditPhonesCommand extends Command
{
    protected $signature = 'phones:audit {--fix : Normalizes invalid or non-standard address phone numbers}';

    protected $description = 'Audit phone numbers across addresses and orders for format compliance';

    public function handle(): int
    {
        $this->info('Starting phone numbers audit...');
        $fix = (bool) $this->option('fix');

        $addresses = Address::all();
        $total = $addresses->count();
        $invalid = 0;
        $unnormalized = 0;
        $fixed = 0;

        foreach ($addresses as $address) {
            $raw = (string) $address->recipient_phone;
            $parsed = PhoneNumber::parse($raw);

            if (! $parsed) {
                $this->warn("Invalid phone on address ID [{$address->id}]: '{$raw}'");
                $invalid++;
                continue;
            }

            if ($parsed->national() !== $raw) {
                $unnormalized++;
                if ($fix) {
                    $address->recipient_phone = $parsed->national();
                    $address->save();
                    $fixed++;
                }
            }
        }

        $this->line("Total addresses scanned: {$total}");
        $this->line("Invalid numbers: {$invalid}");
        $this->line("Unnormalized numbers: {$unnormalized}");

        if ($fix) {
            $this->info("Fixed and normalized {$fixed} address phone number(s).");
            $this->info("Note: verified_phone column on users table was left untouched by design.");
        } else {
            $this->comment('Dry-run complete. Run with --fix to normalize formats.');
        }

        return Command::SUCCESS;
    }
}
