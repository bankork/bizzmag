<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\Exceptions\ProofAlreadyAttached;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentProof;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps a proof of payment (optional): a POS slip or transfer screenshot.
 * Stored privately under the salon's folder with a random name; one per
 * payment, never replaced. Recorded in the audit log.
 */
final class AttachPaymentProof
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function __invoke(User $actor, Payment $payment, UploadedFile $file): PaymentProof
    {
        if (PaymentProof::query()->where('payment_id', $payment->id)->exists()) {
            throw new ProofAlreadyAttached;
        }

        $path = $file->storeAs("payment-proofs/{$payment->business_id}", Str::uuid()->toString().'.'.$file->extension(), PaymentProof::DISK);

        if ($path === false) {
            throw new \RuntimeException('The proof could not be stored.');
        }

        try {
            return DB::transaction(function () use ($actor, $payment, $file, $path): PaymentProof {
                $proof = PaymentProof::query()->create([
                    'business_id' => $payment->business_id,
                    'payment_id' => $payment->id,
                    'path' => $path,
                    'original_name' => Str::limit($file->getClientOriginalName(), 140, ''),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => (int) $file->getSize(),
                    'uploaded_by' => $actor->id,
                ]);

                $this->audit->record(new AuditEntry('payment.proof_added', 'payment', $payment->id, after: ['file' => $proof->original_name, 'size_bytes' => $proof->size_bytes], orderId: $payment->service_order_id));

                return $proof;
            });
        } catch (\Throwable $error) {
            Storage::disk(PaymentProof::DISK)->delete($path);

            throw $error;
        }
    }
}
