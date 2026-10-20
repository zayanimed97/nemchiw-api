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
</x-filament-panels::page>
