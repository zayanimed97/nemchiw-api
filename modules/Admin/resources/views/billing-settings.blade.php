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
        <x-slot name="heading">Changes</x-slot>
        @forelse ($this->getChanges() as $c)
            <div>{{ $c['at'] }} · fee {{ ($c['changes']['before']['feeBps'] ?? 0) / 100 }}% → {{ ($c['changes']['after']['feeBps'] ?? 0) / 100 }}% · RIB {{ $c['changes']['after']['rib'] ?? '—' }} · {{ $c['changes']['after']['holderName'] ?? '—' }}</div>
        @empty
            <p>No changes yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
