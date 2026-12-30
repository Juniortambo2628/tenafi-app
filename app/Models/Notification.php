<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    protected $table = 'app_notifications';

    protected $fillable = [
        'user_id',
        'type',
        'category',
        'title',
        'message',
        'data',
        'is_read',
        'is_archived',
        'expires_at',
    ];

    protected $casts = [
        'data' => 'array',
        'is_read' => 'boolean',
        'is_archived' => 'boolean',
        'expires_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The page this is about, or null when there is none: a notice with no
     * page of its own, or a property that has since left the account.
     */
    public function linkFor(User $user): ?string
    {
        $data = $this->data ?? [];

        if ($user->isAdmin()) {
            return match ($this->type) {
                'signup_received' => route('admin.registrations.index', absolute: false),
                'event_quote_requested' => route('admin.event-quotes.index', absolute: false),
                default => null,
            };
        }

        if (! $user->isHost()) {
            return null;
        }

        if (isset($data['property_id'])) {
            return match (true) {
                ! in_array($data['property_id'], $user->propertyIds()) => null,
                isset($data['order_id']) => route('host.orders.show', $data['order_id'], false),
                default => route('host.properties.show', $data['property_id'], false),
            };
        }

        return match ($this->type) {
            'campaign_completed' => isset($data['campaign_id']) ? route('host.marketing.analytics', $data['campaign_id'], false) : null,
            'event_quoted' => isset($data['event_id']) ? route('host.events.show', $data['event_id'], false) : null,
            default => null,
        };
    }
}
