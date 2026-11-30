<?php

namespace App\Mail;

use App\Models\FormSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FormEsignRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public FormSubmission $submission,
        public string $signerName,
        public string $signingUrl,
        public string $formName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Please sign: '.$this->formName.' — '.config('app.agency_name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.form-esign-request',
            with: [
                'signerName' => $this->signerName,
                'signingUrl' => $this->signingUrl,
                'formName' => $this->formName,
            ],
        );
    }
}
