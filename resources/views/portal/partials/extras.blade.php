{{-- Extras to order, on the page after connecting and on their own page. One opens at a time. --}}
<div class="sp-extras">
    <h2 class="sp-extras__title">Extras for your stay</h2>
    @foreach($extras['items'] as $extra)
        <details class="sp-extra" name="sp-extra" @if(($errorFor ?? null) === 'extra-'.$extra->id) open @endif>
            <summary>
                <span class="sp-extra__name">{{ $extra->name }}@if($extra->description)<small>{{ $extra->description }}</small>@endif</span>
                <span class="sp-extra__price">{{ $extra->price > 0 ? 'KES '.number_format($extra->price) : 'Free' }}</span>
                @include('portal.partials.icon', ['name' => 'next', 'size' => 16])
            </summary>
            @include('portal.partials.extras-form', ['field' => 'extra', 'id' => $extra->id, 'amount' => (float) $extra->price])
        </details>
    @endforeach
</div>
