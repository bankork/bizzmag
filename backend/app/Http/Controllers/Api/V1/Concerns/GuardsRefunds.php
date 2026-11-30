<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Domain\Shared\Exceptions\IdempotencyKeyRequired;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Domain\Shared\Payments\RefundIntent;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Changes that may carry a refund (FR-PAY-015). Without a refund they run
 * as before. With one, money moves, so the request must carry an
 * Idempotency-Key and a retry replays the first answer (§7.7.4).
 */
trait GuardsRefunds
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(): IdempotentResult  $operation
     */
    protected function withRefund(Request $request, ?RefundIntent $refund, array $payload, Closure $operation): JsonResponse
    {
        if ($refund === null) {
            $result = $operation();

            return ApiResponse::success($result->body, status: $result->status);
        }

        $key = (string) $request->headers->get(config('bizzmag.idempotency.header'), '');

        if (preg_match('/^[A-Za-z0-9\-_:.]{8,100}$/', $key) !== 1) {
            throw new IdempotencyKeyRequired;
        }

        /** @var User $user */
        $user = $request->user();

        return ApiResponse::fromIdempotent(app(IdempotencyGuard::class)->run('user:'.$user->id, $key, $payload + [
            'refund' => ['amount_kobo' => $refund->amountKobo, 'method' => $refund->method],
        ], $operation));
    }
}
