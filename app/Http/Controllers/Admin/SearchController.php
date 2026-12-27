<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessPoint;
use App\Models\Event;
use App\Models\Guest;
use App\Models\LandingSection;
use App\Models\PolicyDocument;
use App\Models\Property;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:1|max:100',
        ]);

        $query = $request->input('q');
        $user = $request->user();
        $role = $user->role;
        $results = [];

        if ($role === 'admin') {
            $results = $this->searchAdmin($query);
        } elseif ($role === 'host') {
            $results = $this->searchHost($query, $user);
        } elseif ($role === 'staff') {
            $results = $this->searchStaff($query);
        }

        return response()->json([
            'results' => $results,
            'query' => $query,
        ]);
    }

    private function searchAdmin(string $query): array
    {
        $results = [];

        // Hosts are users too: each opens on its own page.
        $this->matching(User::query(), ['first_name', 'last_name', 'email'], $query)
            ->limit(10)
            ->get()
            ->each(function ($user) use (&$results) {
                $host = $user->isHost();
                $results[] = [
                    'id' => $user->id,
                    'title' => "{$user->first_name} {$user->last_name}",
                    'subtitle' => $user->email,
                    'type' => $host ? 'host' : 'user',
                    'icon' => $host ? 'building' : 'user',
                    'url' => route($host ? 'admin.hosts.show' : 'admin.users.show', $user->id),
                ];
            });

        $this->matching(Registration::query(), ['first_name', 'last_name', 'email'], $query)
            ->limit(5)
            ->get()
            ->each(function ($reg) use (&$results) {
                $results[] = [
                    'id' => $reg->id,
                    'title' => "{$reg->first_name} {$reg->last_name}",
                    'subtitle' => $reg->email,
                    'type' => 'registration',
                    'icon' => 'clipboard',
                    'url' => route('admin.registrations.index'),
                ];
            });

        $this->matching(Property::query(), ['name', 'address'], $query)
            ->limit(5)
            ->get()
            ->each(function ($property) use (&$results) {
                $results[] = [
                    'id' => $property->id,
                    'title' => $property->name,
                    'subtitle' => $property->address,
                    'type' => 'property',
                    'icon' => 'home',
                    'url' => route('admin.hosts.show', $property->user_id),
                ];
            });

        $this->matching(Guest::query(), ['first_name', 'last_name', 'email'], $query)
            ->limit(5)
            ->get()
            ->each(function ($guest) use (&$results) {
                $results[] = [
                    'id' => $guest->id,
                    'title' => "{$guest->first_name} {$guest->last_name}",
                    'subtitle' => $guest->email,
                    'type' => 'guest',
                    'icon' => 'users',
                    'url' => route('admin.users.index'),
                ];
            });

        $this->matching(PolicyDocument::query(), ['title'], $query)
            ->limit(5)
            ->get()
            ->each(function ($policy) use (&$results) {
                $results[] = [
                    'id' => $policy->id,
                    'title' => $policy->title,
                    'subtitle' => $policy->category,
                    'type' => 'policy',
                    'icon' => 'file',
                    'url' => route('admin.policies.index'),
                ];
            });

        $this->matching(LandingSection::query(), ['title', 'section_key'], $query)
            ->limit(3)
            ->get()
            ->each(function ($section) use (&$results) {
                $results[] = [
                    'id' => $section->id,
                    'title' => $section->title,
                    'subtitle' => $section->section_key,
                    'type' => 'landing_section',
                    'icon' => 'globe',
                    'url' => route('admin.landing.index'),
                ];
            });

        return $results;
    }

    private function searchHost(string $query, User $user): array
    {
        $results = [];
        // An owner's sites, or a team member's assigned ones.
        $propertyIds = $user->propertyIds();

        $this->matching(Guest::whereIn('property_id', $propertyIds), ['first_name', 'last_name', 'email'], $query)
            ->limit(10)
            ->get()
            ->each(function ($guest) use (&$results) {
                $results[] = [
                    'id' => $guest->id,
                    'title' => "{$guest->first_name} {$guest->last_name}",
                    'subtitle' => $guest->email,
                    'type' => 'guest',
                    'icon' => 'users',
                    'url' => route('host.guests.show', $guest->id),
                ];
            });

        $this->matching($user->sites(), ['name', 'address', 'wifi_ssid'], $query)
            ->limit(5)
            ->get()
            ->each(function ($property) use (&$results) {
                $results[] = [
                    'id' => $property->id,
                    'title' => $property->name,
                    'subtitle' => $property->address,
                    'type' => 'property',
                    'icon' => 'home',
                    'url' => route('host.properties.show', $property->id),
                ];
            });

        $this->matching(AccessPoint::whereIn('property_id', $propertyIds)->with('property:id,name'), ['name', 'mac_address'], $query)
            ->limit(5)
            ->get()
            ->each(function ($accessPoint) use (&$results) {
                $results[] = [
                    'id' => $accessPoint->id,
                    'title' => $accessPoint->name,
                    'subtitle' => $accessPoint->property?->name,
                    'type' => 'access_point',
                    'icon' => 'wifi',
                    'url' => route('host.access-points.show', $accessPoint->id),
                ];
            });

        // Events are only for event accounts and their teams, as on their page.
        if ($user->isEventAccount() || $user->accountOwner()->isEventAccount()) {
            $this->matching(Event::whereIn('property_id', $propertyIds)->with('property:id,name'), ['name'], $query)
                ->latest('starts_on')
                ->limit(5)
                ->get()
                ->each(function ($event) use (&$results) {
                    $results[] = [
                        'id' => $event->id,
                        'title' => $event->name,
                        'subtitle' => collect([$event->starts_on?->format('j M Y'), $event->property?->name])->filter()->implode(', '),
                        'type' => 'event',
                        'icon' => 'calendar',
                        'url' => route('host.events.show', $event->id),
                    ];
                });
        }

        return $results;
    }

    /**
     * Records with every word of the query somewhere in the fields, in any
     * order, so a first and a last name together find someone.
     */
    private function matching(Builder $records, array $fields, string $query): Builder
    {
        foreach (preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $records->whereAny($fields, 'LIKE', "%{$word}%");
        }

        return $records;
    }

    private function searchStaff(string $query): array
    {
        return [];
    }
}
