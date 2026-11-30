<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Documents\Jobs\SendDocumentEmail;
use App\Domain\Documents\Models\DeliveryStatus;
use App\Domain\Documents\Models\DocumentDelivery;
use App\Domain\Documents\Models\DocumentType;
use App\Domain\Documents\Support\DocumentLibrary;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Emails an invoice or receipt as a PDF through the salon's SMTP account
 * (FR-RCT-009, INT-002). The send is queued once the request commits; the
 * delivery row records whether it was sent or failed.
 */
final class SendDocumentByEmail
{
    public function __construct(
        private readonly DocumentLibrary $documents,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, DocumentType $type, int $documentId, string $email): DocumentDelivery
    {
        return DB::transaction(function () use ($actor, $type, $documentId, $email): DocumentDelivery {
            $document = $this->documents->find($type, $documentId);
            $order = $this->documents->orderOf($document);

            $delivery = DocumentDelivery::query()->create([
                'document_type' => $type,
                'document_id' => $document->id,
                'service_order_id' => $order->id,
                'channel' => DocumentDelivery::EMAIL,
                'recipient' => $email,
                'status' => DeliveryStatus::Queued,
                'created_by' => $actor->id,
            ]);

            $this->audit->record(new AuditEntry('document.emailed', 'document_delivery', $delivery->id, after: [
                'document_type' => $type->value,
                'document' => $this->documents->title($document),
            ], actorId: $actor->id, orderId: $order->id));

            SendDocumentEmail::dispatch($delivery->business_id, $delivery->id)->afterCommit();

            return $delivery;
        });
    }
}
