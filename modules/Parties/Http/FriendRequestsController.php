<?php

namespace Modules\Parties\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Contracts\People;
use Modules\Parties\Actions\FriendRequests;

final class FriendRequestsController
{
    public function index(Request $request, FriendRequests $requests): JsonResponse
    {
        return new JsonResponse($requests->listFor(PartiesController::userId($request)));
    }

    public function store(Request $request, FriendRequests $requests, People $people): JsonResponse
    {
        $data = $request->validate([
            'userId' => ['required_without:contact', 'prohibits:contact', 'nullable', 'string', 'size:26'],
            'contact' => ['required_without:userId', 'prohibits:userId', 'nullable', 'string', 'max:254'],
        ]);
        $sent = $requests->send(
            PartiesController::userId($request),
            isset($data['userId']) ? strtolower($data['userId']) : null,
            $data['contact'] ?? null,
        );
        $to = $sent->to_id === null ? null : ($people->publicProfiles([$sent->to_id])[$sent->to_id] ?? null);

        return new JsonResponse($requests->outgoing($sent, $to), 201);
    }

    public function accept(Request $request, string $id, FriendRequests $requests): Response
    {
        $requests->accept(PartiesController::userId($request), strtolower($id));

        return new Response(status: 204);
    }

    public function decline(Request $request, string $id, FriendRequests $requests): Response
    {
        $requests->decline(PartiesController::userId($request), strtolower($id));

        return new Response(status: 204);
    }

    public function cancel(Request $request, string $id, FriendRequests $requests): Response
    {
        $requests->cancel(PartiesController::userId($request), strtolower($id));

        return new Response(status: 204);
    }
}
