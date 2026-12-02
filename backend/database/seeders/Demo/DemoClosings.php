<?php

namespace Database\Seeders\Demo;

use App\Domain\Billing\Actions\ReviewException;
use App\Domain\Closing\Actions\DecideClosing;
use App\Domain\Closing\Actions\SubmitClosing;
use App\Domain\Closing\Models\CashierClosing;
use App\Domain\Closing\Models\ClosingStatus;
use App\Domain\Closing\Support\Declaration;
use App\Domain\Closing\Support\ExpectedCollections;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Reporting\Queries\Attention;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Phase 6 demo: the end of day for every earlier day of the history.
 * Everyone who took or gave back money submits at 20:00 and an approver
 * signs it off the next morning, with a few days that tell a story:
 *
 * - 6 days ago, Kemi is ₦2,000 short in cash and says why (approved);
 * - 9 days ago, Ngozi returns a closing ("Count the POS slip again"), it is
 *   corrected and approved;
 * - most days the desk starts with a ₦5,000 float;
 * - yesterday's closings are submitted and still waiting for approval;
 * - today's stay in Draft.
 *
 * Needs attention items older than 14 days are marked reviewed by Adunni,
 * so the list shows what a salon would really have open.
 */
final class DemoClosings
{
    public const SHORT_DAYS_AGO = 6;

    public const RETURNED_DAYS_AGO = 9;

    public const SHORTFALL_KOBO = 200_000;

    public const FLOAT_KOBO = 500_000;

    public function __construct(
        private readonly SubmitClosing $submit,
        private readonly DecideClosing $decide,
        private readonly ExpectedCollections $expected,
        private readonly Attention $attention,
        private readonly ReviewException $review,
    ) {}

    /**
     * @return int Closings submitted.
     */
    public function seed(string $timezone): int
    {
        if (CashierClosing::query()->where('status', '!=', ClosingStatus::Draft)->exists()) {
            return 0;
        }

        $people = User::query()->whereIn('email', ['adunni@adunni.test', 'ngozi@adunni.test'])->get()->keyBy('email');
        $owner = $people['adunni@adunni.test'];
        $supervisor = $people['ngozi@adunni.test'];
        $today = CarbonImmutable::now($timezone)->toDateString();
        $submitted = 0;

        try {
            $closings = CashierClosing::query()->with('user')->where('status', ClosingStatus::Draft)->where('business_day', '<', $today)
                ->orderBy('business_day')->orderBy('id')->get();

            foreach ($closings as $closing) {
                $daysAgo = (int) CarbonImmutable::parse($closing->business_day, $timezone)->diffInDays(CarbonImmutable::parse($today, $timezone));
                $approver = $closing->user_id === $supervisor->id ? $owner : $supervisor;

                DB::transaction(function () use ($closing, $daysAgo, $approver, $timezone): void {
                    $this->at(CarbonImmutable::parse($closing->business_day.' 20:00', $timezone));
                    $this->submitDay($closing, $daysAgo);

                    if ($daysAgo === self::RETURNED_DAYS_AGO && $closing->user->email !== 'ngozi@adunni.test') {
                        $this->at(CarbonImmutable::parse($closing->business_day.' 20:40', $timezone));
                        $this->decide->return($approver, $closing->id, 'Count the POS slip again, it does not match the terminal.');
                        $this->at(CarbonImmutable::parse($closing->business_day.' 21:05', $timezone));
                        $this->submitDay($closing->refresh(), $daysAgo, resubmission: true);
                    }

                    if ($daysAgo > 1) {
                        $this->at(CarbonImmutable::parse($closing->business_day.' 09:30', $timezone)->addDay());
                        $this->decide->approve($approver, $closing->id);
                    }
                });
                $submitted++;
            }

            $this->at(CarbonImmutable::now($timezone)->setTime(9, 15));
            $this->reviewOlderItems($owner);
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        return $submitted;
    }

    private function submitDay(CashierClosing $closing, int $daysAgo, bool $resubmission = false): void
    {
        $expected = $this->expected->for($closing->business_id, $closing->user_id, $closing->business_day);
        $cash = $expected->for(PaymentMethod::Cash);
        $float = $cash < 0 ? -$cash : ($daysAgo % 3 === 0 ? 0 : self::FLOAT_KOBO);
        $short = $daysAgo === self::SHORT_DAYS_AGO && $closing->user->email === 'kemi@adunni.test';
        $wrongPos = $daysAgo === self::RETURNED_DAYS_AGO && ! $resubmission && $closing->user->email !== 'ngozi@adunni.test';
        $pos = $expected->for(PaymentMethod::Pos);

        ($this->submit)($closing->user, $closing->id, $closing->version, new Declaration(
            $float,
            max(0, $cash + $float - ($short ? self::SHORTFALL_KOBO : 0)),
            $wrongPos ? max(0, $pos - 1_000_000) : $pos,
            true,
            match (true) {
                $short => 'Gave a customer ₦2,000 too much change at the rush hour.',
                $wrongPos => 'POS slip total as printed.',
                default => null,
            },
        ));
    }

    /**
     * Older Needs attention items are reviewed, as a salon that checks every week would have.
     */
    private function reviewOlderItems(User $owner): void
    {
        $cutoff = CarbonImmutable::now()->subDays(14)->toIso8601String();

        foreach ($this->attention->list(false) as $row) {
            if ($row['at'] < $cutoff) {
                ($this->review)($owner, (string) $row['subject_type'], (int) $row['subject_id'], 'Checked with the desk.');
            }
        }
    }

    private function at(CarbonImmutable $localTime): void
    {
        $utc = $localTime->utc();
        Carbon::setTestNow($utc);
        CarbonImmutable::setTestNow($utc);
    }
}
