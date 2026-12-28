<?php

namespace App\Services;

use App\Models\CampaignRecipient;
use App\Models\MarketingEvent;

/**
 * Open and click tracking for campaigns. Each link in a message becomes a
 * short per-recipient link (/c/{token}/{n}); email adds an open pixel.
 * The first open or click per recipient is counted on the campaign.
 */
class CampaignLinks
{
    /** Links in plain text (WhatsApp, SMS). */
    private const TEXT_URL = '~https?://[^\s<>"\']+~i';

    /** Links in email HTML: href targets only, so images keep loading. */
    private const HREF_URL = '~(?<=href=["\'])https?://[^"\']+~i';

    /**
     * A campaign email's body as HTML. The studio writes plain text: it is
     * escaped, links become anchors and line breaks are kept. Content that is
     * already HTML (older campaigns) passes through unchanged.
     */
    public static function emailHtml(string $content): string
    {
        // Real markup only: "<3" or "a < b" in a plain message must still be escaped.
        if (preg_match('~</?(p|br|a|div|span|strong|b|em|i|ul|ol|li|h[1-6]|img|table)\b[^<>]*>~i', $content)) {
            return $content;
        }

        $html = preg_replace_callback('~https?://[^\s<>"\']+~i', function ($m) {
            $url = rtrim($m[0], '.,;:!?)');

            return '<a href="'.$url.'">'.$url.'</a>'.substr($m[0], strlen($url));
        }, e($content));

        return nl2br($html, false);
    }

    /**
     * Swap every link for the recipient's tracked link, and keep where each went.
     */
    public static function track(string $content, CampaignRecipient $recipient, bool $html = false): string
    {
        $n = 0;
        $recipient->update(['links' => static::links($content, $html)]);

        return preg_replace_callback($html ? self::HREF_URL : self::TEXT_URL, function () use (&$n, $recipient) {
            return route('campaigns.click', ['token' => $recipient->token, 'n' => $n++]);
        }, $content);
    }

    /** Where link number $n in this guest's message goes: as sent, whatever the campaign says now. */
    public static function target(CampaignRecipient $recipient, int $n): ?string
    {
        $links = $recipient->links ?? static::all($recipient->campaign->content, $recipient->campaign->type === 'email');

        return ($links[$n] ?? null) ?: null;
    }

    /**
     * The links in a campaign's message, in order. Emails are tracked on their
     * rendered HTML, so theirs are found there too.
     *
     * @return list<string>
     */
    public static function all(?string $content, bool $email): array
    {
        return static::links($email ? static::emailHtml($content ?? '') : ($content ?? ''), $email);
    }

    /** @return list<string> */
    private static function links(string $content, bool $html): array
    {
        preg_match_all($html ? self::HREF_URL : self::TEXT_URL, $content, $matches);

        return array_map('html_entity_decode', $matches[0]);
    }

    public static function pixel(CampaignRecipient $recipient): string
    {
        return route('campaigns.open', $recipient->token);
    }

    public static function recordClick(CampaignRecipient $recipient): void
    {
        // A click also proves the message was opened.
        static::recordOpen($recipient);
        static::recordOnce($recipient, 'clicked_at', 'clicked', 'total_clicked');
    }

    public static function recordOpen(CampaignRecipient $recipient): void
    {
        static::recordOnce($recipient, 'opened_at', 'opened', 'total_opened');
    }

    private static function recordOnce(CampaignRecipient $recipient, string $column, string $event, string $counter): void
    {
        // Atomic: only the request that flips the column counts it.
        $updated = CampaignRecipient::whereKey($recipient->id)->whereNull($column)->update([$column => now()]);

        if ($updated) {
            MarketingEvent::create(['campaign_id' => $recipient->campaign_id, 'guest_id' => $recipient->guest_id, 'event_type' => $event]);
            $recipient->campaign()->increment($counter);
        }
    }
}
