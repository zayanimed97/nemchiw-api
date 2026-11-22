<?php

namespace Modules\Safety\Outings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\People;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

final class IdentityPassController
{
    private const VALID_DAYS = 30;

    /**
     * GET /me/identity-pass?publicKey=: a pass the phone shows offline to join an outing. It says
     * who the account is, whether it is 18 or over today, and the phone's own Ed25519 key.
     */
    public function show(Request $request, People $people): JsonResponse
    {
        $request->validate(['publicKey' => ['required', 'string', 'max:64']]);
        $publicKey = base64_decode((string) $request->query('publicKey'), true);
        if ($publicKey === false || strlen($publicKey) !== 32) {
            throw new ApiException(ApiErrorCode::Validation, 'publicKey must be 32 bytes, base64');
        }
        $user = $request->user();
        if ($user?->banned_at !== null) {
            throw new ApiException(ApiErrorCode::Banned, 'This account is banned');
        }
        $userId = (string) $user->getAuthIdentifier();
        $readiness = $people->readiness($userId);
        $adult = ! $readiness['tooYoung'] && ! in_array('birthDate', $readiness['missing'], true);
        $expires = now()->addDays(self::VALID_DAYS);
        $firstName = (string) ($people->publicProfiles([$userId])[$userId]['firstName'] ?? '');
        $pass = OutingCrypto::signPass($userId, $adult, $readiness['gender'], $expires->getTimestamp(), $publicKey, $firstName);
        $keys = OutingCrypto::publicKeys();

        return response()->json([
            'pass' => base64_encode($pass),
            'signingKey' => $keys['signing'],
            'sealingKey' => $keys['sealing'],
            'expiresAt' => $expires->toIso8601String(),
        ]);
    }
}
