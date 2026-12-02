<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StudentVerificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public int $minutes = 10
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'رمز التحقق — '.config('app.name'),
        );
    }

    public function content(): Content
    {
        $minutesLabel = $this->minutes === 5 ? 'خمس دقائق' : 'عشر دقائق';

        return new Content(
            html: 'emails.student.verification',
            text: 'emails.student.verification-text',
            with: [
                'code' => $this->code,
                'minutesLabel' => $minutesLabel,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
