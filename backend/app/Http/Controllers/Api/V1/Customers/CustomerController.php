<?php

namespace App\Http\Controllers\Api\V1\Customers;

use App\Domain\Business\Models\Business;
use App\Domain\Customers\Actions\AnonymiseCustomer;
use App\Domain\Customers\Actions\CreateCustomer;
use App\Domain\Customers\Actions\SearchCustomers;
use App\Domain\Customers\Actions\SetCustomerPhoto;
use App\Domain\Customers\Actions\UpdateCustomer;
use App\Domain\Customers\Models\Customer;
use App\Domain\Payments\Support\BusinessClock;
use App\Domain\Reporting\Queries\CustomerFigures;
use App\Domain\Reporting\Queries\CustomerProfile;
use App\Domain\Reporting\Support\Period;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Files\Pictures;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\Paginates;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CustomerPresenter;
use App\Http\Requests\V1\Customers\AnonymiseCustomerRequest;
use App\Http\Requests\V1\Customers\StoreCustomerRequest;
use App\Http\Requests\V1\Customers\UpdateCustomerRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Registered customers (FR-CUS-001, 002, 008, 009) and removal of their
 * personal data (SEC-021).
 */
class CustomerController extends Controller
{
    use Paginates;

    public function index(Request $request, SearchCustomers $search, CurrentBusiness $business, BusinessClock $clock): JsonResponse
    {
        $filters = $request->validate([
            'filter.q' => ['nullable', 'string', 'max:100'],
            'filter.segment' => ['nullable', Rule::in(CustomerFigures::SEGMENTS)],
            'sort' => ['nullable', Rule::in(CustomerFigures::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $viewer = $this->user($request);
        $contact = CustomerPresenter::canSeeContact($viewer);
        $money = $viewer->checkPermissionTo('invoice.view');
        $customers = $search(
            $filters['filter']['q'] ?? null,
            byPhone: $contact,
            page: (int) ($filters['page'] ?? 1),
            perPage: $this->pageRequest($request, SearchCustomers::PER_PAGE)['per_page'],
            refine: $money ? function (Builder $query) use ($filters): void {
                CustomerFigures::segment($query->getQuery(), $filters['filter']['segment'] ?? 'all');
                CustomerFigures::select($query->getQuery());
                CustomerFigures::sort($query->getQuery(), $filters['sort'] ?? 'name');
            } : null,
        );

        $meta = $this->pageMeta($customers);

        if ($money) {
            $businessId = $business->require();
            $timezone = (string) Business::query()->whereKey($businessId)->value('timezone');
            $month = Period::preset('month', $clock->today($businessId), $timezone);
            $meta += CustomerFigures::overview(Customer::query()->toBase(), $month->startsAt()->utc()->toDateTimeString());
        }

        return ApiResponse::success(
            $customers->getCollection()->map(fn (Customer $customer) => CustomerPresenter::customer($customer, $contact) + ($money ? CustomerPresenter::figures($customer) : []))->values()->all(),
            $meta,
        );
    }

    public function show(Request $request, int $customer): JsonResponse
    {
        return $this->respond($this->find($customer), $request);
    }

    /**
     * The customer page (FR-CUS-010): the record, who added it, what they
     * usually book and who serves them, and the changes to it. Money (spend,
     * bills, payments) only for people who may see invoices.
     */
    public function profile(Request $request, int $customer, CustomerProfile $profile, CurrentBusiness $business): JsonResponse
    {
        $record = $this->find($customer);
        $viewer = $this->user($request);
        $businessId = $business->require();
        $money = $viewer->checkPermissionTo('invoice.view');

        return ApiResponse::success([
            'customer' => CustomerPresenter::customer($record, CustomerPresenter::canSeeContact($viewer)),
            'added_by' => $record->created_by === null ? null : User::query()->whereKey($record->created_by)->value('name'),
            'figures' => $money ? $profile->figures($businessId, $record->id) : null,
            'usually_books' => $profile->usuallyBooks($businessId, $record->id),
            'served_by' => $profile->servedBy($businessId, $record->id),
            'bills' => $money ? $profile->bills($businessId, $record->id) : null,
            'payments' => $money ? $profile->payments($businessId, $record->id) : null,
            'activity' => $profile->activity($businessId, $record->id),
        ]);
    }

    public function store(StoreCustomerRequest $request, CreateCustomer $create): JsonResponse
    {
        /** @var array{name: string, phone?: ?string, email?: ?string, notes?: ?string} $details */
        $details = $request->safe()->only(['name', 'phone', 'email', 'notes']);

        return $this->respond($create($this->user($request), $details, $request->boolean('confirm_duplicate')), $request, 201);
    }

    public function update(UpdateCustomerRequest $request, int $customer, UpdateCustomer $update): JsonResponse
    {
        /** @var array{name?: string, phone?: ?string, email?: ?string, notes?: ?string} $details */
        $details = $request->safe()->only(['name', 'phone', 'email', 'notes']);

        $record = $update($this->user($request), $this->find($customer), (int) $request->validated('version'), $details, $request->boolean('confirm_duplicate'));

        return $this->respond($record, $request);
    }

    public function anonymise(AnonymiseCustomerRequest $request, int $customer, AnonymiseCustomer $anonymise): JsonResponse
    {
        return $this->respond($anonymise($this->user($request), $this->find($customer)), $request);
    }

    /**
     * Adds or replaces the customer's photo, taken with their agreement.
     */
    public function storePhoto(Request $request, int $customer, SetCustomerPhoto $set): JsonResponse
    {
        $request->validate(['photo' => Pictures::RULES]);
        /** @var UploadedFile $file */
        $file = $request->file('photo');

        return $this->respond($set($this->user($request), $this->find($customer), $file), $request);
    }

    public function destroyPhoto(Request $request, int $customer, SetCustomerPhoto $set): JsonResponse
    {
        return $this->respond($set($this->user($request), $this->find($customer), null), $request);
    }

    /**
     * The photo, for people who may see customers.
     */
    public function photo(int $customer, Pictures $pictures): StreamedResponse
    {
        $record = $this->find($customer);

        if ($record->photo_path === null || ! $pictures->exists(Customer::PHOTO_DISK, $record->photo_path)) {
            throw new RecordNotFound;
        }

        return $pictures->response(Customer::PHOTO_DISK, $record->photo_path);
    }

    /**
     * Inside the current business only; another salon's customer is not found.
     */
    private function find(int $id): Customer
    {
        return Customer::query()->whereKey($id)->first() ?? throw new RecordNotFound;
    }

    private function respond(Customer $customer, Request $request, int $status = 200): JsonResponse
    {
        return ApiResponse::success(CustomerPresenter::customer($customer, CustomerPresenter::canSeeContact($this->user($request))), status: $status);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
