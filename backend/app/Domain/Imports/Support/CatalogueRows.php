<?php

namespace App\Domain\Imports\Support;

use App\Domain\Catalogue\Models\CatalogueCategory;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Catalogue\Models\ItemType;
use Illuminate\Support\Facades\Validator;

/**
 * Checks price-list rows with the same rules as the Catalogue screen
 * (FR-SVC-001 to 008): type, category, name, price in naira, taxable,
 * credit split for services, variants for services only. Flags likely
 * duplicates by name within a category (FR-IMP-006), against the saved
 * price list and earlier rows of the same file. Names in a category are
 * unique, so a duplicate on the price list is always skipped, never
 * created twice.
 */
final class CatalogueRows
{
    private const YES = ['', 'yes', 'y', 'true', '1'];

    private const NO = ['no', 'n', 'false', '0'];

    /** @var array<string, int> "category|name|variant" => first row number. */
    private array $seen = [];

    /** @var array<string, bool> "category|name" => has variants, as the file first used it. */
    private array $shapes = [];

    /**
     * @param  array<string, string>  $row
     */
    public function check(array $row, int $rowNo): RowCheck
    {
        $validator = Validator::make($row, [
            'type' => ['required', 'in:service,product,Service,Product,SERVICE,PRODUCT'],
            'category' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:100'],
            'variant' => ['nullable', 'string', 'max:100'],
            'price' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'type.in' => 'Type must be service or product.',
            'price.required' => 'A price in naira is needed.',
        ]);
        $errors = $validator->errors()->toArray();
        $type = ItemType::tryFrom(strtolower($row['type']));
        $price = $this->kobo($row['price']);
        $taxable = strtolower($row['taxable']);
        $split = strtolower($row['split']);
        $variant = $row['variant'] === '' ? null : $row['variant'];

        if ($row['price'] !== '' && ($price === null || $price > CatalogueItem::MAX_PRICE_KOBO)) {
            $errors['price'][] = 'Write the price in naira, for example 25000 or 25,000.';
        }

        if (! in_array($taxable, [...self::YES, ...self::NO], true)) {
            $errors['taxable'][] = 'Taxable must be yes or no.';
        }

        $values = [
            'type' => $type?->value,
            'category' => $row['category'],
            'name' => $row['name'],
            'variant' => $variant,
            'price_kobo' => $price,
            'taxable' => ! in_array($taxable, self::NO, true),
            'allocation_method' => null,
            'primary_share_bp' => null,
            'description' => $row['description'] === '' ? null : $row['description'],
        ];

        if ($type === ItemType::Product) {
            if ($split !== '' || $row['primary_share'] !== '') {
                $errors['split'][] = 'Products are not credited to staff, so leave split and primary_share empty.';
            }

            if ($variant !== null) {
                $errors['variant'][] = 'Only services have variants.';
            }
        }

        if ($type === ItemType::Service) {
            [$values['allocation_method'], $values['primary_share_bp'], $splitError] = $this->split($split, $row['primary_share']);

            if ($splitError !== null) {
                $errors['split'][] = $splitError;
            }
        }

        if ($errors !== [] || $type === null) {
            return new RowCheck($values, $errors);
        }

        $category = CatalogueCategory::query()->where('name', $row['category'])->first();

        if ($category !== null && $category->type !== $type) {
            return new RowCheck($values, ['category' => ["\"{$row['category']}\" is already a {$category->type->value} category."]]);
        }

        $shapeKey = mb_strtolower($row['category'].'|'.$row['name']);

        if (isset($this->shapes[$shapeKey]) && $this->shapes[$shapeKey] !== ($variant !== null)) {
            return new RowCheck($values, ['variant' => ['Give every row of this item a variant, or none of them.']]);
        }

        $this->shapes[$shapeKey] ??= $variant !== null;

        return new RowCheck($values, [], $this->duplicateOf($category, $row['name'], $variant, $rowNo));
    }

    private function duplicateOf(?CatalogueCategory $category, string $name, ?string $variant, int $rowNo): ?string
    {
        $key = mb_strtolower(($category->name ?? '').'|'.$name.'|'.($variant ?? ''));

        if (isset($this->seen[$key])) {
            return 'Row '.$this->seen[$key].' of this file';
        }

        $this->seen[$key] = $rowNo;

        if ($category === null) {
            return null;
        }

        $parent = CatalogueItem::query()->where('category_id', $category->id)->whereNull('parent_id')->where('name', $name)->first();

        if ($parent === null) {
            return null;
        }

        if ($variant === null) {
            return $parent->has_variants ? "{$name} already has variants on the price list" : "{$name}, already on the price list";
        }

        if (! $parent->has_variants) {
            return "{$name}, already on the price list without variants";
        }

        return CatalogueItem::query()->where('parent_id', $parent->id)->where('name', $variant)->exists() ? "{$name} ({$variant}), already on the price list" : null;
    }

    /**
     * @return array{0: string, 1: ?int, 2: ?string}
     */
    private function split(string $split, string $share): array
    {
        if ($split === '' || $split === 'equal') {
            return $share === '' ? ['equal', null, null] : ['equal', null, 'primary_share is only used with primary_assistant.'];
        }

        if ($split !== 'primary_assistant') {
            return ['equal', null, 'Split must be equal or primary_assistant.'];
        }

        $percent = $share === '' ? 50 : (ctype_digit($share) ? (int) $share : 0);

        return $percent >= 1 && $percent <= 100 ? ['primary_assistant', $percent * 100, null] : ['primary_assistant', null, 'primary_share must be a whole percentage from 1 to 100.'];
    }

    private function kobo(string $naira): ?int
    {
        $clean = str_replace([',', '₦', ' '], '', $naira);

        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $clean) !== 1) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $clean), 2, '0');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
