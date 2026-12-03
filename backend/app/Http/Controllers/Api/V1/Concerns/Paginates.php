<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as ArrayPaginator;

/**
 * One way to page a list (?page=, ?per_page=), so no list is cut off at a
 * fixed number however many records a salon has. Every paged list answers
 * with meta.pagination: page, per_page, total, last_page.
 */
trait Paginates
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /**
     * @return array{page: int, per_page: int}
     */
    protected function pageRequest(Request $request, int $default = self::DEFAULT_PER_PAGE): array
    {
        $valid = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ]);

        return ['page' => (int) ($valid['page'] ?? 1), 'per_page' => (int) ($valid['per_page'] ?? $default)];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function pageOf(Builder $query, Request $request, int $default = self::DEFAULT_PER_PAGE): LengthAwarePaginator
    {
        $page = $this->pageRequest($request, $default);

        return $query->paginate($page['per_page'], page: $page['page']);
    }

    /**
     * Pages a list already built in memory (lists merged from several sources).
     *
     * @template TItem
     *
     * @param  list<TItem>  $rows
     * @return LengthAwarePaginator<int, TItem>
     */
    protected function pageOfArray(array $rows, Request $request, int $default = self::DEFAULT_PER_PAGE): LengthAwarePaginator
    {
        $page = $this->pageRequest($request, $default);

        return new ArrayPaginator(array_slice($rows, ($page['page'] - 1) * $page['per_page'], $page['per_page']), count($rows), $page['per_page'], $page['page']);
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @return array{pagination: array{page: int, per_page: int, total: int, last_page: int}}
     */
    protected function pageMeta(LengthAwarePaginator $paginator): array
    {
        return ['pagination' => ['page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()]];
    }
}
