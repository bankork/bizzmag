<?php

namespace Database\Seeders\Demo;

use App\Domain\Billing\Actions\ApplyDiscount;
use App\Domain\Billing\Actions\DecideDiscount;
use App\Domain\Billing\Actions\FinaliseOrder;
use App\Domain\Billing\Calculators\DiscountKind;
use App\Domain\Billing\Models\ApprovalRequest;
use App\Domain\Billing\Models\DiscountStatus;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Support\DraftInvoice;
use App\Domain\Business\Models\Business;
use App\Domain\Catalogue\Models\CatalogueCategory;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Catalogue\Models\ItemType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Execution\Actions\CancelOrder;
use App\Domain\Execution\Actions\SubmitExecution;
use App\Domain\Identity\Models\EmployeeProfile;
use App\Domain\Orders\Actions\CreateOrder;
use App\Domain\Orders\Actions\DecideAdditional;
use App\Domain\Orders\Actions\OverridePrice;
use App\Domain\Orders\Actions\RequestAdditional;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\Support\DemoData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * About 90 days of billed visits at Adunni (Stage 4 §10.2), built through
 * the real actions so every total, discount and credit row follows the
 * same rules as the app: weekday flow, busy Saturdays, three-person
 * braids, extra services, discounts within and above caps, changed
 * prices, the odd cancelled visit and bills finalised with an exception,
 * and the money paid on them (DemoPayments).
 *
 * Deterministic (fixed random seed) and added once: skipped when any
 * invoice exists.
 */
final class DemoHistory
{
    public const DAYS = 90;

    private const SEED = 20261127;

    /**
     * Visits per day by weekday (ISO: 1 = Monday ... 7 = Sunday): [min, max].
     */
    private const VISITS_PER_DAY = [1 => [12, 17], 2 => [12, 17], 3 => [13, 18], 4 => [14, 19], 5 => [17, 22], 6 => [28, 36], 7 => [5, 8]];

    /**
     * Category => [weight, skill the work needs].
     */
    private const CATEGORIES = [
        'Braids' => [34, 'braids'],
        'Wigs and installs' => [12, 'wigs'],
        'Hair care' => [18, 'hair-care'],
        'Nails' => [23, 'nails'],
        'Lashes and makeup' => [13, 'lashes'],
    ];

    private const GUESTS = ['Amarachi', 'Folake', 'Damilola', 'Ifeoma', 'Bukola', 'Zara', 'Temitope', 'Oluchi', 'Kemi O.', 'Halima', null];

    /** @var array<string, User> */
    private array $people = [];

    /** @var array<string, int> */
    private array $profiles = [];

    /** @var array<string, list<array{id: int, name: string}>> Leaf services by category. */
    private array $services = [];

    /** @var list<int> */
    private array $products = [];

    /** @var list<int> */
    private array $customers = [];

    private int $billed = 0;

    public function __construct(
        private readonly CreateOrder $createOrder,
        private readonly SubmitExecution $submit,
        private readonly RequestAdditional $requestAdditional,
        private readonly DecideAdditional $decideAdditional,
        private readonly OverridePrice $overridePrice,
        private readonly ApplyDiscount $applyDiscount,
        private readonly DecideDiscount $decideDiscount,
        private readonly CancelOrder $cancelOrder,
        private readonly FinaliseOrder $finalise,
        private readonly DraftInvoice $drafts,
        private readonly DemoPayments $payments,
    ) {}

    /**
     * @return int The number of visits billed.
     */
    public function seed(Business $business): int
    {
        if (Invoice::query()->exists()) {
            // A history built before payments existed (P4) gets its payments.
            if (! Payment::query()->exists()) {
                $this->load();
                $this->payments->backfill();
            }

            return 0;
        }

        $this->load();
        mt_srand(self::SEED);
        $today = CarbonImmutable::now($business->timezone)->startOfDay();

        try {
            for ($daysAgo = (int) config('demo.history_days', self::DAYS); $daysAgo >= 1; $daysAgo--) {
                // One commit per day instead of one per action keeps the
                // build fast; each action still runs its own (nested) rules.
                DB::transaction(fn () => $this->day($today->subDays($daysAgo), $daysAgo));
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        return $this->billed;
    }

    private function day(CarbonImmutable $day, int $daysAgo): void
    {
        [$min, $max] = self::VISITS_PER_DAY[$day->dayOfWeekIso];
        $count = mt_rand($min, $max);
        $exceptionToday = $daysAgo % 12 === 5;

        for ($visit = 0; $visit < $count; $visit++) {
            $opensAt = $day->setTime(9, 0)->addMinutes(intdiv(600 * $visit, $count) + mt_rand(0, 20));
            $this->visit($opensAt, $exceptionToday && $visit === intdiv($count, 2), $daysAgo);
        }
    }

    private function visit(CarbonImmutable $opensAt, bool $billWithException, int $daysAgo): void
    {
        $this->at($opensAt);
        $desk = mt_rand(0, 4) === 0 ? 'emeka' : 'kemi';
        $category = $this->category();
        $specs = [['catalogue_item_id' => $this->pick($category)]];

        if (mt_rand(1, 100) <= 30) {
            $specs[] = ['catalogue_item_id' => $this->pick($this->category($category))];
        }

        if ($category === 'Braids' && mt_rand(1, 100) <= 70) {
            $specs[] = ['catalogue_item_id' => $this->products[mt_rand(0, 1)], 'quantity' => mt_rand(2, 4)];
        } elseif (mt_rand(1, 100) <= 15) {
            $specs[] = ['catalogue_item_id' => $this->products[array_rand($this->products)], 'quantity' => 1];
        }

        $who = mt_rand(1, 100) <= 78
            ? ['customer_id' => $this->customers[array_rand($this->customers)]]
            : ['guest_name' => self::GUESTS[array_rand(self::GUESTS)]];
        $order = ($this->createOrder)($this->people[$desk], $who, $specs);

        if (mt_rand(1, 100) <= 2) {
            $this->at($opensAt->addMinutes(25));
            ($this->cancelOrder)($this->people['ngozi'], $order, 'Customer left before starting');

            return;
        }

        $services = OrderItem::query()->where('service_order_id', $order->id)->where('type', ItemType::Service)->orderBy('id')->get();
        $this->at($opensAt->addMinutes(mt_rand(60, 180)));

        foreach ($services as $index => $item) {
            if ($billWithException && $index === $services->count() - 1 && $services->count() > 1) {
                continue;
            }

            $this->record($item, $this->categoryOf($item));
        }

        if (mt_rand(1, 100) <= 7) {
            $this->extraService($order);
        }

        if (mt_rand(1, 100) <= 2 && $services->isNotEmpty()) {
            $item = $services->first();
            ($this->overridePrice)($this->people['ngozi'], $item, intdiv($item->unit_price_kobo * 85, 10_000) * 100, 'Shorter length than the standard set');
        }

        $this->discounts($order, $services->first()?->id, $desk);
        $this->payments->beforeBill($order, $desk, $category);

        $this->at($opensAt->addMinutes(mt_rand(190, 260)));
        $total = $this->drafts->for($order->refresh())->totalKobo();

        if ($billWithException) {
            ($this->finalise)($this->people['ngozi'], $order, $total, 'Last service was done but not recorded; checked with the stylist');
        } else {
            ($this->finalise)($this->people[$desk], $order, $total);
        }

        $this->payments->afterBill($order, $desk, $daysAgo);
        $this->billed++;
    }

    private function record(OrderItem $item, string $category): void
    {
        $skill = self::CATEGORIES[$category][1];
        $team = $this->staffWith($skill);
        shuffle($team);
        $colleagues = [];

        if ($category === 'Braids' && mt_rand(1, 100) <= 45) {
            $colleagues = array_slice($team, 1, mt_rand(1, 2));
        } elseif (mt_rand(1, 100) <= 8 && count($team) > 1) {
            $colleagues = [$team[1]];
        }

        ($this->submit)($this->people[$team[0]], $item, array_map(fn (string $key) => $this->profiles[$key], $colleagues));
    }

    private function extraService(ServiceOrder $order): void
    {
        $stylist = $this->staffWith('hair-care')[mt_rand(0, 1)];
        $wash = $this->leaf('Hair care', 'Wash and blow-dry') ?? $this->pick('Hair care');
        $item = ($this->requestAdditional)($this->people[$stylist], $order, $wash, 1, 'Customer asked for it in the chair');

        if (mt_rand(1, 100) <= 85) {
            $this->decideAdditional->approve($this->people['ngozi'], $item);
            ($this->submit)($this->people[$stylist], $item);
        } else {
            $this->decideAdditional->reject($this->people['ngozi'], $item, 'Not enough time before the next booking');
        }
    }

    private function discounts(ServiceOrder $order, ?int $firstItemId, string $desk): void
    {
        $roll = mt_rand(1, 100);

        if ($roll <= 9 && $firstItemId !== null) {
            ($this->applyDiscount)($this->people[$desk], $order, $firstItemId, DiscountKind::Percent, [500, 1000][mt_rand(0, 1)], 'Regular customer');
        } elseif ($roll <= 13) {
            ($this->applyDiscount)($this->people[$desk], $order, null, DiscountKind::Percent, 500, 'Came with a friend');
        } elseif ($roll <= 16) {
            $discount = ($this->applyDiscount)($this->people[$desk], $order, null, DiscountKind::Percent, [1500, 2000][mt_rand(0, 1)], 'Bridal party booking');

            if ($discount->status === DiscountStatus::Pending && $discount->approval_request_id !== null) {
                $request = ApprovalRequest::query()->findOrFail($discount->approval_request_id);
                mt_rand(1, 100) <= 75
                    ? $this->decideDiscount->approve($this->people['ngozi'], $request)
                    : $this->decideDiscount->reject($this->people['ngozi'], $request, 'Not a bridal booking this time');
            }
        }
    }

    private function load(): void
    {
        $this->people = User::query()->whereIn('email', array_column(DemoData::staff(), 'email'))->get()
            ->keyBy(fn (User $user) => (string) strtok((string) $user->email, '@'))->all();
        foreach ($this->people as $key => $user) {
            $profileId = EmployeeProfile::query()->where('user_id', $user->id)->value('id');

            if ($profileId !== null) {
                $this->profiles[$key] = (int) $profileId;
            }
        }

        $this->payments->withPeople($this->people);

        foreach (array_keys(self::CATEGORIES) as $name) {
            $category = CatalogueCategory::query()->where('type', ItemType::Service)->where('name', $name)->firstOrFail();
            $leaves = CatalogueItem::query()->where('category_id', $category->id)->where('has_variants', false)->where('is_active', true)->orderBy('id')->get(['id', 'name']);
            $this->services[$name] = $leaves->map(fn (CatalogueItem $item) => ['id' => $item->id, 'name' => $item->name])->all();
        }

        $this->products = CatalogueItem::query()->where('type', ItemType::Product)->where('is_active', true)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->customers = Customer::query()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return list<string> Staff keys with the skill.
     */
    private function staffWith(string $skill): array
    {
        $keys = [];

        foreach (DemoData::staff() as $member) {
            if (in_array($skill, $member['skills'], true) || ($skill === 'lashes' && in_array('makeup', $member['skills'], true))) {
                $keys[] = $member['key'];
            }
        }

        return $keys;
    }

    private function category(?string $other = null): string
    {
        $total = array_sum(array_column(self::CATEGORIES, 0));

        do {
            $roll = mt_rand(1, $total);

            foreach (self::CATEGORIES as $name => [$weight]) {
                $roll -= $weight;

                if ($roll <= 0) {
                    break;
                }
            }
        } while ($other !== null && $name === $other);

        return $name;
    }

    private function pick(string $category): int
    {
        $leaves = $this->services[$category];

        return $leaves[mt_rand(0, count($leaves) - 1)]['id'];
    }

    private function leaf(string $category, string $name): ?int
    {
        foreach ($this->services[$category] as $leaf) {
            if ($leaf['name'] === $name) {
                return $leaf['id'];
            }
        }

        return null;
    }

    private function categoryOf(OrderItem $item): string
    {
        foreach ($this->services as $name => $leaves) {
            if (in_array($item->catalogue_item_id, array_column($leaves, 'id'), true)) {
                return $name;
            }
        }

        return 'Hair care';
    }

    private function at(CarbonImmutable $localTime): void
    {
        $utc = $localTime->utc();
        Carbon::setTestNow($utc);
        CarbonImmutable::setTestNow($utc);
    }
}
