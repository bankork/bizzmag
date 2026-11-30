<?php

namespace Tests\Support;

use App\Domain\Business\Models\Business;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Actions\IssueRefund;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Support\Balances;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Payments for tests, made through the real actions.
 */
trait BuildsPayments
{
    use BuildsBills;

    protected function pay(User $actor, ServiceOrder $order, int $amountKobo, PaymentMethod $method = PaymentMethod::Cash, ?string $reference = null): Payment
    {
        return app(CurrentBusiness::class)->within($order->business_id, fn () => app(RecordPayment::class)(
            $actor, $order, $method, $amountKobo, $reference,
        ));
    }

    protected function refund(User $actor, ServiceOrder $order, int $amountKobo, PaymentMethod $method = PaymentMethod::Cash, string $reason = 'Customer not satisfied'): void
    {
        app(CurrentBusiness::class)->within($order->business_id, fn () => app(IssueRefund::class)($actor, $order, $amountKobo, $method, $reason));
    }

    protected function netPaid(ServiceOrder $order): int
    {
        return app(CurrentBusiness::class)->within($order->business_id, fn () => app(Balances::class)->netPaid($order->id));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function payOverApi(User $actor, ServiceOrder $order, int $amountKobo, string $method = 'cash', array $extra = [], ?string $key = null): TestResponse
    {
        return $this->as($actor)->withHeader('Idempotency-Key', $key ?? $this->idempotencyKey())
            ->postJson("api/v1/orders/{$order->id}/payments", ['method' => $method, 'amount_kobo' => $amountKobo] + $extra);
    }

    /**
     * A visit with braids (₦20,000, done by Ada) and a pedicure (₦10,000,
     * done by Bisi): ₦30,000 in all, every service recorded.
     *
     * @param  array{business: Business, cashier: User, ada: User, bisi: User}  $salon
     * @return array{0: ServiceOrder, 1: OrderItem, 2: OrderItem}
     */
    protected function thirtyThousandVisit(array $salon): array
    {
        $order = $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $this->service($salon['business'], 'Knotless braids', 2_000_000)->id],
            ['catalogue_item_id' => $this->service($salon['business'], 'Pedicure', 1_000_000)->id],
        ], ['guest_name' => 'Funke']);
        [$braids, $pedicure] = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
        $this->record($salon['ada'], $braids);
        $this->record($salon['bisi'], $pedicure);

        return [$order->refresh(), $braids, $pedicure];
    }
}
