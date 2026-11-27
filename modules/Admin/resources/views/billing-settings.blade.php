<x-filament-panels::page>
    @php($s = $this->getCurrent())
    <x-filament::section>
        <x-slot name="heading">Current</x-slot>
        <x-slot name="description">Changes show in the app at once.</x-slot>
        <dl style="display:grid;grid-template-columns:220px 1fr;gap:.5rem">
            <dt>RIB</dt><dd>{{ $s['rib'] ?? 'not set (Pay now shows no account)' }}</dd>
            <dt>Account holder</dt><dd>{{ $s['holderName'] ?? 'not set' }}</dd>
        </dl>
        <div style="margin-top:1rem">{{ $this->editAction }}</div>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Centre subscription</x-slot>
        <x-slot name="description">What a centre pays ahead. New renewals only; waiting receipts keep their price.</x-slot>
        <dl style="display:grid;grid-template-columns:220px 1fr;gap:.5rem">
            @foreach ($this->getSubscriptionPrices() as $months => $price)
                <dt>{{ $months }} {{ $months === 1 ? 'month' : 'months' }}</dt><dd>{{ $price }} TND</dd>
            @endforeach
        </dl>
        <div style="margin-top:1rem">{{ $this->subscriptionPricesAction }}</div>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Referral reward</x-slot>
        <x-slot name="description">Credits to an organiser who brings another, on the new one's first accepted pack.</x-slot>
        <p>{{ $this->getReferralCredits() === 0 ? 'Off' : $this->getReferralCredits().' credits' }}</p>
        <div style="margin-top:1rem">{{ $this->referralAction }}</div>
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Changes</x-slot>
        @forelse ($this->getChanges() as $c)
            <div>{{ $c['at'] }} · RIB {{ $c['changes']['after']['rib'] ?? '—' }} · {{ $c['changes']['after']['holderName'] ?? '—' }}</div>
        @empty
            <p>No changes yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
