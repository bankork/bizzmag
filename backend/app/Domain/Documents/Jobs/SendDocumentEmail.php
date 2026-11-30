<?php

namespace App\Domain\Documents\Jobs;

use App\Domain\Business\Models\Business;
use App\Domain\Documents\Mail\DocumentMail;
use App\Domain\Documents\Models\DeliveryStatus;
use App\Domain\Documents\Models\DocumentDelivery;
use App\Domain\Documents\Support\DocumentLibrary;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one queued document email and records the outcome on its delivery
 * row (FR-RCT-009). On shared hosting the scheduler runs the queue worker
 * every minute. A failure is recorded, not retried, so the desk sees it
 * and can send again.
 */
final class SendDocumentEmail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $businessId,
        public readonly int $deliveryId,
    ) {}

    public function handle(CurrentBusiness $business, DocumentLibrary $documents): void
    {
        $business->within($this->businessId, function () use ($documents): void {
            $delivery = DocumentDelivery::query()->find($this->deliveryId);

            if ($delivery === null || $delivery->status !== DeliveryStatus::Queued) {
                return;
            }

            try {
                $document = $documents->find($delivery->document_type, $delivery->document_id);
                $order = $documents->orderOf($document);

                Mail::to($delivery->recipient)->send(new DocumentMail(
                    title: $documents->title($document),
                    businessName: Business::query()->findOrFail($this->businessId)->name,
                    customerName: $order->displayName(),
                    pdf: $documents->pdf($document),
                    filename: $documents->filename($document),
                ));

                $delivery->forceFill(['status' => DeliveryStatus::Sent, 'sent_at' => now()])->save();
            } catch (Throwable $error) {
                Log::warning('A document email could not be sent.', ['delivery_id' => $delivery->id, 'error' => $error->getMessage()]);
                $delivery->forceFill(['status' => DeliveryStatus::Failed, 'error' => Str::limit($error->getMessage(), 480)])->save();
            }
        });
    }
}
