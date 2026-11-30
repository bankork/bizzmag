<?php

namespace Tests\Feature\Console\Commands;

use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Orders\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\BuildsSalon;
use Tests\TestCase;

/**
 * Staging set-up for the pilot (P5 plan M2): the real price list and staff
 * from CSV files, no demo visits, never in production.
 */
class PilotCommandTest extends TestCase
{
    use BuildsSalon;
    use LazilyRefreshDatabase;

    private const PRICES = __DIR__.'/../../../../../docs/pilot/prices-template.csv';

    private const STAFF = __DIR__.'/../../../../../docs/pilot/staff-template.csv';

    public function test_loads_the_templates_once_and_gives_new_staff_one_time_passwords(): void
    {
        $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');

        $this->artisan('app:pilot', ['--prices' => self::PRICES, '--staff' => self::STAFF, '--force' => true])
            ->expectsOutputToContain('Pilot data loaded')
            ->expectsOutputToContain('One-time password')
            ->assertSuccessful();

        $braids = CatalogueItem::query()->withoutGlobalScopes()->where('name', 'Knotless braids')->sole();
        $this->assertTrue($braids->has_variants);
        $this->assertSame(['Shoulder length' => 2_500_000, 'Waist length' => 3_500_000], CatalogueItem::query()->withoutGlobalScopes()
            ->where('parent_id', $braids->id)->orderBy('id')->pluck('price_kobo', 'name')->map(fn ($kobo) => (int) $kobo)->all());
        $this->assertSame(6000, $braids->primary_share_bp);
        $this->assertTrue(CatalogueItem::query()->withoutGlobalScopes()->where('name', 'Edge control')->sole()->quantity_allowed);
        $this->assertSame(5, User::query()->count());
        $this->assertTrue(User::query()->where('email', 'kemi@yoursalon.ng')->sole()->must_change_password);
        $this->assertSame(0, ServiceOrder::query()->withoutGlobalScopes()->count(), 'No demo visits.');

        $items = CatalogueItem::query()->withoutGlobalScopes()->count();
        $this->artisan('app:pilot', ['--prices' => self::PRICES, '--staff' => self::STAFF, '--force' => true])->assertSuccessful();
        $this->assertSame([$items, 5], [CatalogueItem::query()->withoutGlobalScopes()->count(), User::query()->count()]);
    }

    public function test_a_bad_row_loads_nothing_and_names_the_line(): void
    {
        $this->installSalon('Ivie\'s Place, Benin', 'owner@ivie.test');
        $prices = tempnam(sys_get_temp_dir(), 'prices');
        file_put_contents($prices, "type,category,name,variant,price,split,primary_share\nservice,Braids,Cornrows,,8000,equal,\nservice,Braids,Twists,,eight thousand,equal,\n");

        $this->artisan('app:pilot', ['--prices' => $prices, '--staff' => self::STAFF, '--force' => true])
            ->expectsOutputToContain('line 3')
            ->assertFailed();

        $this->assertSame(0, CatalogueItem::query()->withoutGlobalScopes()->count());
        $this->assertSame(1, User::query()->count());
    }

    public function test_refuses_production_a_missing_install_and_the_demo_salon(): void
    {
        $this->artisan('app:pilot', ['--prices' => self::PRICES, '--staff' => self::STAFF, '--force' => true])
            ->expectsOutputToContain('app:install first')->assertFailed();

        $this->installSalon('Adunni Hair & Beauty Studio', 'adunni@adunni.test');
        $this->artisan('app:pilot', ['--prices' => self::PRICES, '--staff' => self::STAFF, '--force' => true])
            ->expectsOutputToContain('demo salon')->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('app:pilot', ['--prices' => self::PRICES, '--staff' => self::STAFF, '--force' => true])
            ->expectsOutputToContain('cannot run in production')->assertFailed();
    }
}
