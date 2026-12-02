<?php

namespace Tests\Support;

use App\Domain\Business\Models\Business;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * End-of-day closings for tests, through the API.
 */
trait BuildsClosings
{
    use BuildsPayments;

    /**
     * A visit worth ₦30,000 to take money on (open, every service recorded).
     *
     * @param  array{business: Business, cashier: User, ada: User, bisi: User}  $salon
     */
    protected function visitToPay(array $salon): ServiceOrder
    {
        $braids = CatalogueItem::query()->withoutGlobalScopes()->where('business_id', $salon['business']->id)->where('name', 'Knotless braids')->first()
            ?? $this->service($salon['business'], 'Knotless braids', 2_000_000);
        $pedicure = CatalogueItem::query()->withoutGlobalScopes()->where('business_id', $salon['business']->id)->where('name', 'Pedicure')->first()
            ?? $this->service($salon['business'], 'Pedicure', 1_000_000);

        return $this->openVisit($salon['business'], $salon['cashier'], [
            ['catalogue_item_id' => $braids->id],
            ['catalogue_item_id' => $pedicure->id],
        ], ['guest_name' => 'Funke']);
    }

    /**
     * A ₦30,000 visit with both services recorded and the bill finalised.
     *
     * @param  array{business: Business, cashier: User, ada: User, bisi: User}  $salon
     */
    protected function billedVisit(array $salon, string $guest = 'Funke'): ServiceOrder
    {
        $order = $this->visitToPay($salon);

        if ($guest !== 'Funke') {
            ServiceOrder::query()->withoutGlobalScopes()->whereKey($order->id)->update(['guest_name' => $guest]);
        }

        [$braids, $pedicure] = OrderItem::query()->withoutGlobalScopes()->where('service_order_id', $order->id)->orderBy('id')->get()->all();
        $this->record($salon['ada'], $braids);
        $this->record($salon['bisi'], $pedicure);
        $this->finalise($salon['cashier'], $order->refresh());

        return $order->refresh();
    }

    protected function closingOf(User $user, ?string $day = null): CashierClosing
    {
        return CashierClosing::query()->withoutGlobalScopes()->where('user_id', $user->id)
            ->when($day, fn ($query) => $query->where('business_day', $day))->latest('business_day')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $declaration
     */
    protected function submitClosing(User $user, CashierClosing $closing, array $declaration, ?string $key = null): TestResponse
    {
        return $this->as($user)->withHeader('Idempotency-Key', $key ?? $this->idempotencyKey())
            ->postJson("api/v1/closings/{$closing->id}/submit", $declaration + ['version' => $closing->refresh()->version]);
    }

    protected function decideClosing(User $user, CashierClosing $closing, string $decision, ?string $reason = null): TestResponse
    {
        return $this->as($user)->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/closings/{$closing->id}/{$decision}", $reason === null ? [] : ['reason' => $reason]);
    }
}
