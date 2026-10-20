<?php

namespace Modules\Parties\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Parties\Actions\Friends;
use Modules\Parties\Actions\LookupFriend;

final class FriendsController
{
    public function index(Request $request, Friends $friends): JsonResponse
    {
        return new JsonResponse(['data' => $friends->listFor(PartiesController::userId($request))]);
    }

    public function show(Request $request, string $userId, Friends $friends): JsonResponse
    {
        return new JsonResponse($friends->show(PartiesController::userId($request), strtolower($userId)));
    }

    public function lookup(Request $request, LookupFriend $lookup): JsonResponse
    {
        $data = $request->validate(['contact' => ['required', 'string', 'max:254']]);

        return new JsonResponse($lookup->handle(PartiesController::userId($request), $data['contact']));
    }

    public function remove(Request $request, string $userId, Friends $friends): Response
    {
        $friends->remove(PartiesController::userId($request), strtolower($userId));

        return new Response(status: 204);
    }
}
