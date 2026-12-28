<?php

namespace App\Http\Controllers;

use App\Mail\CampaignEmail;
use App\Models\Campaign;
use App\Models\Event;
use App\Models\Guest;
use App\Models\MarketingEvent;
use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Services\CampaignAutomation;
use App\Services\CampaignDispatcher;
use App\Services\MarketingInsights;
use App\Services\Messaging\Messenger;
use App\Support\LocalTime;
use App\Support\SplashDesign;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MarketingController extends Controller
{
    /**
     * Display the marketing campaign dashboard.
     */
    public function index()
    {
        $propertyIds = Auth::user()->properties()->pluck('id');

        $campaigns = Campaign::whereIn('user_id', [Auth::id()])
            ->orWhereIn('property_id', $propertyIds)
            ->withMax('recipients', 'created_at')
            ->latest()
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => ['whatsapp' => 'WhatsApp', 'sms' => 'SMS'][$c->type] ?? ucfirst($c->type),
                'status' => ucfirst($c->status),
                'performance' => $c->total_sent > 0
                    ? $c->open_rate.'% Open rate'
                    : '-',
                'sent' => $c->total_sent > 0,
                'last_sent' => $c->total_sent > 0 ? $this->ago($c->recipients_max_created_at ?? $c->sent_at) : null,
            ]);

        $reachable = app(CampaignDispatcher::class)
            ->audienceQuery(new Campaign(['user_id' => Auth::id(), 'type' => 'whatsapp']))->count();

        $totalSent = Campaign::where('user_id', Auth::id())->sum('total_sent');
        $totalOpened = Campaign::where('user_id', Auth::id())->sum('total_opened');
        $totalClicked = Campaign::where('user_id', Auth::id())->sum('total_clicked');

        return Inertia::render('Host/Marketing/Index', [
            'campaigns' => $campaigns,
            'stats' => [
                'totalSent' => $totalSent,
                'avgOpenRate' => $totalSent > 0 ? round(($totalOpened / $totalSent) * 100, 1).'%' : '0%',
                'clicks' => $totalClicked,
                'reachable' => $reachable,
            ],
            'messagesLeft' => AccountPlan::for(Auth::user())->messagesLeft(),
            'insights' => app(MarketingInsights::class)->forHost(Auth::user()),
            // Arrival and check-out are for rentals: nobody else has stays.
            'triggers' => collect(CampaignAutomation::TRIGGERS)
                ->when(Auth::user()->account_type !== User::ACCOUNT_HOST, fn ($all) => $all->diff(CampaignAutomation::STAY_TRIGGERS)->values())
                ->map(fn ($trigger) => [
                    'title' => $trigger,
                    'active' => Campaign::where('user_id', Auth::id())->where('status', 'active')->where('trigger_event', $trigger)->count(),
                ])->all(),
        ]);
    }

    /**
     * How many guests a draft campaign would reach (builder "Estimated reach").
     */
    public function estimate(Request $request, CampaignDispatcher $dispatcher)
    {
        $data = $request->validate([
            'type' => 'required|in:email,sms,whatsapp',
            'target_audience' => 'nullable|string|max:32',
            'audience_property_id' => 'nullable|integer',
            'audience_event_id' => ['nullable', 'integer', Rule::in($this->eventIds())],
            'audience_from' => 'nullable|date',
            'audience_to' => 'nullable|date',
        ]);

        $campaign = new Campaign($data + ['user_id' => Auth::id()]);

        return response()->json(['count' => $dispatcher->audienceQuery($campaign)->count()]);
    }

    /**
     * Show the campaign builder for creating a new campaign.
     */
    public function create()
    {
        return Inertia::render('Host/Marketing/Builder', $this->studioProps(null));
    }

    /**
     * Store a newly created campaign.
     */
    public function store(Request $request, CampaignAutomation $automation)
    {
        $validated = $request->validate($this->rules(required: true));

        $campaign = Campaign::create([
            ...$this->toSave($validated),
            'user_id' => Auth::id(),
            'status' => 'draft',
        ]);

        if ($request->boolean('launch')) {
            return $this->launch($campaign, $automation);
        }

        return redirect()->route('host.marketing.edit', $campaign->id)
            ->with('success', 'Draft saved.');
    }

    /**
     * Show the campaign builder for editing an existing campaign.
     */
    public function edit($id)
    {
        $campaign = Campaign::where('user_id', Auth::id())->findOrFail($id);

        return Inertia::render('Host/Marketing/Builder', $this->studioProps($campaign));
    }

    /**
     * Update the specified campaign.
     */
    public function update(Request $request, CampaignAutomation $automation, $id)
    {
        $campaign = Campaign::where('user_id', Auth::id())->findOrFail($id);

        $validated = $request->validate($this->rules() + [
            // Going live always runs through activate(), which queues the sends.
            'status' => 'sometimes|in:draft,paused,archived',
        ]);

        $campaign->update($this->toSave($validated));

        if ($request->boolean('launch') && $campaign->status !== 'active') {
            return $this->launch($campaign, $automation);
        }

        return redirect()->back()->with('success', 'Campaign saved.');
    }

    /**
     * The send time is picked in Kenyan time and stored in UTC.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function toSave(array $validated): array
    {
        if (array_key_exists('scheduled_at', $validated)) {
            $validated['scheduled_at'] = LocalTime::read($validated['scheduled_at']);
        }

        return collect($validated)->except('launch')->all();
    }

    /**
     * The campaign studio: properties, offers already written for the splash
     * pages (one tap to reuse), and which channels can actually send.
     *
     * @return array<string, mixed>
     */
    protected function studioProps(?Campaign $campaign): array
    {
        $properties = Auth::user()->properties()->orderBy('name')->get();
        $messenger = app(Messenger::class);

        return [
            'campaign' => $campaign ? [
                ...$campaign->toArray(),
                'scheduled_at' => $campaign->scheduled_at ? LocalTime::show($campaign->scheduled_at, 'Y-m-d\TH:i') : null,
            ] : null,
            'properties' => $properties->map->only(['id', 'name']),
            // Event accounts can aim a campaign at one event's attendees; ?event= preselects it.
            'events' => Event::forHost(Auth::user())->orderByDesc('starts_on')->get(['id', 'name', 'starts_on'])->map->only(['id', 'name']),
            'preselectEvent' => in_array((int) request()->query('event'), $this->eventIds(), true) ? (int) request()->query('event') : null,
            'splashOffers' => $properties->flatMap(fn ($p) => collect(SplashDesign::forProperty($p)['content']['offers'])
                ->map(fn ($o) => ['property_id' => $p->id, 'property' => $p->name] + $o))->values(),
            'channels' => [
                'email' => true,
                'whatsapp' => $messenger->canSend('whatsapp'),
                'sms' => $messenger->configured('sms'),
            ],
        ];
    }

    /**
     * Render an unsaved campaign email exactly as guests get it, for a sample guest.
     */
    public function preview(Request $request)
    {
        $data = $request->validate([
            'subject' => 'nullable|string|max:255',
            'name' => 'nullable|string|max:255',
            'content' => 'nullable|string|max:5000',
            'property_id' => ['nullable', 'integer', Rule::in(Auth::user()->propertyIds())],
        ]);

        $property = Auth::user()->properties()->find($data['property_id'] ?? null) ?? Auth::user()->properties()->first();
        $guest = new Guest(['first_name' => 'Wanjiru', 'last_name' => 'Kamau', 'email' => 'wanjiru@example.com']);
        $guest->setRelation('property', $property);
        $campaign = new Campaign(['type' => 'email', 'name' => $data['name'] ?? '', 'subject' => $data['subject'] ?? '', 'content' => $data['content'] ?? '']);

        return response()->view('emails.campaign', CampaignEmail::viewData($campaign, $guest));
    }

    /**
     * Shared by the studio's create and edit saves.
     *
     * @return array<string, mixed>
     */
    protected function rules(bool $required = false): array
    {
        $own = Rule::in(Auth::user()->propertyIds());
        $need = $required ? 'required' : 'sometimes';

        return [
            'name' => "{$need}|string|max:255",
            'type' => "{$need}|in:email,sms,whatsapp",
            'subject' => 'nullable|string|max:255',
            'content' => 'nullable|string|max:5000',
            'trigger_event' => ['nullable', Rule::in([...CampaignAutomation::TRIGGERS, CampaignAutomation::CUSTOM_DATE])],
            'trigger_delay' => 'nullable|in:Instant,1 Hour,6 Hours,24 Hours,3 Days,7 Days',
            'target_audience' => 'nullable|in:all_guests,property_guests,new_guests,returning_guests,vip_guests',
            'property_id' => ['nullable', 'integer', $own],
            'audience_property_id' => ['nullable', 'integer', $own],
            'audience_event_id' => ['nullable', 'integer', Rule::in($this->eventIds())],
            'audience_from' => 'nullable|date',
            'audience_to' => 'nullable|date|after_or_equal:audience_from',
            'schedule_trigger' => 'nullable|string|max:255',
            'scheduled_at' => 'nullable|date',
            'launch' => 'sometimes|boolean',
        ];
    }

    protected function launch(Campaign $campaign, CampaignAutomation $automation)
    {
        if (blank($campaign->content)) {
            return redirect()->route('host.marketing.edit', $campaign->id)
                ->with('error', 'Saved as a draft: write the message before launching.');
        }

        if ($reason = $this->cannotSend($campaign)) {
            return redirect()->route('host.marketing.edit', $campaign->id)->with('error', "Saved as a draft: {$reason}");
        }

        $queued = $automation->activate($campaign);

        return redirect()->route('host.marketing.index')->with('success', $this->launchedMessage($campaign, $queued));
    }

    /** Why this campaign can't go out, or null. */
    protected function cannotSend(Campaign $campaign): ?string
    {
        $dispatcher = app(CampaignDispatcher::class);
        if ($dispatcher->canSend($campaign)) {
            return $dispatcher->planRefusal($campaign);
        }

        return ($campaign->type === 'sms' ? 'SMS isn’t set up yet' : 'WhatsApp and SMS aren’t set up yet').', so nothing would be sent. You can send it by email.';
    }

    protected function launchedMessage(Campaign $campaign, int $queued): string
    {
        return match (true) {
            ! CampaignAutomation::isBroadcast($campaign) => 'Campaign is live. Each guest gets it after "'.$campaign->trigger_event.'".',
            $queued === 0 && $campaign->scheduled_at?->isFuture() => 'Campaign scheduled for '.LocalTime::show($campaign->scheduled_at).'.',
            default => "Campaign activated. {$queued} guests queued for delivery.",
        };
    }

    /**
     * Activate and dispatch a campaign immediately.
     */
    public function activate($id)
    {
        $campaign = Campaign::findOrFail($id);
        $this->authorize('manage', $campaign);

        if ($campaign->status === 'active') {
            return redirect()->back()->with('info', 'Campaign is already active.');
        }

        if ($reason = $this->cannotSend($campaign)) {
            return redirect()->back()->with('error', "Not launched: {$reason}");
        }

        $queued = app(CampaignAutomation::class)->activate($campaign);

        return redirect()->back()->with('success', $this->launchedMessage($campaign, $queued));
    }

    /**
     * Pause an active campaign.
     */
    public function pause($id)
    {
        $campaign = Campaign::findOrFail($id);
        $this->authorize('manage', $campaign);

        $campaign->update(['status' => 'paused']);

        return redirect()->back()->with('success', 'Campaign paused successfully.');
    }

    /**
     * Remove the specified campaign.
     */
    public function destroy($id)
    {
        $campaign = Campaign::findOrFail($id);
        $this->authorize('manage', $campaign);

        $campaign->delete();

        return redirect()->back()->with('success', 'Campaign deleted successfully.');
    }

    /**
     * Show campaign analytics.
     */
    public function analytics($id)
    {
        $campaign = Campaign::findOrFail($id);
        $this->authorize('manage', $campaign);

        $eventsByDay = MarketingEvent::where('campaign_id', $campaign->id)
            ->selectRaw('DATE(created_at) as date, event_type, COUNT(*) as count')
            ->groupBy('date', 'event_type')
            ->orderBy('date')
            ->get()
            ->groupBy('date')
            ->map(function ($dayEvents) {
                $day = $dayEvents->first()->date;

                return [
                    'name' => Carbon::parse($day)->format('D'),
                    'delivered' => $dayEvents->where('event_type', 'sent')->sum('count'),
                    'opened' => $dayEvents->where('event_type', 'opened')->sum('count'),
                    'clicks' => $dayEvents->where('event_type', 'clicked')->sum('count'),
                ];
            })
            ->values();

        return Inertia::render('Host/Marketing/Analytics', [
            'campaign' => [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'type' => ucfirst($campaign->type),
            ],
            'performance' => $eventsByDay,
            'summary' => [
                'totalDelivered' => $campaign->total_sent,
                'openRate' => $campaign->open_rate.'%',
                'clickRate' => $campaign->click_rate.'%',
                'unsubscribes' => $campaign->unsubscribe_rate.'%',
            ],
        ]);
    }

    /** @return list<int> the events whose attendees this user may message */
    protected function eventIds(): array
    {
        return Event::forHost(Auth::user())->pluck('id')->all();
    }

    /** "2 hours ago", "yesterday" or "5 Jan 2027", by Kenyan days; null when it isn't known. */
    private function ago(DateTimeInterface|string|null $moment): ?string
    {
        if (! $moment) {
            return null;
        }

        $local = LocalTime::of(Carbon::parse($moment));

        return match (true) {
            $local->isToday() => $local->diffForHumans(),
            $local->isYesterday() => 'yesterday',
            default => $local->format('j M Y'),
        };
    }
}
