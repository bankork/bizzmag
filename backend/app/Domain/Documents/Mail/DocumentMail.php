<?php

namespace App\Domain\Documents\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An invoice or receipt by email: a short message and the PDF, nothing
 * else about the customer or staff (SRS P5 security, INT-002).
 */
final class DocumentMail extends Mailable
{
    public function __construct(
        public readonly string $title,
        public readonly string $businessName,
        public readonly string $customerName,
        private readonly string $pdf,
        private readonly string $filename,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->title} from {$this->businessName}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.document');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->filename)->withMime('application/pdf')];
    }
}
