<?php

namespace Modules\Reports\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Reports\Actions\FileReport;
use Modules\Reports\Models\Report;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class ReportsController
{
    /** POST /reports: 201 when new, 200 with the open one on a second try. */
    public function store(Request $request, FileReport $file): JsonResponse
    {
        $data = $request->validate([
            'targetType' => ['required', Rule::in(array_keys(config('reports.reasons')))],
            'targetId' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:'.(int) config('reports.note_max')],
        ]);
        [$report, $new] = $file((string) $request->user()->getAuthIdentifier(), $data['targetType'],
            $data['targetType'] === 'user' || $data['targetType'] === 'trip' || $data['targetType'] === 'review' ? strtolower($data['targetId']) : $data['targetId'],
            $data['reason'], $data['note'] ?? null);

        return new JsonResponse(['id' => $report->id, 'status' => $report->status], $new ? 201 : 200);
    }

    /** GET /me/reports?targetType=&targetId=: open or closed, never the outcome. */
    public function mine(Request $request): JsonResponse
    {
        $data = $request->validate(['targetType' => ['required', 'string'], 'targetId' => ['required', 'string']]);
        $report = Report::query()->where('reporter_id', (string) $request->user()->getAuthIdentifier())
            ->where('target_type', $data['targetType'])->where('target_id', $data['targetId'])
            ->orderByDesc('created_at')->first() ?? throw new ApiException(ApiErrorCode::NotFound, 'Not found');

        return new JsonResponse(['status' => $report->status]);
    }
}
