@php
    $title = 'Extras';
    $page = 'extras';
    // What each order is waiting for, in the guest's words.
    $says = fn ($order) => match (true) {
        $order->status === 'cancelled' => 'Cancelled.',
        $order->status === 'fulfilled' => 'Done. Enjoy!',
        $order->payment_status === 'paid' => 'Paid. Your host has been told.',
        $order->payment_status === 'pending' => 'Check your phone and enter your M-Pesa PIN.',
        $order->payment_status === 'unpaid' => 'Ordered. Please pay your host directly.',
        $order->canRetry() => 'The payment didn’t go through.',
        $order->payment_status === 'failed' => 'Something went wrong with the payment. Ask your host.',
        default => 'Ordered. Your host has been told.',
    };
@endphp
@extends('portal.layout')

@section('title', $propertyName.': extras')
@section('eyebrow', $propertyName)
@section('lede', 'Order here and your host is told straight away.')

@section('connect')
    <h2 class="sp-visually-hidden" id="sp-connect-title">Extras at {{ $propertyName }}</h2>
    @if($orders->isNotEmpty())
        <div class="sp-extras sp-extras--orders" aria-live="polite">
            <h2 class="sp-extras__title">Your orders</h2>
            @foreach($orders as $order)
                <div class="sp-extra sp-extra--order">
                    <div class="sp-extra__row">
                        <span class="sp-extra__name">{{ $order->amenity?->name ?? 'Extra' }}<small>{{ $says($order) }}</small></span>
                        <span class="sp-extra__price">{{ $order->total > 0 ? 'KES '.number_format($order->total) : 'Free' }}</span>
                    </div>
                    @if($extras && $order->canRetry())
                        <details @if(($errorFor ?? null) === 'order-'.$order->id) open @endif>
                            <summary class="sp-extra__retry">Try again</summary>
                            @include('portal.partials.extras-form', ['field' => 'order', 'id' => $order->id, 'amount' => (float) $order->total])
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
    @if($extras)
        @include('portal.partials.extras')
    @elseif($orders->isEmpty())
        <p>There are no extras to order right now.</p>
    @endif
    @if($waiting)
        <script>
            // Look for M-Pesa's answer, unless they are typing or have something open.
            setTimeout(function again() {
                if (document.querySelector('details[open]')) { setTimeout(again, 5000); } else { window.location.replace(window.location.href); }
            }, 5000);
        </script>
    @endif
@endsection
