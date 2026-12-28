<?php

namespace App\Services;

use App\Models\AccessPoint;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use App\Models\WifiEvent;
use App\Services\Unifi\UnifiService;
use Illuminate\Support\Facades\Log;

/**
 * Outage and occupancy alerts for hosts (alerts:check, every 5 minutes).
 *
 * Outage: the UniFi controller says an access point is offline, and it hasn't
 * been seen for OUTAGE_MINUTES. The host hears once when it drops and once when
 * it's back. A quiet venue isn't an outage: with no word from the controller
 * nobody is told anything, and if the controller itself can't be reached the
 * admins hear, once.
 *
 * Occupancy: rental hosts set a guest limit per property (occupancy
 * threshold). More distinct guests connecting within OCCUPANCY_HOURS than
 * that is an early warning for parties or extra guests, sent at most once
 * a day.
 */
class PropertyMonitorService
{
    public const OUTAGE_MINUTES = 10;

    /** With no word from a controller, an access point nobody has used for this long isn't called online. */
    public const QUIET_HOURS = 24;

    public const OCCUPANCY_HOURS = 12;

    /** @var list<string> the access points (MAC) the controller answered for in this check */
    private array $reported = [];

    public function __construct(
        protected HostAlertService $alerts,
        protected UnifiService $unifi,
    ) {}

    /**
     * @return array{synced: int, outages: int, recovered: int, occupancy: int}
     */
    public function check(): array
    {
        return [
            'synced' => $this->syncFromUnifi(),
            ...$this->checkOutages(),
            'occupancy' => $this->checkOccupancy(),
        ];
    }

    /**
     * Refresh AP status from the controller. Returns how many APs matched.
     */
    public function syncFromUnifi(): int
    {
        $this->reported = [];

        if (! $this->unifi->isConfigured()) {
            return 0;
        }

        try {
            $devices = collect($this->unifi->devices())->keyBy('mac');
        } catch (\Throwable $e) {
            Log::warning('Outage check could not reach UniFi: '.$e->getMessage());
            // Logged at most once an hour while it keeps failing (the check runs every 5 minutes).
            if (! WifiEvent::where('type', 'device_sync_failed')->where('created_at', '>=', now()->subHour())->exists()) {
                WifiEvent::record('device_sync_failed', 'The access point check couldn\'t reach the controller: '.UnifiService::shortError($e->getMessage()), [], 'error');
            }
            $this->controllerUnreachable();

            return 0;
        }

        Setting::setValue('unifi_last_sync_at', now()->toIso8601String(), 'unifi');
        $this->controllerReached();

        $synced = 0;
        AccessPoint::with('property:id,name')->whereIn('mac_address', $devices->keys())->each(function (AccessPoint $ap) use ($devices, &$synced) {
            $device = $devices[$ap->mac_address];
            $status = $device['online'] ? 'online' : 'offline';
            if ($ap->status !== $status && in_array($ap->status, ['online', 'offline'], true)) {
                WifiEvent::record($status === 'online' ? 'ap_online' : 'ap_offline',
                    "{$ap->name} at {$ap->property?->name} is ".($status === 'online' ? 'back online.' : 'offline.'),
                    ['ap' => $ap->mac_address], $status === 'online' ? 'info' : 'warning', $ap->property_id);
            }
            $ap->update([
                'status' => $status,
                'last_seen' => $device['online'] ? now() : ($device['last_seen'] ?? $ap->last_seen),
                'connected_clients_count' => $device['clients'],
            ]);
            $this->reported[] = $ap->mac_address;
            $synced++;
        });

        return $synced;
    }

    /**
     * @return array{outages: int, recovered: int}
     */
    public function checkOutages(): array
    {
        $cutoff = now()->subMinutes(self::OUTAGE_MINUTES);
        $outages = $recovered = 0;

        AccessPoint::with('property.host')->whereHas('property')->whereNotNull('last_seen')->each(function (AccessPoint $ap) use ($cutoff, &$outages, &$recovered) {
            $down = $ap->status === 'offline' && $ap->last_seen->lt($cutoff) && in_array($ap->mac_address, $this->reported, true);
            $place = $ap->property->name;

            if ($down && ! $ap->outage_alerted_at) {
                $this->alerts->send($ap->property, 'outage_alert', 'WiFi is down',
                    "The WiFi at {$place} ({$ap->name}) has been offline since {$ap->last_seen->timezone('Africa/Nairobi')->format('H:i')}. Guests can't connect until it's back.");
                $ap->update(['outage_alerted_at' => now()]);
                $outages++;
            } elseif ($ap->status === 'online' && $ap->outage_alerted_at) {
                $this->alerts->send($ap->property, 'outage_resolved', 'WiFi is back',
                    "The WiFi at {$place} ({$ap->name}) is back online after {$ap->outage_alerted_at->diffForHumans(null, true)}.");
                $ap->update(['outage_alerted_at' => null]);
                $recovered++;
            }
        });

        AccessPoint::where('status', 'online')
            ->whereNotIn('mac_address', $this->reported)
            ->where('last_seen', '<', now()->subHours(self::QUIET_HOURS))
            ->update(['status' => 'offline']);

        return ['outages' => $outages, 'recovered' => $recovered];
    }

    /** Tell the admins, once, when the controller has been out of reach for a while (one missed check is nothing). */
    private function controllerUnreachable(): void
    {
        $since = Setting::getValue('unifi_unreachable_since');

        if (! $since) {
            Setting::setValue('unifi_unreachable_since', now()->toIso8601String(), 'unifi');
        } elseif (! Setting::getValue('unifi_unreachable_told') && now()->subMinutes(self::OUTAGE_MINUTES)->gte($since)) {
            Setting::setValue('unifi_unreachable_told', '1', 'unifi');
            $this->alerts->sendToAdmins('The WiFi controller can\'t be reached',
                'TenaFi hasn\'t been able to reach the UniFi controller for '.self::OUTAGE_MINUTES.' minutes or more. Until it can, hosts won\'t be told about access points going down. Admin -> WiFi Portal -> Logs shows the reason.');
        }
    }

    private function controllerReached(): void
    {
        if (Setting::getValue('unifi_unreachable_told')) {
            $this->alerts->sendToAdmins('The WiFi controller is back', 'TenaFi can reach the UniFi controller again, and hosts are told about outages as usual.');
        }
        foreach (['unifi_unreachable_since', 'unifi_unreachable_told'] as $key) {
            if (Setting::getValue($key)) {
                Setting::setValue($key, '', 'unifi');
            }
        }
    }

    public function checkOccupancy(): int
    {
        $alerted = 0;

        Property::with('host')
            ->whereHas('host', fn ($q) => $q->where('account_type', User::ACCOUNT_HOST))
            ->where('occupancy_threshold', '>', 0)
            ->where(fn ($q) => $q->whereNull('occupancy_alerted_at')->orWhere('occupancy_alerted_at', '<', now()->subDay()))
            ->each(function (Property $property) use (&$alerted) {
                $people = Guest::where('property_id', $property->id)
                    ->where('last_connected', '>=', now()->subHours(self::OCCUPANCY_HOURS))
                    ->count();

                if ($people > $property->occupancy_threshold) {
                    $this->alerts->send($property, 'occupancy_alert', 'More guests than expected',
                        "{$people} people have connected to the WiFi at {$property->name} in the last ".self::OCCUPANCY_HOURS." hours. Your limit is {$property->occupancy_threshold}.");
                    $property->update(['occupancy_alerted_at' => now()]);
                    $alerted++;
                }
            });

        return $alerted;
    }
}
