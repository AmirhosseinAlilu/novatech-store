<?php

namespace App\Console\Commands;

use App\Mail\TestEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class MailTestCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mail:test
                            {to : Recipient email address}
                            {--subject=NovaTech Store Test Email : Subject of the test email}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a test email to verify production mailer configuration without leaking credentials';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $to = (string) $this->argument('to');
        $subject = (string) $this->option('subject');

        $messages = [
            'email.required' => 'Recipient email address is required.',
            'email.email' => 'The provided email address format is invalid.',
            'email.max' => 'The email address exceeds the maximum allowed length.',
        ];

        $rules = ['email' => ['required', 'string', 'email:rfc,dns', 'max:255']];

        // In local or test environments, allow standard email validation without strict DNS lookup
        if (app()->environment('local', 'testing')) {
            $rules = ['email' => ['required', 'string', 'email', 'max:255']];
        }

        $validator = Validator::make(['email' => $to], $rules, $messages);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error("Error: {$error}");
            }
            return self::FAILURE;
        }

        $mailer = (string) config('mail.default', 'smtp');
        $fromAddress = (string) config('mail.from.address', 'noreply@example.com');
        $fromName = (string) config('mail.from.name', config('app.name', 'NovaTech Store'));
        $maskedTo = $this->maskEmail($to);

        $this->info('Sending test email...');
        $this->line(" - Mailer driver: {$mailer}");
        $this->line(" - From: {$fromName} <{$fromAddress}>");
        $this->line(" - To: {$maskedTo}");

        $startedAt = microtime(true);

        try {
            Log::info('mail:test initiated', [
                'mailer' => $mailer,
                'recipient_masked' => $maskedTo,
            ]);

            Mail::to($to)->send(new TestEmail(
                testSubject: $subject,
                sentAt: now()->toIso8601String(),
                appEnv: app()->environment(),
            ));

            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            Log::info('mail:test succeeded', [
                'mailer' => $mailer,
                'recipient_masked' => $maskedTo,
                'duration_ms' => $durationMs,
            ]);

            $this->info("Test email sent successfully in {$durationMs} ms.");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            Log::error('mail:test failed', [
                'mailer' => $mailer,
                'recipient_masked' => $maskedTo,
                'duration_ms' => $durationMs,
                'error_message' => $e->getMessage(),
            ]);

            $this->error("Failed to send test email ({$durationMs}ms):");
            $this->line('Error message: ' . $e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Mask email address for logging and terminal output.
     */
    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }

        $local = $parts[0];
        $domain = $parts[1];

        if (mb_strlen($local) <= 2) {
            $maskedLocal = mb_substr($local, 0, 1) . '*';
        } else {
            $maskedLocal = mb_substr($local, 0, 1) . str_repeat('*', max(1, mb_strlen($local) - 2)) . mb_substr($local, -1);
        }

        return $maskedLocal . '@' . $domain;
    }
}
