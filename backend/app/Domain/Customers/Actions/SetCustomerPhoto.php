<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Customers\Exceptions\CustomerRemoved;
use App\Domain\Customers\Models\Customer;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Domain\Shared\Files\Pictures;
use App\Domain\Shared\Locking\RowLock;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Adds, replaces or removes a customer's photo (optional), taken with their
 * agreement. Personal data: it is deleted when their data is removed
 * (SEC-021), and the audit log records only that it changed.
 */
final class SetCustomerPhoto
{
    public function __construct(
        private readonly RowLock $locks,
        private readonly AuditRecorder $audit,
        private readonly Pictures $pictures,
    ) {}

    public function __invoke(User $actor, Customer $customer, ?UploadedFile $file): Customer
    {
        if ($customer->isRemoved()) {
            throw new CustomerRemoved('This customer\'s personal data was removed, so a photo cannot be added.');
        }

        $save = function (?string $path) use ($actor, $customer): Customer {
            $this->locks->forUpdate('customers', $customer->id);
            $customer->refresh();

            if ($customer->isRemoved()) {
                throw new CustomerRemoved('This customer\'s personal data was removed, so a photo cannot be added.');
            }

            $old = $customer->photo_path;
            $customer->forceFill(['photo_path' => $path, 'updated_by' => $actor->id])->save();
            $this->pictures->forget(Customer::PHOTO_DISK, $old);

            $change = $path === null ? 'removed' : ($old === null ? 'added' : 'replaced');
            $this->audit->record(new AuditEntry('customer.photo_changed', 'customer', $customer->id, after: ['photo' => $change]));

            return $customer;
        };

        if ($file === null) {
            return DB::transaction(fn () => $save(null));
        }

        return $this->pictures->store(Customer::PHOTO_DISK, 'customer-photos', $customer->business_id, $file, $save);
    }
}
