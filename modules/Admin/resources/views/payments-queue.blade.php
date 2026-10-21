<x-filament-panels::page>
    @forelse ($this->getPending() as $p)
        <x-filament::section wire:key="{{ $p['id'] }}">
            <x-slot name="heading">{{ $p['organiser'] }} · {{ $p['amount'] }}</x-slot>
            <x-slot name="description">{{ implode(' + ', $p['invoices']) }} · {{ implode(', ', $p['references']) }} · sent {{ $p['sentAt'] }}</x-slot>
            <div style="display:grid;gap:.75rem">
                <a href="{{ $p['receiptUrl'] }}" target="_blank">
                    <img src="{{ $p['receiptUrl'] }}" alt="Receipt" style="max-width:360px;max-height:480px;border-radius:8px">
                </a>
                <div>Amount shown to them: <strong>{{ $p['amount'] }}</strong>. Check the receipt shows this amount, a recent date and our account.</div>
                <div style="display:flex;gap:.5rem">
                    {{ ($this->acceptAction)(['payment' => $p['id']]) }}
                    {{ ($this->rejectAction)(['payment' => $p['id']]) }}
                </div>
            </div>
        </x-filament::section>
    @empty
        <p>No receipts waiting.</p>
    @endforelse
</x-filament-panels::page>
