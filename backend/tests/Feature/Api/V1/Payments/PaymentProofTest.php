<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Domain\Audit\AuditEvent;
use App\Domain\Payments\Models\PaymentMethod;
use App\Domain\Payments\Models\PaymentProof;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\V1\ApiTestCase;
use Tests\Support\BuildsClosings;

/**
 * Optional proof of payment: a POS slip or transfer screenshot kept beside
 * the payment, once, privately, and only for people who see the payments.
 */
class PaymentProofTest extends ApiTestCase
{
    use BuildsClosings;

    public function test_the_desk_adds_a_proof_once_and_it_is_shown_with_the_payment(): void
    {
        Storage::fake(PaymentProof::DISK);
        $salon = $this->salonWithStaff();
        $order = $this->visitToPay($salon);
        $payment = $this->pay($salon['cashier'], $order, 1_000_000, PaymentMethod::Transfer, 'GTB FUNKE');

        $this->as($salon['cashier'])->post("api/v1/payments/{$payment->id}/proof", ['proof' => UploadedFile::fake()->image('slip.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.payments.0.proof.name', 'slip.jpg')
            ->assertJsonPath('data.payments.0.proof.by', 'Kemi Cashier');

        $proof = PaymentProof::query()->withoutGlobalScopes()->sole();
        Storage::disk(PaymentProof::DISK)->assertExists($proof->path);
        $this->assertStringStartsWith("payment-proofs/{$salon['business']->id}/", $proof->path);
        $this->assertTrue(AuditEvent::query()->where('action', 'payment.proof_added')->where('subject_id', $payment->id)->exists());

        $this->as($salon['supervisor'])->get("api/v1/payments/{$payment->id}/proof")->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->as($salon['cashier'])->post("api/v1/payments/{$payment->id}/proof", ['proof' => UploadedFile::fake()->image('other.png')], ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('code', 'PROOF_ALREADY_ATTACHED');
    }

    public function test_only_images_and_pdfs_are_kept_and_other_salons_and_staff_cannot_see_it(): void
    {
        Storage::fake(PaymentProof::DISK);
        $salon = $this->salonWithStaff();
        $payment = $this->pay($salon['cashier'], $this->visitToPay($salon), 1_000_000);

        $this->as($salon['cashier'])->post("api/v1/payments/{$payment->id}/proof", ['proof' => UploadedFile::fake()->create('notes.exe', 10)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('proof');
        $this->as($salon['cashier'])->post("api/v1/payments/{$payment->id}/proof", ['proof' => UploadedFile::fake()->create('slip.pdf', 6000, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->as($salon['cashier'])->post("api/v1/payments/{$payment->id}/proof", ['proof' => UploadedFile::fake()->create('slip.pdf', 200, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->as($salon['ada'])->get("api/v1/payments/{$payment->id}/proof", ['Accept' => 'application/json'])->assertForbidden();
        $other = $this->installSalon('Other Salon', 'owner@other.test');
        $this->as($other['owner'])->get("api/v1/payments/{$payment->id}/proof", ['Accept' => 'application/json'])->assertNotFound();
    }
}
