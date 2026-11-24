@if (! empty($duplicates))
    <div style="border:1px solid #fcd34d;background:#fffbeb;border-radius:10px;padding:12px 14px;margin-bottom:1rem;display:grid;gap:.5rem">
        @foreach ($duplicates as $d)
            <div>
                <strong>Possible duplicate:</strong> the {{ $d['type'] }} {{ $d['how'] === 'same_file' ? 'is the same file as' : 'looks like' }}
                {{ $d['otherName'] }}'s {{ $d['otherType'] }} ({{ $d['otherStatus'] }}{{ $d['otherDecidedAt'] ? ', '.\Illuminate\Support\Str::of($d['otherDecidedAt'])->substr(0, 10) : '' }}).
                @if ($d['how'] === 'look_alike') Look-alike match, {{ $d['distance'] }} bits apart. @endif
                @if ($d['otherDocument'])
                    <a href="{{ route('admin.organiser-document', $d['otherDocument']) }}" target="_blank" rel="noopener" style="text-decoration:underline">Open theirs</a>
                @else
                    Their files were deleted; only the date and type remain.
                @endif
            </div>
        @endforeach
        <div style="color:#71717a;font-size:13px">A match isn't proof: two guides of the same company can share papers. You decide.</div>
    </div>
@endif
<ul style="display:flex;flex-direction:column;gap:.5rem">
    @forelse ($documents as $document)
        <li>
            <a href="{{ route('admin.organiser-document', $document) }}" target="_blank" rel="noopener" style="text-decoration:underline">
                {{ $document->type }} · {{ $document->mime }} · {{ number_format($document->size / 1024) }} KB
            </a>
        </li>
    @empty
        <li>No documents.</li>
    @endforelse
</ul>
