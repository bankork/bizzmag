<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domain\Payments\Actions\IssueRefund;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Actions\ReversePayment;
use App\Domain\Payments\Models\Payment;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\V1\Payments\RecordPaymentRequest;
use App\Http\Requests\V1\Payments\RefundRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Money on one visit (SRS §4.13, §4.15): the payments panel, recording a
 * payment, reversing one, and giving a refund. Every call that moves money
 * needs an Idempotency-Key, so a retry never pays or refunds twice
 * (§7.7.4, §14.16). Each answers with the visit's money as it now stands.
 */
class PaymentController extends Controller
{
    use FindsVisits;

    public function index(int $order, PaymentPresenter $payments): JsonResponse
    {
        return ApiResponse::success($payments->visit($this->findOrder($order)));
    }

    public function store(RecordPaymentRequest $request, int $order, RecordPayment $record, PaymentPresenter $payments, IdempotencyGuard $guard): JsonResponse
    {
        $visit = $this->findOrder($order);
        $payload = ['order_id' => $visit->id, 'method' => $request->paymentMethod()->value, 'amount_kobo' => $request->amount(), 'external_reference' => $request->reference()];

        return $this->idempotent($request, $guard, $payload, function () use ($request, $visit, $record, $payments): IdempotentResult {
            $payment = $record($this->viewer($request), $visit, $request->paymentMethod(), $request->amount(), $request->reference());

            return IdempotentResult::fresh(201, $payments->visit($visit->refresh()) + ['recorded' => $payments->payment($payment->load(['receipt', 'reversal', 'latestVerification', 'recorder']))]);
        });
    }

    public function reverse(ReasonRequest $request, int $payment, ReversePayment $reverse, PaymentPresenter $payments, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->findPayment($payment);
        $payload = ['payment_id' => $found->id, 'reason' => $request->reason()];

        return $this->idempotent($request, $guard, $payload, function () use ($request, $found, $reverse, $payments): IdempotentResult {
            $reverse($this->viewer($request), $found, $request->reason());

            return IdempotentResult::fresh(200, $payments->visit($this->findOrder($found->service_order_id)));
        });
    }

    public function refund(RefundRequest $request, int $order, IssueRefund $refund, PaymentPresenter $payments, IdempotencyGuard $guard): JsonResponse
    {
        $visit = $this->findOrder($order);
        $payload = ['order_id' => $visit->id, 'amount_kobo' => $request->amount(), 'method' => $request->paymentMethod()->value, 'reason' => $request->reason()];

        return $this->idempotent($request, $guard, $payload, function () use ($request, $visit, $refund, $payments): IdempotentResult {
            $refund($this->viewer($request), $visit, $request->amount(), $request->paymentMethod(), $request->reason());

            return IdempotentResult::fresh(201, $payments->visit($visit->refresh()));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  \Closure(): IdempotentResult  $operation
     */
    private function idempotent(Request $request, IdempotencyGuard $guard, array $payload, \Closure $operation): JsonResponse
    {
        return ApiResponse::fromIdempotent($guard->run(
            'user:'.$this->viewer($request)->id,
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
            $payload,
            $operation,
        ));
    }

    private function findPayment(int $id): Payment
    {
        return Payment::query()->whereKey($id)->first() ?? throw new RecordNotFound;
    }
}
