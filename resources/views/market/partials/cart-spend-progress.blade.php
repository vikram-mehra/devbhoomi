@php
    $spendOffer = $spendOffer ?? null;
@endphp
@if(!empty($spendOffer['enabled']) && !empty($spendOffer['tiers']))
<div class="pro-spend-offer js-spend-offer" data-spend-offer="1" data-discount-percent="{{ (float) ($spendOffer['discount_percent'] ?? 0) }}">
    <div class="pro-spend-offer__kicker">{{ $spendOffer['heading'] }}</div>
    <p class="pro-spend-offer__headline js-spend-headline">{{ $spendOffer['headline'] }}</p>
    <div class="pro-spend-offer__unlock js-spend-unlock" @if(empty($spendOffer['unlocked_label'])) hidden @endif>
        {{ $spendOffer['unlocked_label'] }}
    </div>
    <div class="pro-spend-offer__track">
        <div class="pro-spend-offer__rail" aria-hidden="true">
            <span class="pro-spend-offer__fill js-spend-fill" style="width: {{ (int) ($spendOffer['progress_percent'] ?? 0) }}%;"></span>
        </div>
        <div class="pro-spend-offer__tiers js-spend-tiers">
            @foreach($spendOffer['tiers'] as $tier)
                <div class="pro-spend-offer__tier {{ !empty($tier['unlocked']) ? 'is-unlocked' : '' }}" style="left: {{ (int) ($tier['position_percent'] ?? 0) }}%;">
                    <span class="pro-spend-offer__dot"><i class="bi bi-check2"></i></span>
                    <span class="pro-spend-offer__tier-off">{{ $tier['label'] }}</span>
                    <span class="pro-spend-offer__tier-shop">{{ $tier['shop_label'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif
