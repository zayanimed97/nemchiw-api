<?php

namespace Modules\Reports\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Reports\Models\Notice;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Support\Iso;

final class NoticesController
{
    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(Notice::query()->where('user_id', (string) $request->user()->getAuthIdentifier())
            ->whereNull('acknowledged_at')->orderBy('created_at')->get()
            ->map(fn (Notice $n) => ['id' => $n->id, 'body' => $n->body, 'createdAt' => Iso::format($n->created_at)])->all());
    }

    public function acknowledge(Request $request, string $id): Response
    {
        $updated = Notice::query()->whereKey(strtolower($id))->where('user_id', (string) $request->user()->getAuthIdentifier())
            ->update(['acknowledged_at' => now()]);
        if ($updated === 0) {
            throw new ApiException(ApiErrorCode::NotFound, 'Not found');
        }

        return response()->noContent();
    }
}
