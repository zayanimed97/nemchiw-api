<?php

namespace Modules\Reports\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Reports\Models\Report;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class FileReport
{
    public function __construct(private readonly Targets $targets) {}

    /** @return array{Report, bool} the report and whether it is new (a second try returns the open one) */
    public function __invoke(string $reporterId, string $type, string $targetId, string $reason, ?string $note): array
    {
        if (! in_array($reason, config("reports.reasons.{$type}", []), true)) {
            throw new ApiException(ApiErrorCode::Validation, 'This reason does not fit what you are reporting');
        }
        if ($type === 'user' && $targetId === $reporterId) {
            throw new ApiException(ApiErrorCode::Validation, 'You cannot report yourself');
        }
        if (! $this->targets->exists($type, $targetId)) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }

        return DB::transaction(function () use ($reporterId, $type, $targetId, $reason, $note) {
            $open = Report::query()->where('reporter_id', $reporterId)->where('target_type', $type)
                ->where('target_id', $targetId)->where('status', Report::OPEN)->lockForUpdate()->first();
            if ($open !== null) {
                return [$open, false];
            }

            return [Report::query()->create([
                'reporter_id' => $reporterId, 'target_type' => $type, 'target_id' => $targetId,
                'reason' => $reason, 'note' => $note, 'status' => Report::OPEN,
            ]), true];
        });
    }
}
