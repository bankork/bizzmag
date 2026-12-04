<?php

namespace Tests\Feature\Api\V1\Catalogue;

use App\Domain\Audit\AuditEvent;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Identity\Permissions\SystemRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsVisits;

/**
 * An optional menu image for a service or product: set by people who manage
 * the catalogue, seen by everyone signed in to the salon.
 */
class ItemImageTest extends ApiTestCase
{
    use BuildsVisits;

    public function test_the_owner_adds_and_removes_a_menu_image_that_staff_can_see(): void
    {
        Storage::fake(CatalogueItem::IMAGE_DISK);
        $salon = $this->installSalon();
        $item = $this->service($salon['business'], 'Knotless braids', 3_000_000);
        $this->signIn($salon['owner']);

        $url = $this->post("api/v1/catalogue/items/{$item->id}/image", ['image' => UploadedFile::fake()->image('braids.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.image_url');
        $this->assertStringStartsWith("catalogue/items/{$item->id}/image?v=", (string) $url);
        $this->assertSame($url, $this->getJson('api/v1/catalogue/items')->json('data.0.image_url'));

        $employee = $this->staffMember($salon['business'], SystemRole::Employee);
        $this->as($employee)->get('api/v1/'.$url)->assertOk();
        $this->postJson("api/v1/catalogue/items/{$item->id}/image", [])->assertForbidden();

        $this->as($salon['owner'])->deleteJson("api/v1/catalogue/items/{$item->id}/image")->assertOk()->assertJsonPath('data.image_url', null);
        $this->assertSame([], Storage::disk(CatalogueItem::IMAGE_DISK)->allFiles());
        $this->assertSame(2, AuditEvent::query()->where('action', 'catalogue.image_changed')->count());
    }

    public function test_variants_use_their_service_image_and_other_salons_cannot_see_it(): void
    {
        Storage::fake(CatalogueItem::IMAGE_DISK);
        $salon = $this->installSalon();
        $service = $this->serviceWithVariants($salon['business'], 'Box braids', ['Medium' => 2_500_000]);
        $variant = $service->variants()->withoutGlobalScopes()->firstOrFail();
        $this->signIn($salon['owner']);

        $this->post("api/v1/catalogue/items/{$variant->id}/image", ['image' => UploadedFile::fake()->image('v.jpg')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('image');
        $this->post("api/v1/catalogue/items/{$service->id}/image", ['image' => UploadedFile::fake()->create('menu.txt', 2, 'text/plain')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->post("api/v1/catalogue/items/{$service->id}/image", ['image' => UploadedFile::fake()->image('box.png')], ['Accept' => 'application/json'])->assertOk();

        $other = $this->installSalon('Other Salon', 'owner@other.test');
        $this->as($other['owner'])->getJson("api/v1/catalogue/items/{$service->id}/image")->assertNotFound();
    }
}
