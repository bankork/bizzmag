<?php

namespace Tests\Feature\Api\V1\Documents;

use App\Domain\Documents\Actions\RenderReceiptPdf;
use App\Domain\Documents\Mail\DocumentMail;
use App\Domain\Documents\Models\DocumentDelivery;
use App\Domain\Documents\Models\SharedDocumentLink;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsPayments;

/**
 * Receipts, share links and email (FR-RCT-001 to 010, SEC-022, INT-002).
 */
class DocumentTest extends ApiTestCase
{
    use BuildsPayments;

    public function test_a_receipt_prints_from_its_snapshot_with_the_part_payment_label(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $payment = $this->pay($salon['cashier'], $order, 1_000_000, reference: 'Paid at the desk');

        $this->as($salon['cashier'])->getJson("api/v1/receipts/{$payment->receipt->id}")->assertOk()
            ->assertJsonPath('data.part_payment', true)->assertJsonPath('data.balance_kobo', 2_000_000)->assertJsonPath('data.invoice_number', null);
        $response = $this->as($salon['cashier'])->get("api/v1/receipts/{$payment->receipt->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());

        // Later changes to the visit do not change what the receipt says.
        $this->finalise($salon['cashier'], $order);
        $data = app(CurrentBusiness::class)->within($salon['business']->id, fn () => app(RenderReceiptPdf::class)->data($payment->receipt->refresh()));
        $this->assertSame(['₦10,000.00', '₦30,000.00', '₦20,000.00', 'Cash', 'Funke'], [
            $data['receipt']['amount'], $data['receipt']['total'], $data['receipt']['balance'], $data['receipt']['method'], $data['receipt']['customer'],
        ]);
        $html = view('documents.receipt', $data)->render();
        $this->assertStringContainsString('Part payment, visit not yet invoiced', $html);
        $this->assertStringNotContainsString('Ada', $html);
        $this->assertStringNotContainsString('Kemi', $html);
    }

    public function test_a_share_link_opens_one_document_without_signing_in_until_it_expires_or_is_revoked(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);

        $created = $this->as($salon['cashier'])->postJson('api/v1/documents/share-links', ['document_type' => 'invoice', 'document_id' => $invoice->id])
            ->assertCreated()->json('data');
        $token = basename(parse_url($created['url'], PHP_URL_PATH));

        $this->assertSame(22, strlen($token), '128 random bits, URL-safe base64');
        $link = SharedDocumentLink::query()->withoutGlobalScopes()->sole();
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertStringNotContainsString($token, (string) json_encode($link->getAttributes()));
        $this->assertTrue($link->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertStringStartsWith('https://wa.me/?text=', $created['whatsapp_url']);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get("api/v1/share/{$token}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('api/v1/share/'.str_repeat('A', 22))->assertStatus(410);
        $this->assertSame(1, $link->refresh()->opened_count);

        $this->travel(8)->days();
        $this->get("api/v1/share/{$token}")->assertStatus(410)->assertSee('no longer works');
        $this->travelBack();

        $this->as($salon['cashier'])->postJson("api/v1/share-links/{$link->id}/revoke")->assertOk();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get("api/v1/share/{$token}")->assertStatus(410);
    }

    public function test_the_whatsapp_link_is_addressed_to_the_guest_when_a_phone_is_known(): void
    {
        $salon = $this->salonWithStaff();
        $order = $this->openVisit($salon['business'], $salon['cashier'], [['catalogue_item_id' => $this->service($salon['business'], 'Wash', 300_000)->id]], ['guest_name' => 'Zainab', 'guest_phone' => '0803 123 4567']);
        $payment = $this->pay($salon['cashier'], $order, 300_000);

        $this->as($salon['cashier'])->postJson('api/v1/documents/share-links', ['document_type' => 'receipt', 'document_id' => $payment->receipt->id])
            ->assertCreated()->assertJsonPath('data.whatsapp_url', fn (string $url) => str_starts_with($url, 'https://wa.me/2348031234567?text=Receipt%20RCT-'));
    }

    public function test_the_public_link_is_rate_limited(): void
    {
        RateLimiter::clear('share');

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->get('api/v1/share/'.str_repeat('B', 22))->assertStatus(410);
        }

        $this->get('api/v1/share/'.str_repeat('B', 22))->assertStatus(429);
    }

    public function test_an_email_sends_the_pdf_and_records_that_it_was_sent(): void
    {
        Mail::fake();
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $payment = $this->pay($salon['cashier'], $order, 3_000_000);

        $this->as($salon['cashier'])->postJson('api/v1/documents/email', ['document_type' => 'receipt', 'document_id' => $payment->receipt->id, 'email' => 'funke@example.com'])
            ->assertStatus(202)->assertJsonPath('data.status', 'sent');

        Mail::assertSent(DocumentMail::class, fn (DocumentMail $mail) => $mail->hasTo('funke@example.com')
            && str_starts_with($mail->title, 'Receipt RCT-')
            && count($mail->attachments()) === 1);
        $this->as($salon['cashier'])->getJson("api/v1/orders/{$order->id}/payments")->assertOk()
            ->assertJsonPath('data.deliveries.0.recipient', 'funke@example.com')->assertJsonPath('data.deliveries.0.status', 'sent');
    }

    public function test_a_failed_email_is_recorded_for_the_desk_to_see(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection to the mail server refused'));
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);

        $this->as($salon['cashier'])->postJson('api/v1/documents/email', ['document_type' => 'invoice', 'document_id' => $invoice->id, 'email' => 'funke@example.com'])
            ->assertStatus(202)->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'Connection to the mail server refused');
        $this->assertSame(1, DocumentDelivery::query()->withoutGlobalScopes()->count());
    }

    public function test_an_email_needs_a_valid_address_and_staff_cannot_share(): void
    {
        $salon = $this->salonWithStaff();
        [$order] = $this->thirtyThousandVisit($salon);
        $invoice = $this->finalise($salon['cashier'], $order);

        $this->as($salon['cashier'])->postJson('api/v1/documents/email', ['document_type' => 'invoice', 'document_id' => $invoice->id, 'email' => 'not an email'])->assertStatus(422);
        $this->as($salon['ada'])->postJson('api/v1/documents/share-links', ['document_type' => 'invoice', 'document_id' => $invoice->id])->assertForbidden();
    }
}
