<?php

/**
 * One bonus action, started at the shared instant.
 *
 * Arguments: business ID, user ID, action, then the action's own:
 *   pay <calculation ID>
 *   calculate <rule ID> <period start>
 *   split <execution ID> <primary employee ID> <primary share bp> <other employee ID>
 * Prints "done:<action>" or "refused:<code>". Any other failure (deadlock,
 * lock timeout) makes the worker fail, so the test cannot hide it.
 */

use App\Domain\Bonus\Actions\CalculateBonusPeriod;
use App\Domain\Bonus\Actions\PayBonus;
use App\Domain\Bonus\Models\PayoutMethod;
use App\Domain\Execution\Actions\OverrideAllocation;
use App\Domain\Execution\Allocation\AllocationMethod;
use App\Domain\Execution\Models\Execution;
use App\Domain\Shared\Exceptions\DomainError;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;

$app = require __DIR__.'/bootstrap.php';

[, $businessId, $userId, $action] = $argv;
$arguments = array_slice($argv, 4);

$app->make(CurrentBusiness::class)->set((int) $businessId);
$user = User::query()->findOrFail((int) $userId);

waitForStart();

try {
    match ($action) {
        'pay' => $app->make(PayBonus::class)($user, (int) $arguments[0], now()->toDateString(), PayoutMethod::Cash, null),
        'calculate' => $app->make(CalculateBonusPeriod::class)($user, (int) $arguments[0], $arguments[1]),
        'split' => $app->make(OverrideAllocation::class)($user, Execution::query()->findOrFail((int) $arguments[0]), AllocationMethod::Custom, 'Agreed split',
            customShares: [(int) $arguments[1] => (int) $arguments[2], (int) $arguments[3] => 10000 - (int) $arguments[2]]),
    };
    echo 'done:'.$action;
} catch (DomainError $error) {
    echo 'refused:'.$error->errorCode();
}
