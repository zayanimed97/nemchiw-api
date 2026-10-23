<div class="space-y-2 text-sm">
    @forelse ($edits as $edit)
        <div class="border-b border-gray-200 pb-2">
            <div class="font-medium">{{ $edit->field }}</div>
            <div class="text-gray-500">{{ $edit->created_at }} · {{ $edit->user_id }}</div>
            <div class="font-mono text-xs break-all">{{ $edit->before ?? '—' }} → {{ $edit->after ?? '—' }}</div>
        </div>
    @empty
        <p class="text-gray-500">The manager hasn't changed anything yet.</p>
    @endforelse
</div>
