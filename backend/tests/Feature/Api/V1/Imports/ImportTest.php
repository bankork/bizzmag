<?php

namespace Tests\Feature\Api\V1\Imports;

use App\Domain\Audit\AuditEvent;
use App\Domain\Catalogue\Models\CatalogueItem;
use App\Domain\Customers\Models\Customer;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Imports\Models\ImportRowResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * Imports (SRS §4.21): templates, a check before anything is saved, row
 * errors, duplicates skipped or created, all-or-nothing saving, history,
 * and owner only.
 */
class ImportTest extends ApiTestCase
{
    use BuildsClosings;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function csv(string $content, string $name = 'customers.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_a_customer_file_is_checked_with_row_errors_and_nothing_is_saved_until_fixed(): void
    {
        $salon = $this->salonWithStaff();
        $file = "name,phone,email,notes\nFunmilayo Adebayo,0803 555 0142,funmi@example.com,Knotless\n,0812 555 0199,,\nTemi,12345,not-an-email,\n";

        $batch = $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv($file)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'checked')
            ->assertJsonPath('data.total_rows', 3)
            ->assertJsonPath('data.valid_rows', 1)
            ->assertJsonPath('data.invalid_rows', 2)
            ->json('data');

        $rows = $this->as($salon['owner'])->getJson("api/v1/imports/{$batch['id']}/rows")->assertOk()->json('data');
        $this->assertSame([3, 4, 2], array_column($rows, 'row_no'));
        $this->assertSame(['A name is needed.'], $rows[0]['errors']['name']);
        $this->assertArrayHasKey('phone', $rows[1]['errors']);
        $this->assertArrayHasKey('email', $rows[1]['errors']);

        $this->as($salon['owner'])->postJson("api/v1/imports/{$batch['id']}/commit")->assertStatus(409)->assertJsonPath('code', 'IMPORT_NOT_CHECKED');
        $this->assertSame(0, Customer::query()->withoutGlobalScopes()->count());
        $stored = (string) ImportBatch::query()->withoutGlobalScopes()->value('stored_path');
        Storage::disk('local')->assertExists($stored);
        $this->as($salon['owner'])->postJson("api/v1/imports/{$batch['id']}/discard")->assertOk()->assertJsonPath('data.status', 'discarded');
        Storage::disk('local')->assertMissing($stored);
    }

    public function test_duplicates_by_phone_are_skipped_or_created_as_the_owner_chooses(): void
    {
        $salon = $this->salonWithStaff();
        $this->as($salon['cashier'])->postJson('api/v1/customers', ['name' => 'Funmi A.', 'phone' => '08035550142'])->assertCreated();
        $file = "Name,Phone,Email\nFunmilayo Adebayo,+234 803 555 0142,\nChiamaka Obi,0812 555 0199,\nChi Obi,08125550199,\n";

        $first = $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv($file)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.duplicate_rows', 2)->assertJsonPath('data.valid_rows', 1)->json('data');
        $rows = $this->as($salon['owner'])->getJson("api/v1/imports/{$first['id']}/rows?filter[outcome]=duplicate")->assertOk()->json('data');
        $this->assertSame(['Funmi A., already a customer', 'Row 3 of this file'], array_column($rows, 'duplicate_of'));

        $this->as($salon['owner'])->postJson("api/v1/imports/{$first['id']}/commit", ['create_duplicates' => false])->assertOk()
            ->assertJsonPath('data.status', 'imported')->assertJsonPath('data.created_count', 1)->assertJsonPath('data.skipped_count', 2);
        $this->assertSame(2, Customer::query()->withoutGlobalScopes()->count());

        $second = $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv("name,phone\nFunmilayo Adebayo,08035550142\n")], ['Accept' => 'application/json'])->json('data');
        $this->as($salon['owner'])->postJson("api/v1/imports/{$second['id']}/commit", ['create_duplicates' => true])->assertOk()->assertJsonPath('data.created_count', 1);
        $this->assertSame(2, Customer::query()->withoutGlobalScopes()->where('phone_e164', '+2348035550142')->count());
        $this->assertSame(2, AuditEvent::query()->where('action', 'import.committed')->count());
        $this->as($salon['owner'])->getJson('api/v1/imports')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_same_rows_in_excel_and_csv_give_the_same_check(): void
    {
        $salon = $this->salonWithStaff();
        $rows = [
            ['name', 'phone', 'email', 'notes'],
            ['Funmilayo Adebayo', '0803 555 0142', 'funmi@example.com', 'Knotless'],
            ['', '0812 555 0199', '', ''],
            ['Temi', '12345', 'not-an-email', ''],
        ];

        $path = tempnam(sys_get_temp_dir(), 'customers').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ($rows as $cells) {
            $writer->addRow(Row::fromValues($cells));
        }

        $writer->close();
        $xlsx = new UploadedFile($path, 'customers.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $csv = $this->csv(implode("\n", array_map(fn (array $cells) => implode(',', $cells), $rows))."\n");

        $results = [];

        foreach (['csv' => $csv, 'xlsx' => $xlsx] as $kind => $file) {
            $batch = $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $file], ['Accept' => 'application/json'])
                ->assertCreated()->json('data');
            $results[$kind] = [
                array_intersect_key($batch, array_flip(['status', 'total_rows', 'valid_rows', 'invalid_rows', 'duplicate_rows'])),
                array_map(
                    fn (array $row) => [$row['row_no'], $row['outcome'], array_keys($row['errors'] ?? [])],
                    $this->as($salon['owner'])->getJson("api/v1/imports/{$batch['id']}/rows")->assertOk()->json('data'),
                ),
            ];
        }

        $this->assertSame($results['csv'], $results['xlsx']);
        $this->assertSame(1, $results['csv'][0]['valid_rows']);
    }

    public function test_a_price_list_in_excel_creates_categories_items_and_variants_and_skips_what_exists(): void
    {
        $salon = $this->salonWithStaff();
        $this->service($salon['business'], 'Wash and blow-dry', 600_000);
        $path = tempnam(sys_get_temp_dir(), 'prices').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ([
            ['type', 'category', 'name', 'variant', 'price', 'taxable', 'split', 'primary_share', 'description'],
            ['service', 'Braids', 'Knotless braids', 'Shoulder length', 25000, 'yes', 'primary_assistant', 60, ''],
            ['service', 'Braids', 'Knotless braids', 'Waist length', '35,000', 'yes', 'primary_assistant', 60, ''],
            ['service', 'Services', 'Wash and blow-dry', '', 6000, '', '', '', ''],
            ['product', 'Hair products', 'Edge control', '', 5000.5, 'no', '', '', '100 ml jar'],
        ] as $cells) {
            $writer->addRow(Row::fromValues($cells));
        }

        $writer->close();
        $file = new UploadedFile($path, 'prices.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $batch = $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'catalogue', 'file' => $file], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.valid_rows', 3)->assertJsonPath('data.duplicate_rows', 1)->json('data');
        $this->as($salon['owner'])->postJson("api/v1/imports/{$batch['id']}/commit", ['create_duplicates' => true])->assertOk()
            ->assertJsonPath('data.created_count', 3)->assertJsonPath('data.skipped_count', 1);

        $braids = CatalogueItem::query()->withoutGlobalScopes()->where('name', 'Knotless braids')->firstOrFail();
        $this->assertTrue($braids->has_variants);
        $this->assertSame(6000, $braids->primary_share_bp);
        $this->assertSame([2_500_000, 3_500_000], CatalogueItem::query()->withoutGlobalScopes()->where('parent_id', $braids->id)->orderBy('id')->pluck('price_kobo')->all());
        $edge = CatalogueItem::query()->withoutGlobalScopes()->where('name', 'Edge control')->firstOrFail();
        $this->assertSame(500_050, $edge->price_kobo);
        $this->assertFalse($edge->taxable);
        $this->assertTrue($edge->quantity_allowed);
    }

    public function test_a_file_that_is_not_the_template_is_refused_with_the_reason(): void
    {
        $salon = $this->salonWithStaff();

        $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv("full name,mobile\nAda,0803\n")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'IMPORT_FILE_INVALID')
            ->assertJsonPath('message', 'Missing column(s): name. Unknown column(s): full name, mobile. Use the Customers template.');
        $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv("name,phone\n")], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('code', 'IMPORT_FILE_INVALID');
        $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => UploadedFile::fake()->create('photo.png', 10, 'image/png')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertSame(0, ImportBatch::query()->withoutGlobalScopes()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_if_one_row_fails_while_saving_nothing_from_the_file_is_kept(): void
    {
        $salon = $this->salonWithStaff();
        $batch = $this->as($salon['owner'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv("name,phone\nAda,08035550101\nBisi,08035550102\n")], ['Accept' => 'application/json'])->json('data');
        $this->as($salon['cashier'])->postJson('api/v1/customers', ['name' => 'Bisi Early', 'phone' => '08035550102'])->assertCreated();
        ImportRowResult::query()->where('row_no', 3)->update(['values' => json_encode(['name' => str_repeat('x', 300), 'phone' => null, 'email' => null, 'notes' => null])]);

        $this->as($salon['owner'])->postJson("api/v1/imports/{$batch['id']}/commit")->assertStatus(422)->assertJsonPath('code', 'IMPORT_FAILED');
        $this->assertSame(['Bisi Early'], Customer::query()->withoutGlobalScopes()->pluck('name')->all());
        $this->assertSame('failed', ImportBatch::query()->withoutGlobalScopes()->value('status')->value);
    }

    public function test_templates_download_and_only_the_owner_imports(): void
    {
        $salon = $this->salonWithStaff();

        $this->as($salon['owner'])->get('api/v1/imports/templates/catalogue')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="price-list-template.csv"')
            ->assertSee('type,category,name,variant,price,taxable,split,primary_share,description', false);
        $this->as($salon['owner'])->get('api/v1/imports/templates/customers?format=xlsx')->assertOk()->assertDownload('customers-template.xlsx');
        $this->as($salon['supervisor'])->getJson('api/v1/imports')->assertForbidden();
        $this->as($salon['cashier'])->post('api/v1/imports', ['type' => 'customers', 'file' => $this->csv("name\nAda\n")], ['Accept' => 'application/json'])->assertForbidden();
    }
}
