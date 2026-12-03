<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Runs an action once per Idempotency-Key and person (SRS §7.7.4): a
 * repeat with the same key and body returns the first response.
 */
trait RunsOnce
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(): IdempotentResult  $operation
     */
    private function once(Request $request, IdempotencyGuard $guard, array $payload, Closure $operation): JsonResponse
    {
        return ApiResponse::fromIdempotent($guard->run('user:'.$this->user($request)->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), $payload, $operation));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
