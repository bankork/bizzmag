<?php

namespace App\Domain\Imports\Support;

use App\Domain\Customers\Models\Customer;
use App\Domain\Shared\Phone\PhoneNumber;
use Illuminate\Support\Facades\Validator;

/**
 * Checks customer rows with the same rules as the customer screen
 * (FR-CUS-001 to 004) and flags likely duplicates by normalised phone,
 * against saved customers and earlier rows of the same file (FR-IMP-006).
 */
final class CustomerRows
{
    /** @var array<string, int> Normalised phone => first row number in this file. */
    private array $seen = [];

    /**
     * @param  array<string, string>  $row
     */
    public function check(array $row, int $rowNo): RowCheck
    {
        $validator = Validator::make($row, [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'A name is needed.',
            'email.email' => 'This is not an email address.',
        ]);
        $errors = $validator->errors()->toArray();
        $phone = PhoneNumber::normalise($row['phone'] !== '' ? $row['phone'] : null);

        if ($row['phone'] !== '' && $phone === null) {
            $errors['phone'][] = 'Enter a valid phone number, for example 0803 123 4567.';
        }

        $values = [
            'name' => trim($row['name']),
            'phone' => $phone,
            'email' => $row['email'] === '' ? null : mb_strtolower($row['email']),
            'notes' => $row['notes'] === '' ? null : $row['notes'],
        ];

        if ($errors !== [] || $phone === null) {
            return new RowCheck($values, $errors);
        }

        $duplicate = null;

        if (isset($this->seen[$phone])) {
            $duplicate = 'Row '.$this->seen[$phone].' of this file';
        } else {
            $this->seen[$phone] = $rowNo;
            $existing = Customer::query()->where('phone_e164', $phone)->value('name');
            $duplicate = $existing === null ? null : "{$existing}, already a customer";
        }

        return new RowCheck($values, [], $duplicate);
    }
}
