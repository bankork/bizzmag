<?php

namespace Tests\Support;

use App\Domain\Business\Models\Business;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/**
 * Billed work on a chosen day and bonus rules, runs and decisions through
 * the API, for staff performance and bonus tests.
 */
trait BuildsBonuses
{
    use BuildsPayments;

    /**
     * Move the clock to a time of day in Lagos.
     */
    protected function onDay(string $day, string $time = '10:00'): void
    {
        $this->travelTo(CarbonImmutable::parse("{$day} {$time}", 'Africa/Lagos'));
    }

    /**
     * One service of the given price done by the given people (the first is
     * the one who records it), billed by the cashier today.
     *
     * @param  array{business: Business, cashier: User}  $salon
     * @param  list<User>  $people
     */
    protected function billedService(array $salon, int $priceKobo, array $people, string $name = 'Bridal braids'): ServiceOrder
    {
        $service = $this->service($salon['business'], $name.' '.bin2hex(random_bytes(3)), $priceKobo);
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $service->id]]);
        $this->record($people[0], $this->firstItem($order), array_slice($people, 1));
        $this->finalise($salon['cashier'], $order->refresh());

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    protected function createRule(User $owner, array $definition, string $name = 'Stylists 5%'): int
    {
        return (int) $this->as($owner)->postJson('api/v1/bonus-rules', ['name' => $name, 'definition' => ['period' => 'monthly', ...$definition]])
            ->assertCreated()->json('data.id');
    }

    /**
     * @return array<string, mixed>
     */
    protected function fivePercent(): array
    {
        return ['basis' => 'allocated', 'formula' => ['type' => 'percentage', 'rate_bp' => 500]];
    }

    protected function calculate(User $user, int $ruleId, string $periodStart): TestResponse
    {
        return $this->as($user)->withHeader('Idempotency-Key', $this->idempotencyKey())
            ->postJson("api/v1/bonus-rules/{$ruleId}/calculate", ['period_start' => $periodStart]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function decide(User $user, int $calculationId, string $action, array $body = [], ?string $key = null): TestResponse
    {
        return $this->as($user)->withHeader('Idempotency-Key', $key ?? $this->idempotencyKey())
            ->postJson("api/v1/bonus-calculations/{$calculationId}/{$action}", $body);
    }

    /**
     * @param  array<string, mixed>  $run  The run JSON.
     * @return array<string, mixed>
     */
    protected function lineFor(array $run, User $person): array
    {
        $profile = $this->profileOf($person);

        foreach ($run['lines'] as $line) {
            if ($line['employee']['id'] === $profile->id) {
                return $line;
            }
        }

        $this->fail("{$person->name} has no bonus line.");
    }

    protected function itemOf(ServiceOrder $order): OrderItem
    {
        return $this->firstItem($order);
    }
}
