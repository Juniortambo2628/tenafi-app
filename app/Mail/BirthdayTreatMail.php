<?php

namespace App\Mail;

use App\Models\Campaign;
use App\Models\Guest;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** The business's birthday treat by email, in its own name and colours, as its campaigns are. */
class BirthdayTreatMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Guest $guest) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), "{$this->guest->property->name} via ".Brand::name()),
            subject: $this->subjectLine(),
        );
    }

    public function content(): Content
    {
        $campaign = new Campaign(['type' => 'email', 'subject' => $this->subjectLine(), 'content' => $this->guest->property->birthday_offer]);

        return new Content(view: 'emails.campaign', with: [
            ...CampaignEmail::viewData($campaign, $this->guest),
            'unsubscribeUrl' => URL::signedRoute('reviews.unsubscribe', ['token' => $this->guest->messageToken()]),
        ]);
    }

    private function subjectLine(): string
    {
        return "Happy birthday from {$this->guest->property->name}";
    }
}
