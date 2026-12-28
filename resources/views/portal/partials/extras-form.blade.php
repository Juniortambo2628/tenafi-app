{{-- The M-Pesa number (always typed) and the button. $field is "extra" or "order", $id its number. --}}
@php($pays = $extras['mpesa'] && $amount > 0)
@php($wrong = ($errorFor ?? null) === $field.'-'.$id ? $error : null)
<form class="sp-extra__form" method="POST" action="{{ $extras['url'] }}" novalidate onsubmit="this.querySelector('button').disabled = true">
    <input type="hidden" name="{{ $field }}" value="{{ $id }}">
    @if($pays)
        <label class="sp-field">
            <span>M-Pesa number</span>
            <span class="sp-tel">
                <span class="sp-tel-prefix">+254</span>
                <input type="tel" name="phone" inputmode="tel" autocomplete="tel-national" placeholder="7XX XXX XXX" required @if($wrong) aria-invalid="true" @endif>
            </span>
            @if($wrong)<small class="sp-field-error" role="alert">{{ $wrong }}</small>@endif
        </label>
    @elseif($amount > 0)
        <p class="sp-extra__note">You pay your host directly.</p>
    @endif
    <button class="sp-submit" type="submit">{{ $pays ? 'Pay KES '.number_format($amount) : 'Order' }}</button>
</form>
