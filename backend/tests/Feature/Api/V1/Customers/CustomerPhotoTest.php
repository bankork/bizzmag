<?php

namespace Tests\Feature\Api\V1\Customers;

use App\Domain\Audit\AuditEvent;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Permissions\SystemRole;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsVisits;

/**
 * An optional customer photo: kept privately, served only to people who see
 * customers, replaced with a new address, and deleted with their personal data.
 */
class CustomerPhotoTest extends ApiTestCase
{
    use BuildsVisits;

    public function test_the_desk_adds_replaces_and_removes_a_photo(): void
    {
        Storage::fake(Customer::PHOTO_DISK);
        $salon = $this->installSalon();
        $customer = $this->customer($salon['business']->id);
        $this->signIn($salon['owner']);

        $first = $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.photo_url');
        $this->assertStringStartsWith("customers/{$customer->id}/photo?v=", (string) $first);
        $oldPath = (string) $customer->refresh()->photo_path;
        $this->assertStringStartsWith("customer-photos/{$salon['business']->id}/", $oldPath);
        $this->get('api/v1/'.$first)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($first, $this->getJson('api/v1/customers')->json('data.0.photo_url'));

        $second = $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->image('new.png')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.photo_url');
        $this->assertNotSame($first, $second);
        Storage::disk(Customer::PHOTO_DISK)->assertMissing($oldPath);

        $this->deleteJson("api/v1/customers/{$customer->id}/photo")->assertOk()->assertJsonPath('data.photo_url', null);
        $this->assertSame([], Storage::disk(Customer::PHOTO_DISK)->allFiles());
        $this->assertSame(['added', 'replaced', 'removed'], AuditEvent::query()->where('action', 'customer.photo_changed')->orderBy('id')->get()->map(fn (AuditEvent $event) => $event->after['photo'])->all());
    }

    public function test_only_pictures_are_kept_and_other_salons_and_staff_without_customer_access_cannot_see_it(): void
    {
        Storage::fake(Customer::PHOTO_DISK);
        $salon = $this->installSalon();
        $customer = $this->customer($salon['business']->id);
        $this->signIn($salon['owner']);

        $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->create('face.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('photo');
        $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->image('big.jpg')->size(6000)], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->image('face.webp')], ['Accept' => 'application/json'])->assertOk();

        $employee = $this->staffMember($salon['business'], SystemRole::Employee);
        $this->as($employee)->getJson("api/v1/customers/{$customer->id}/photo")->assertForbidden();
        $other = $this->installSalon('Other Salon', 'owner@other.test');
        $this->as($other['owner'])->getJson("api/v1/customers/{$customer->id}/photo")->assertNotFound();
    }

    public function test_removing_personal_data_deletes_the_photo(): void
    {
        Storage::fake(Customer::PHOTO_DISK);
        $salon = $this->installSalon();
        $customer = $this->customer($salon['business']->id);
        $this->signIn($salon['owner']);
        $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])->assertOk();

        $this->postJson("api/v1/customers/{$customer->id}/anonymise", ['confirm' => 'REMOVE'])->assertOk()->assertJsonPath('data.photo_url', null);

        $this->assertSame([], Storage::disk(Customer::PHOTO_DISK)->allFiles());
        $this->getJson("api/v1/customers/{$customer->id}/photo")->assertNotFound();
        $this->post("api/v1/customers/{$customer->id}/photo", ['photo' => UploadedFile::fake()->image('face.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('code', 'CUSTOMER_REMOVED');
    }

    private function customer(int $businessId): Customer
    {
        return app(CurrentBusiness::class)->within($businessId, fn () => Customer::factory()->create(['name' => 'Funke Adeyemi']));
    }
}
