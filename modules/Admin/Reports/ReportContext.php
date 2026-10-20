<?php

namespace Modules\Admin\Reports;

use Modules\Chat\Models\Conversation;
use Modules\Chat\Models\Message;
use Modules\Reports\Actions\Targets;
use Modules\Reports\Models\Report;

/** What an admin needs next to a report to decide it: the person behind it, history, the chat. */
final class ReportContext
{
    public function __construct(private readonly Targets $targets) {}

    /** @return array{person: ?string, earlier: int, messages: list<array{at: string, sender: ?string, body: string}>} */
    public function for(Report $report): array
    {
        $person = $this->targets->personOf($report->target_type, $report->target_id);
        $earlier = Report::query()->where('target_type', $report->target_type)->where('target_id', $report->target_id)
            ->whereKeyNot($report->id)->count();

        return ['person' => $person, 'earlier' => $earlier, 'messages' => $this->messages($report, $person)];
    }

    /** @return list<array{at: string, sender: ?string, body: string}> the last 50 between the two, on any trip */
    private function messages(Report $report, ?string $person): array
    {
        if ($person === null || ! in_array($report->target_type, ['user', 'trip'], true)) {
            return [];
        }
        $pair = [$report->reporter_id, $person];
        $conversations = Conversation::query()
            ->whereIn('camper_id', $pair)->whereIn('organiser_id', $pair)->whereColumn('camper_id', '!=', 'organiser_id')
            ->when($report->target_type === 'trip', fn ($q) => $q->where('trip_id', $report->target_id))
            ->pluck('id');

        return Message::query()->whereIn('conversation_id', $conversations)->where('kind', 'text')
            ->orderByDesc('id')->limit(50)->get()->reverse()
            ->map(fn (Message $m) => ['at' => (string) $m->created_at, 'sender' => $m->sender_id, 'body' => (string) $m->body])
            ->values()->all();
    }
}
