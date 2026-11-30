<?php

namespace App\Console\Commands;

use App\Domain\Business\Models\Business;
use App\Domain\Catalogue\Actions\SaveCategory;
use App\Domain\Catalogue\Actions\SaveItem;
use App\Domain\Catalogue\Models\CatalogueCategory;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Catalogue\Models\ItemType;
use App\Domain\Identity\Actions\CreateUser;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Shared\Money\Money;
use App\Domain\Shared\Phone\PhoneNumber;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Models\User;
use Database\Seeders\Demo\Support\DemoData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Prepares staging for the two-week pilot next to MyCantant (P5 plan M2):
 * the salon's real price list and staff, from two CSV files, and no demo
 * visits. Run after `php artisan app:install`. Running it again adds only
 * what is new, so a corrected file can be loaded twice.
 *
 * New staff get a one-time password and must choose their own at first
 * sign-in. Never runs in production, and never on a database that holds
 * the demo salon.
 */
class PilotCommand extends Command
{
    protected $signature = 'app:pilot
                            {--prices= : Path to the price list CSV (see docs/pilot/prices-template.csv)}
                            {--staff= : Path to the staff CSV (see docs/pilot/staff-template.csv)}
                            {--force : Do not ask for confirmation}';

    protected $description = 'Load the real price list and staff for the staging pilot (not for production)';

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> Sign-in details of staff added on this run. */
    private array $added = [];

    public function handle(CurrentBusiness $current, SaveCategory $categories, SaveItem $items, CreateUser $users): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('The pilot set-up cannot run in production.');

            return self::FAILURE;
        }

        $business = Business::query()->orderBy('id')->first();

        if ($business === null) {
            $this->error('Run php artisan app:install first, to create the salon and your owner account.');

            return self::FAILURE;
        }

        if (Business::query()->where('name', DemoData::salon()['name'])->exists()) {
            $this->error('This database holds the demo salon. Rebuild staging without demo data first (migrate:fresh, then app:install).');

            return self::FAILURE;
        }

        $prices = $this->rows((string) $this->option('prices'), ['type', 'category', 'name', 'variant', 'price', 'split', 'primary_share']);
        $staff = $this->rows((string) $this->option('staff'), ['name', 'email', 'phone', 'role', 'job_title']);

        if ($prices === null || $staff === null) {
            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Load '.count($prices).' price list rows and '.count($staff)." staff into \"{$business->name}\"?")) {
            $this->comment('Nothing changed.');

            return self::FAILURE;
        }

        try {
            $current->within($business->id, function () use ($business, $prices, $staff, $categories, $items, $users): void {
                DB::transaction(function () use ($business, $prices, $staff, $categories, $items, $users): void {
                    $this->loadPrices($prices, $categories, $items);
                    $this->loadStaff($business, $staff, $users);
                });
            });
        } catch (ValidationException $invalid) {
            $this->error('Nothing was loaded: '.collect($invalid->errors())->flatten()->first());

            return self::FAILURE;
        } catch (RuntimeException $invalid) {
            $this->error('Nothing was loaded: '.$invalid->getMessage());

            return self::FAILURE;
        }

        $this->info('Pilot data loaded into '.$business->name.'.');

        if ($this->added !== []) {
            $this->newLine();
            $this->line('New staff sign in with these one-time passwords and choose their own at first sign-in:');
            $this->table(['Name', 'Role', 'Signs in with', 'One-time password'], $this->added);
        }

        $this->line('Next: follow docs/pilot-checklist.md. Enter every visit as a guest with a first name only (no phone numbers).');

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array<string, string>>  $rows  Rows by line number.
     */
    private function loadPrices(array $rows, SaveCategory $categories, SaveItem $items): void
    {
        foreach ($rows as $line => $row) {
            $type = ItemType::tryFrom(strtolower($row['type'])) ?? throw new RuntimeException("Price list line {$line}: type must be service or product.");
            $category = CatalogueCategory::query()->where('type', $type)->where('name', $row['category'])->first()
                ?? $categories->create($type, $row['category']);
            $variant = $row['variant'];
            $parent = CatalogueItem::query()->where('category_id', $category->id)->whereNull('parent_id')->where('name', $row['name'])->first();
            $split = $type === ItemType::Service ? $this->split($row, $line) : [];

            if ($variant === '') {
                if ($parent === null) {
                    $items->create(['category_id' => $category->id, 'name' => $row['name'], 'price_kobo' => $this->price($row['price'], $line), 'quantity_allowed' => $type === ItemType::Product] + $split);
                }

                continue;
            }

            if ($type === ItemType::Product) {
                throw new RuntimeException("Price list line {$line}: products have no variants.");
            }

            $parent ??= $items->create(['category_id' => $category->id, 'name' => $row['name'], 'has_variants' => true, 'price_kobo' => null] + $split);

            if (! CatalogueItem::query()->where('parent_id', $parent->id)->where('name', $variant)->exists()) {
                $items->create(['parent_id' => $parent->id, 'name' => $variant, 'price_kobo' => $this->price($row['price'], $line)]);
            }
        }
    }

    /**
     * @param  array<int, array<string, string>>  $rows  Rows by line number.
     */
    private function loadStaff(Business $business, array $rows, CreateUser $users): void
    {
        foreach ($rows as $line => $row) {
            $role = SystemRole::tryFrom(strtolower($row['role']));

            if ($role === null || $role === SystemRole::Owner) {
                throw new RuntimeException("Staff line {$line}: role must be supervisor, cashier or employee.");
            }

            $email = $row['email'] === '' ? null : mb_strtolower($row['email']);
            $phone = $row['phone'] === '' ? null : PhoneNumber::normalise($row['phone']);

            if ($email === null && $phone === null) {
                throw new RuntimeException("Staff line {$line}: give an email or a phone number to sign in with.");
            }

            if ($row['phone'] !== '' && ! PhoneNumber::isValid($row['phone'])) {
                throw new RuntimeException("Staff line {$line}: {$row['phone']} is not a Nigerian phone number.");
            }

            $exists = User::query()->when($email !== null, fn ($query) => $query->where('email', $email), fn ($query) => $query->where('phone', $phone))->exists();

            if ($exists) {
                continue;
            }

            $password = Str::password(12, symbols: false);
            $roleId = Role::query()->forBusiness($business->id)->where('system_key', $role->value)->value('id');
            $worksOnClients = in_array($role, [SystemRole::Employee, SystemRole::Supervisor], true);

            $users($row['name'], $email, $phone, $password, [(int) $roleId], $worksOnClients
                ? ['display_name' => Str::before($row['name'], ' '), 'job_title' => $row['job_title'] === '' ? null : $row['job_title']]
                : null);

            $this->added[] = [$row['name'], ucfirst($role->value), $email ?? $row['phone'], $password];
        }
    }

    /**
     * @param  array<string, string>  $row
     * @return array{allocation_method: string, primary_share_bp?: int}
     */
    private function split(array $row, int $line): array
    {
        $method = strtolower($row['split'] === '' ? 'equal' : $row['split']);

        if ($method === 'equal') {
            return ['allocation_method' => 'equal'];
        }

        if ($method !== 'primary_assistant') {
            throw new RuntimeException("Price list line {$line}: split must be equal or primary_assistant.");
        }

        $share = $row['primary_share'] === '' ? 50 : (int) $row['primary_share'];

        if ($share < 1 || $share > 100) {
            throw new RuntimeException("Price list line {$line}: primary_share must be a percentage from 1 to 100.");
        }

        return ['allocation_method' => 'primary_assistant', 'primary_share_bp' => $share * 100];
    }

    private function price(string $naira, int $line): int
    {
        $clean = str_replace([',', '₦', ' '], '', $naira);

        if (preg_match('/^\d+(\.\d{1,2})?$/', $clean) !== 1) {
            throw new RuntimeException("Price list line {$line}: \"{$naira}\" is not a price in naira.");
        }

        return Money::fromNaira($clean)->kobo;
    }

    /**
     * Reads a CSV with a header row into rows keyed by column, numbered by
     * line in the file, so errors can point at the line.
     *
     * @param  list<string>  $columns
     * @return array<int, array<string, string>>|null
     */
    private function rows(string $path, array $columns): ?array
    {
        if ($path === '' || ! is_readable($path)) {
            $this->error('Cannot read "'.$path.'". Give both --prices and --staff with paths to the CSV files.');

            return null;
        }

        $handle = fopen($path, 'r');
        $header = $handle === false ? false : fgetcsv($handle, escape: '');

        if ($handle === false || $header === false) {
            $this->error("\"{$path}\" is empty.");

            return null;
        }

        $header = array_map(fn ($name) => strtolower(trim((string) $name, " \u{FEFF}")), $header);
        $missing = array_diff($columns, $header);

        if ($missing !== []) {
            $this->error("\"{$path}\" is missing the column(s): ".implode(', ', $missing).'.');

            return null;
        }

        $rows = [];
        $line = 1;

        while (($values = fgetcsv($handle, escape: '')) !== false) {
            $line++;

            if ($values === [null] || implode('', array_map('strval', $values)) === '') {
                continue;
            }

            $row = [];

            foreach ($columns as $column) {
                $row[$column] = trim((string) ($values[array_search($column, $header, true)] ?? ''));
            }

            $rows[$line] = $row;
        }

        fclose($handle);

        return $rows;
    }
}
