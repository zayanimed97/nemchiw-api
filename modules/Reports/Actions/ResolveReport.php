<?php

namespace Modules\Reports\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\Accounts;
use Modules\Media\Contracts\Photos;
use Modules\Reports\Models\Notice;
use Modules\Reports\Models\Report;
use Modules\Reviews\Contracts\Moderation;
use Modules\Shared\Events\NoticeIssued;

/** The admin's decision on a report. The reporter only ever learns that it was closed. */
final class ResolveReport
{
    public function __construct(private readonly Targets $targets, private readonly Moderation $reviews, private readonly Accounts $accounts, private readonly Photos $photos) {}

    public function __invoke(Report $report, string $outcome, string $adminId, ?string $message = null, ?string $banReason = null): void
    {
        if ($report->status !== Report::OPEN || ! in_array($outcome, config("reports.outcomes.{$report->target_type}", []), true)) {
            throw new \InvalidArgumentException("Cannot close a {$report->target_type} report as {$outcome}");
        }
        $person = $this->targets->personOf($report->target_type, $report->target_id);

        DB::transaction(function () use ($report, $outcome, $adminId, $message, $banReason, $person) {
            match ($outcome) {
                'warned' => $this->warn($report, $person, (string) $message),
                'removed' => match ($report->target_type) {
                    'review' => $this->reviews->remove($report->target_id, $adminId),
                    'user' => $this->photos->forget($report->target_id),
                    default => $this->reviews->removePhoto(...[...explode(':', $report->target_id, 2), $adminId]),
                },
                'banned' => $person === null ? null : $this->accounts->ban($person, (string) $banReason, $adminId),
                default => null, // dismissed, resolved: nothing to do to the target
            };
            $report->forceFill(['status' => Report::CLOSED, 'outcome' => $outcome, 'resolved_at' => now(), 'resolved_by' => $adminId])->save();
        });
    }

    private function warn(Report $report, ?string $person, string $message): void
    {
        if ($person === null || trim($message) === '') {
            throw new \InvalidArgumentException('A warning needs a person and a message');
        }
        $notice = Notice::query()->create(['user_id' => $person, 'body' => trim($message), 'report_id' => $report->id]);
        event(new NoticeIssued($person, $notice->id));
    }
}
