<?php

namespace Tests\Support;

use App\Domain\Billing\Actions\ApplyDiscount;
use App\Domain\Billing\Actions\FinaliseOrder;
use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\Discount;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Business\Models\Business;
use App\Domain\Business\Models\TaxSetting;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Bills for tests, made through the real actions.
 */
trait BuildsBills
{
    use BuildsVisits;

    protected function draftTotal(ServiceOrder $order): int
    {
        return app(CurrentBusiness::class)->within($order->business_id, fn () => app(DraftInvoice::class)->for($order)->totalKobo());
    }

    protected function finalise(User $actor, ServiceOrder $order, ?string $exceptionReason = null): Invoice
    {
        return app(CurrentBusiness::class)->within($order->business_id, fn () => app(FinaliseOrder::class)(
            $actor, $order, $this->draftTotal($order), $exceptionReason,
        ));
    }

    protected function discount(User $actor, ServiceOrder $order, ?int $orderItemId, DiscountKind $kind, int $value, string $reason = 'Loyal customer'): Discount
    {
        return app(CurrentBusiness::class)->within($order->business_id, fn () => app(ApplyDiscount::class)(
            $actor, $order, $orderItemId, $kind, $value, $reason,
        ));
    }

    protected function taxOn(Business $business, string $mode = 'exclusive', int $rateBp = 750): void
    {
        TaxSetting::query()->withoutGlobalScopes()->where('business_id', $business->id)
            ->update(['enabled' => true, 'mode' => $mode, 'rate_bp' => $rateBp, 'name' => 'VAT']);
    }

    protected function finaliseOverApi(User $actor, ServiceOrder $order, ?int $displayedTotal = null, array $extra = [], ?string $key = null): TestResponse
    {
        return $this->as($actor)->withHeader('Idempotency-Key', $key ?? $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/finalise", ['displayed_total_kobo' => $displayedTotal ?? $this->draftTotal($order)] + $extra);
    }
}
