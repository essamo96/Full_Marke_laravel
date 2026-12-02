<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StudentNewDeviceMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{browser:string, time:string, ip:string}  $details
     */
    public function __construct(public array $details)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'تم اعتماد جهاز جديد على حسابك — '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.student.new-device',
            text: 'emails.student.new-device-text',
            with: $this->details,
        );
    }
}
