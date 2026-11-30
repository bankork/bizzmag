<?php

/**
 * One person finalising one visit, started at the shared instant.
 *
 * Arguments: business ID, order ID, user ID, displayed total in kobo.
 * Prints "invoice:<number>" or "refused:<code>". Any other failure
 * (deadlock, lock timeout) makes the worker fail, so the test cannot hide
 * it.
 */

use App\Domain\Billing\Actions\FinaliseOrder;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Exceptions\DomainError;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;

$app = require __DIR__.'/bootstrap.php';

[, $businessId, $orderId, $userId, $total] = $argv;

$app->make(CurrentBusiness::class)->set((int) $businessId);
$user = User::query()->findOrFail((int) $userId);
$order = ServiceOrder::query()->findOrFail((int) $orderId);

waitForStart();

try {
    echo 'invoice:'.$app->make(FinaliseOrder::class)($user, $order, (int) $total)->number;
} catch (DomainError $error) {
    echo 'refused:'.$error->errorCode();
}
