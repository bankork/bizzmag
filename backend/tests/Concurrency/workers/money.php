<?php

/**
 * One money action on one visit, started at the shared instant.
 *
 * Arguments: business ID, order ID, user ID, action, then the action's own:
 *   pay <amount kobo>
 *   reverse <payment ID>
 *   amend <order item ID to remove> <displayed new total kobo>
 *   submit <closing ID> <version> <declared cash kobo>
 * Prints "done:<action>" or "refused:<code>". Any other failure (deadlock,
 * lock timeout) makes the worker fail, so the test cannot hide it.
 */

use App\Domain\Billing\Actions\AmendInvoice;
use App\Domain\Billing\Support\AmendmentChangeSet;
use App\Domain\Closing\Actions\SubmitClosing;
use App\Domain\Closing\Support\Declaration;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Actions\ReversePayment;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Shared\Exceptions\DomainError;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;

$app = require __DIR__.'/bootstrap.php';

[, $businessId, $orderId, $userId, $action] = $argv;
$arguments = array_slice($argv, 5);

$app->make(CurrentBusiness::class)->set((int) $businessId);
$user = User::query()->findOrFail((int) $userId);
$order = ServiceOrder::query()->findOrFail((int) $orderId);

waitForStart();

try {
    match ($action) {
        'pay' => $app->make(RecordPayment::class)($user, $order, PaymentMethod::Cash, (int) $arguments[0], null),
        'reverse' => $app->make(ReversePayment::class)($user, Payment::query()->findOrFail((int) $arguments[0]), 'Entered twice'),
        'amend' => $app->make(AmendInvoice::class)($user, $order, new AmendmentChangeSet('Not done after all', removeItemIds: [(int) $arguments[0]]), (int) $arguments[1]),
        'submit' => $app->make(SubmitClosing::class)($user, (int) $arguments[0], (int) $arguments[1], new Declaration(null, (int) $arguments[2], 0, true, 'Counted at close')),
    };
    echo 'done:'.$action;
} catch (DomainError $error) {
    echo 'refused:'.$error->errorCode();
}
