<?php

namespace App\Domain\Reporting\Queries;

use App\Domain\Business\Settings\BusinessSettings;
use App\Domain\Performance\Queries\StaffPerformance;
use App\Domain\Reporting\Support\Period;

/**
 * The owner dashboard (FR-DASH-001 to 005, 009 to 015) for one period. Every
 * figure comes from the same query as its report (FR-DASH-010): the staff
 * summary from team performance, the bonus summary from the bonus records
 * (FR-DASH-006, 007).
 */
final class Dashboard
{
    public const ATTENTION_PREVIEW = 8;

    public const TOP_STAFF = 5;

    public function __construct(
        private readonly Money $money,
        private readonly Outstanding $outstanding,
        private readonly Activity $activity,
        private readonly DiscountsAndTax $discounts,
        private readonly Closings $closings,
        private readonly TransferExceptions $transfers,
        private readonly Attention $attention,
        private readonly RecentActivity $recent,
        private readonly BusinessSettings $settings,
        private readonly StaffPerformance $staff,
        private readonly BonusSummary $bonuses,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(int $businessId, Period $period, string $today): array
    {
        $billed = $this->money->billed($businessId, $period);
        $outstanding = Outstanding::summary($this->outstanding->invoices($businessId, $today));
        $attention = $this->attention->list(false);
        $transfers = $this->transfers->for($businessId, $period, $today, (int) $this->settings->get('windows.transfer_alert_days'));
        $team = $this->staff->team($businessId, $period->from, $period->to, $period->timezone);

        return [
            'period' => $period->toArray(),
            'today' => $today,
            'figures' => [
                'billed_kobo' => $billed['billed_kobo'],
                'invoices' => $billed['invoices'],
                'collected_kobo' => $this->money->collected($businessId, $period),
                'outstanding_kobo' => $outstanding['total_kobo'],
                'outstanding_invoices' => $outstanding['invoices'],
            ],
            'by_method' => $this->money->byMethod($businessId, $period),
            'outstanding_by_age' => $outstanding['by_age'],
            'activity' => $this->activity->for($businessId, $period, $today, $period->timezone),
            'discounts_and_tax' => $this->discounts->for($businessId, $period),
            'closings' => $this->closings->for($businessId, $period, $today),
            'transfers' => [
                'alert_days' => $transfers['alert_days'],
                'unverified' => count($transfers['unverified']),
                'unverified_kobo' => $transfers['unverified_kobo'],
                'oldest' => array_slice($transfers['unverified'], 0, 5),
                'rejected' => count($transfers['rejected']),
                'rejected_kobo' => $transfers['rejected_kobo'],
            ],
            'attention' => [
                'count' => count($attention),
                'items' => array_slice($attention, 0, self::ATTENTION_PREVIEW),
            ],
            'recent_activity' => $this->recent->for($businessId),
            'staff' => [
                'people' => count(array_filter($team['people'], fn (array $person) => $person['services'] > 0)),
                'allocated_kobo' => $team['totals']['allocated_kobo'],
                'services' => $team['totals']['services'],
                'top' => array_map(fn (array $person) => array_intersect_key($person, array_flip(['employee_id', 'name', 'services', 'allocated_kobo', 'collected_kobo'])),
                    array_slice(array_values(array_filter($team['people'], fn (array $person) => $person['services'] > 0)), 0, self::TOP_STAFF)),
            ],
            'bonuses' => $this->bonuses->for($businessId, $period),
        ];
    }
}
