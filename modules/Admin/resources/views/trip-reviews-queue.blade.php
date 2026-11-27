<x-filament-panels::page>
    @forelse ($this->getPending() as $r)
        <x-filament::section wire:key="{{ $r['version'] }}">
            <x-slot name="heading">{{ $r['camper'] }} · {{ $r['trip'] }}</x-slot>
            <x-slot name="description">Organiser {{ $r['organiser'] }} · {{ $r['place'] }} · {{ $r['createdAt'] }}</x-slot>
            <div style="display:grid;gap:.75rem">
                @if ($r['organiserStars'])
                    <div><strong>Organiser: {{ $r['organiserStars'] }}/5</strong><br>{{ $r['organiserText'] ?? '(no words)' }}</div>
                @endif
                @if ($r['placeStars'])
                    <div><strong>Place: {{ $r['placeStars'] }}/5</strong><br>{{ $r['placeText'] ?? '(no words)' }}</div>
                @endif
                @if ($r['photos'])
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                        @foreach ($r['photos'] as $hash)
                            <a href="{{ route('admin.review-photo', ['hash' => $hash, 'size' => 1280]) }}" target="_blank">
                                <img src="{{ route('admin.review-photo', ['hash' => $hash, 'size' => 480]) }}" alt="Camper photo" style="width:160px;height:160px;object-fit:cover;border-radius:8px">
                            </a>
                        @endforeach
                    </div>
                @endif
                @if ($r['previous'])
                    <div style="opacity:.7"><em>Edit of a live review. Before:</em> {{ $r['previous']['organiserText'] }} {{ $r['previous']['placeText'] }}</div>
                @endif
                <div style="display:flex;gap:.5rem">
                    {{ ($this->approveAction)(['version' => $r['version']]) }}
                    {{ ($this->rejectAction)(['version' => $r['version']]) }}
                </div>
            </div>
        </x-filament::section>
    @empty
        <p>Nothing to review.</p>
    @endforelse

    <x-filament::section collapsible collapsed>
        <x-slot name="heading">Stars only, live by themselves (14 days)</x-slot>
        <x-slot name="description">They count in averages at once. Remove one that looks like revenge after a dispute.</x-slot>
        @forelse ($this->getStarsOnly() as $r)
            <div wire:key="stars-{{ $r['review'] }}" style="display:flex;gap:1rem;align-items:center;justify-content:space-between;padding:.5rem 0;border-bottom:1px solid rgba(127,127,127,.2)">
                <span>{{ $r['camper'] }} · {{ $r['trip'] }} · organiser {{ $r['organiserStars'] ?? '–' }}/5 · place {{ $r['placeStars'] ?? '–' }}/5 · {{ $r['createdAt'] }}</span>
                {{ ($this->removeAction)(['review' => $r['review']]) }}
            </div>
        @empty
            <p>None.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
