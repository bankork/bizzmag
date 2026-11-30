<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\Actions\AmendInvoice;
use App\Domain\Billing\Actions\VoidInvoice;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Idempotency\IdempotencyGuard;
use App\Domain\Shared\Idempotency\IdempotentResult;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Presenters\BillPresenter;
use App\Http\Requests\V1\Billing\AmendmentRequest;
use App\Http\Requests\V1\ReasonRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Correcting a final bill (FR-INV-007, FR-INV-013) and voiding one with
 * nothing paid (FR-INV-015). The preview saves nothing. Saving and voiding
 * need an Idempotency-Key (§7.7.4).
 */
class AmendmentController extends Controller
{
    use FindsVisits;

    public function preview(AmendmentRequest $request, int $order, AmendInvoice $amend): JsonResponse
    {
        return ApiResponse::success($amend->preview($this->viewer($request), $this->findOrder($order), $request->changeSet()));
    }

    public function store(AmendmentRequest $request, int $order, AmendInvoice $amend, BillPresenter $bills, IdempotencyGuard $guard): JsonResponse
    {
        $actor = $this->viewer($request);
        $visit = $this->findOrder($order);
        $changes = $request->changeSet();
        $payload = ['order_id' => $visit->id, 'displayed_total_kobo' => $request->displayedTotal(), 'reason' => $changes->reason] + $changes->toArray();

        $result = $guard->run('user:'.$actor->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), $payload, function () use ($actor, $visit, $changes, $request, $amend, $bills): IdempotentResult {
            $revision = $amend($actor, $visit, $changes, $request->displayedTotal());

            return IdempotentResult::fresh(201, $bills->invoice(Invoice::query()->findOrFail($revision->invoice_id)));
        });

        return ApiResponse::fromIdempotent($result);
    }

    public function void(ReasonRequest $request, int $invoice, VoidInvoice $void, BillPresenter $bills, IdempotencyGuard $guard): JsonResponse
    {
        $actor = $this->viewer($request);
        $found = Invoice::query()->whereKey($invoice)->first() ?? throw new RecordNotFound;

        $result = $guard->run('user:'.$actor->id, (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE), ['invoice_id' => $found->id, 'reason' => $request->reason()], function () use ($actor, $found, $request, $void, $bills): IdempotentResult {
            return IdempotentResult::fresh(200, $bills->invoice($void($actor, $found, $request->reason())));
        });

        return ApiResponse::fromIdempotent($result);
    }
}
