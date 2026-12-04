<?php

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domain\Business\Models\Business;
use App\Domain\Execution\Models\ExecutionContributor;
use App\Domain\Identity\Actions\AssignRoles;
use App\Domain\Identity\Actions\CreateUser;
use App\Domain\Identity\Actions\DisableUser;
use App\Domain\Identity\Actions\EnableUser;
use App\Domain\Identity\Actions\ResetPassword;
use App\Domain\Identity\Actions\UpdateUser;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Reporting\Support\Period;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\FindsInBusiness;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Identity\AssignRolesRequest;
use App\Http\Requests\V1\Identity\DisableUserRequest;
use App\Http\Requests\V1\Identity\ResetPasswordRequest;
use App\Http\Requests\V1\Identity\StoreUserRequest;
use App\Http\Requests\V1\Identity\UpdateUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Staff accounts (FR-AUTH-003 to FR-AUTH-005). Users are never deleted.
 */
class UserController extends Controller
{
    use FindsInBusiness;
    use Paginates;

    private const PER_PAGE = 25;

    /**
     * filter[group]=salon_work|desk|leads|disabled for the tabs (by the
     * built-in role each person holds); everyone else in the active tabs
     * is still active. meta.counts sizes every tab and meta.summary holds
     * the figures above the list. Each person carries the services they
     * were credited with this month.
     */
    public function index(Request $request, CurrentBusiness $business, BusinessClock $clock): JsonResponse
    {
        $filters = $request->validate([
            'filter.q' => ['nullable', 'string', 'max:100'],
            'filter.status' => ['nullable', 'in:active,disabled'],
            'filter.role_id' => ['nullable', 'integer'],
            'filter.group' => ['nullable', 'in:salon_work,desk,leads,disabled'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = $filters['filter']['q'] ?? null;
        $status = $filters['filter']['status'] ?? null;
        $roleId = $filters['filter']['role_id'] ?? null;
        $group = $filters['filter']['group'] ?? null;
        $businessId = $business->require();

        $page = $this->pageRequest($request, self::PER_PAGE);

        $users = $this->inGroup(User::query()->inBusiness($businessId), $group)
            ->with(['roles', 'employeeProfile'])
            ->when($search, fn (Builder $query, string $term) => $query->where(function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like);
            }))
            ->when($status, fn (Builder $query, string $status) => $query->where('is_active', $status === 'active'))
            ->when($roleId, fn (Builder $query, int|string $roleId) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereKey((int) $roleId)))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate($page['per_page'], page: $page['page']);

        $today = CarbonImmutable::parse($clock->today($businessId));
        $timezone = (string) Business::query()->whereKey($businessId)->value('timezone');
        $month = Period::preset('month', $today->toDateString(), $timezone);
        $services = ExecutionContributor::query()
            ->join('executions', 'executions.id', '=', 'execution_contributors.execution_id')
            ->where('executions.business_id', $businessId)
            ->whereNotNull('executions.active_item_key')
            ->where('executions.submitted_at', '>=', $month->startsAt())->where('executions.submitted_at', '<', $month->endsBefore())
            ->selectRaw('execution_contributors.employee_id, COUNT(*) AS services')
            ->groupBy('execution_contributors.employee_id')
            ->pluck('services', 'employee_id');
        $people = fn () => User::query()->inBusiness($businessId);

        return ApiResponse::success(
            collect(UserResource::collection($users->getCollection())->resolve())->map(fn (array $user) => $user + [
                'services_this_month' => isset($user['employee_profile']['id']) ? (int) ($services[$user['employee_profile']['id']] ?? 0) : null,
            ])->values()->all(),
            [
                'pagination' => ['page' => $users->currentPage(), 'per_page' => $users->perPage(), 'total' => $users->total(), 'last_page' => $users->lastPage()],
                'counts' => [
                    'everyone' => $people()->where('is_active', true)->count(),
                    'salon_work' => $this->inGroup($people(), 'salon_work')->count(),
                    'desk' => $this->inGroup($people(), 'desk')->count(),
                    'leads' => $this->inGroup($people(), 'leads')->count(),
                    'disabled' => $this->inGroup($people(), 'disabled')->count(),
                ],
                'summary' => [
                    'signed_in_today' => $people()->where('last_login_at', '>=', CarbonImmutable::parse($today->toDateString(), $timezone)->utc())->count(),
                    'accounts' => $people()->count(),
                    'services_this_month' => (int) $services->sum(),
                    'credited_people' => $services->count(),
                    'need_new_password' => $people()->where('is_active', true)->where('must_change_password', true)->count(),
                ],
            ],
        );
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function inGroup(Builder $query, ?string $group): Builder
    {
        $withRole = fn (array $keys) => fn (Builder $roles) => $roles->whereIn('system_key', $keys);

        return match ($group) {
            'disabled' => $query->where('is_active', false),
            'salon_work' => $query->where('is_active', true)->whereHas('roles', $withRole([SystemRole::Employee->value])),
            'desk' => $query->where('is_active', true)->whereHas('roles', $withRole([SystemRole::Cashier->value])),
            'leads' => $query->where('is_active', true)->whereHas('roles', $withRole([SystemRole::Owner->value, SystemRole::Supervisor->value])),
            default => $query,
        };
    }

    public function show(int $user): JsonResponse
    {
        return $this->respond($this->userInBusiness($user));
    }

    public function store(StoreUserRequest $request, CreateUser $create): JsonResponse
    {
        /** @var array{display_name: string, job_title?: ?string}|null $profile */
        $profile = $request->validated('employee_profile');

        $user = $create(
            (string) $request->validated('name'),
            $request->validated('email'),
            $request->validated('phone'),
            (string) $request->validated('password'),
            array_map('intval', (array) $request->validated('role_ids')),
            $profile,
        );

        return $this->respond($user, 201);
    }

    public function update(UpdateUserRequest $request, int $user, UpdateUser $update): JsonResponse
    {
        $record = $this->userInBusiness($user);
        $details = $request->safe()->only(['name', 'email', 'phone']);

        $email = array_key_exists('email', $details) ? $details['email'] : $record->email;
        $phone = array_key_exists('phone', $details) ? $details['phone'] : $record->phone;

        if ($email === null && $phone === null) {
            throw ValidationException::withMessages(['email' => 'Keep an email or a phone number so they can sign in.']);
        }

        /** @var array{display_name?: string, job_title?: ?string, is_active?: bool}|null $profile */
        $profile = $request->validated('employee_profile');

        return $this->respond($update($record, $details, $profile));
    }

    public function disable(DisableUserRequest $request, int $user, DisableUser $disable): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return $this->respond($disable($actor, $this->userInBusiness($user), $request->validated('reason')));
    }

    public function enable(int $user, EnableUser $enable): JsonResponse
    {
        return $this->respond($enable($this->userInBusiness($user)));
    }

    public function resetPassword(ResetPasswordRequest $request, int $user, ResetPassword $reset): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $record = $this->userInBusiness($user);

        $reset($actor, $record, (string) $request->validated('password'));

        return $this->respond($record->refresh());
    }

    public function roles(AssignRolesRequest $request, int $user, AssignRoles $assign): JsonResponse
    {
        $record = $this->userInBusiness($user);

        return $this->respond($assign($record, array_map('intval', (array) $request->validated('role_ids'))));
    }

    private function respond(User $user, int $status = 200): JsonResponse
    {
        $user->unsetRelation('roles')->unsetRelation('employeeProfile')->load(['roles', 'employeeProfile']);

        return ApiResponse::success((new UserResource($user))->resolve(), status: $status);
    }
}
