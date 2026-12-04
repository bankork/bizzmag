<?php

namespace App\Http\Controllers\Api\V1\Audit;

use App\Domain\Audit\Queries\AuditSearch;
use App\Domain\Audit\Support\AuditDescriber;
use App\Domain\Business\Models\Business;
use App\Domain\Orders\Models\ServiceOrder;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Audit search (FR-AUD-007) for users with audit.view. A visit can be given
 * by its reference (for example V-2026-00031). Read-only.
 */
class AuditSearchController extends Controller
{
    public function index(Request $request, AuditSearch $search, CurrentBusiness $current): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:100', 'regex:/^[a-z_.]+$/'],
            'subject_type' => ['nullable', 'string', 'max:100', 'regex:/^[a-z_]+$/'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'order_reference' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', Rule::in(array_keys(AuditSearch::KINDS))],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $business = Business::query()->findOrFail($current->require());
        $orderId = null;

        if (filled($filters['order_reference'] ?? null)) {
            $orderId = ServiceOrder::query()->where('reference', trim((string) $filters['order_reference']))->value('id') ?? 0;
        }

        return ApiResponse::success($search->search($business->id, $business->timezone, [
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'actor_id' => isset($filters['actor_id']) ? (int) $filters['actor_id'] : null,
            'action' => $filters['action'] ?? null,
            'subject_type' => $filters['subject_type'] ?? null,
            'subject_id' => isset($filters['subject_id']) ? (int) $filters['subject_id'] : null,
            'order_id' => $orderId === null ? null : (int) $orderId,
            'kind' => $filters['kind'] ?? null,
            'q' => $filters['q'] ?? null,
        ], (int) ($filters['page'] ?? 1), (int) ($filters['per_page'] ?? AuditSearch::PAGE_SIZE)));
    }

    public function actions(AuditDescriber $describer): JsonResponse
    {
        $actions = [];

        foreach ($describer->labels() as $action => $label) {
            $actions[] = ['action' => $action, 'label' => $label];
        }

        return ApiResponse::success($actions);
    }
}
