<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Domain\Payments\Actions\DecideTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\TransferStatus;
use App\Domain\Payments\Models\TransferVerification;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bank transfers waiting to be checked against the bank account, oldest
 * first (FR-PAY-013, §14.17), and the decision on each. Deciding needs an
 * Idempotency-Key (§7.7.4).
 */
class TransferController extends Controller
{
    use Paginates;

    public function index(Request $request, PaymentPresenter $payments): JsonResponse
    {
        $filters = $request->validate(['filter.status' => ['nullable', 'in:unverified,verified,rejected']]);
        $status = TransferStatus::from($filters['filter']['status'] ?? TransferStatus::Unverified->value);

        $transfers = $this->withStatus($status)
            ->with(['order.customer', 'receipt', 'reversal.creator', 'latestVerification.decider', 'recorder', 'proof.uploader'])
            ->orderBy($status === TransferStatus::Unverified ? 'recorded_at' : 'id', $status === TransferStatus::Unverified ? 'asc' : 'desc');
        $page = $this->pageOf($transfers, $request);
        $oldest = $this->withStatus(TransferStatus::Unverified)->with('order.customer')->orderBy('recorded_at')->first();
        $received = TransferVerification::query()->where('status', TransferStatus::Verified)->where('created_at', '>=', now()->subDays(7))->pluck('payment_id');

        return ApiResponse::success(collect($page->items())->map(fn (Payment $payment) => $payments->transfer($payment))->values()->all(), $this->pageMeta($page) + [
            'counts' => [
                'unverified' => $this->withStatus(TransferStatus::Unverified)->count(),
                'verified' => $this->withStatus(TransferStatus::Verified)->count(),
                'rejected' => $this->withStatus(TransferStatus::Rejected)->count(),
            ],
            'summary' => [
                'waiting_kobo' => (int) $this->withStatus(TransferStatus::Unverified)->sum('amount_kobo'),
                'oldest' => $oldest === null ? null : ['customer_name' => $oldest->order->displayName(), 'amount_kobo' => $oldest->amount_kobo, 'recorded_at' => $oldest->recorded_at->toIso8601String()],
                'received_week_kobo' => (int) Payment::query()->whereKey($received->all())->sum('amount_kobo'),
                'received_week' => $received->unique()->count(),
            ],
        ]);
    }

    /**
     * Transfers in one state: waiting (no decision and not reversed), or
     * whose latest decision is the given one.
     *
     * @return Builder<Payment>
     */
    private function withStatus(TransferStatus $status): Builder
    {
        $latest = TransferVerification::query()->selectRaw('MAX(id)')->groupBy('payment_id');

        return Payment::query()
            ->where('method', PaymentMethod::Transfer)
            ->when($status === TransferStatus::Unverified,
                fn (Builder $query) => $query->whereDoesntHave('reversal')->whereNotIn('id', TransferVerification::query()->select('payment_id')),
                fn (Builder $query) => $query->whereIn('id', TransferVerification::query()->whereIn('id', $latest)->where('status', $status)->select('payment_id')));
    }

    public function verify(Request $request, int $payment, DecideTransfer $decide, PaymentPresenter $payments, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($payment);

        return $this->decide($request, $guard, ['payment_id' => $found->id, 'decision' => 'verify'], function () use ($request, $found, $decide, $payments): IdempotentResult {
            $decide->verify($this->user($request), $found);

            return IdempotentResult::fresh(200, $payments->transfer($this->find($found->id)));
        });
    }

    public function reject(ReasonRequest $request, int $payment, DecideTransfer $decide, PaymentPresenter $payments, IdempotencyGuard $guard): JsonResponse
    {
        $found = $this->find($payment);

        return $this->decide($request, $guard, ['payment_id' => $found->id, 'decision' => 'reject', 'reason' => $request->reason()], function () use ($request, $found, $decide, $payments): IdempotentResult {
            $decide->reject($this->user($request), $found, $request->reason());

            return IdempotentResult::fresh(200, $payments->transfer($this->find($found->id)));
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  \Closure(): IdempotentResult  $operation
     */
    private function decide(Request $request, IdempotencyGuard $guard, array $payload, \Closure $operation): JsonResponse
    {
        return ApiResponse::fromIdempotent($guard->run('user:'.$this->user($request)->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), $payload, $operation));
    }

    private function find(int $id): Payment
    {
        return Payment::query()->with(['order.customer', 'receipt', 'reversal.creator', 'latestVerification.decider', 'recorder', 'proof.uploader'])->whereKey($id)->first() ?? throw new RecordNotFound;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
