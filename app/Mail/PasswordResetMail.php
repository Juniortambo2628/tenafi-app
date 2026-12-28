<?php

namespace App\Mail;

use App\Models\Setting;
use App\Support\Brand;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The "forgot password" email, worded in Admin → Settings → Emails → Password Reset. */
class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ?string $name, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your password - '.Brand::name());
    }

    public function content(): Content
    {
        return new Content(view: 'emails.password-reset', with: [
            'heading' => strip_tags($this->fill((string) Setting::getValue('forgot_password_email_heading', ''), false)),
            'body' => $this->fill((string) Setting::getValue('forgot_password_email_body', ''), true),
            'minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
        ]);
    }

    /** Puts the {{Name}}, {{Reset URL}} and {{Business Name}} in. The body is HTML, so what goes into it is escaped. */
    private function fill(string $text, bool $html): string
    {
        $values = ['name' => $this->name ?: 'there', 'reset url' => $this->url, 'business name' => Brand::name()];

        return preg_replace_callback('/\{\{(.+?)\}\}/s', function ($m) use ($values, $html) {
            $value = $values[strtolower(trim(strip_tags(html_entity_decode($m[1]))))] ?? '';

            return $html ? e($value) : $value;
        }, $text);
    }
}
