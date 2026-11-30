<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class TestEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $testSubject,
        public readonly string $sentAt,
        public readonly string $appEnv,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->testSubject,
        );
    }

    public function content(): Content
    {
        $storeName = e((string) config('app.name', 'NovaTech Store'));

        return new Content(
            htmlString: implode('<br>', [
                "<h2>Hello from {$storeName},</h2>",
                "<p>This is a test email sent to verify the {$storeName} email configuration.</p>",
                "<p><strong>Sent at:</strong> {$this->sentAt}</p>",
                "<p><strong>Environment:</strong> {$this->appEnv}</p>",
                '<p>If you received this message, your email service configuration is working properly.</p>',
            ]),
        );
    }
}
