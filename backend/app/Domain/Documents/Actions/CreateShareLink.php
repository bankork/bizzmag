<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Business\Settings\BusinessSettings;
use App\Domain\Documents\Models\DocumentType;
use App\Domain\Documents\Models\SharedDocumentLink;
use App\Domain\Documents\Support\DocumentLibrary;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;

/**
 * Makes a link that opens one invoice or receipt without signing in, for
 * WhatsApp (FR-RCT-005b, SEC-022): a random 128-bit token, of which only
 * the hash is stored, valid for windows.share_link_days (default 7).
 */
final class CreateShareLink
{
    public function __construct(
        private readonly DocumentLibrary $documents,
        private readonly BusinessSettings $settings,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @return array{link: SharedDocumentLink, url: string}
     */
    public function __invoke(User $actor, DocumentType $type, int $documentId): array
    {
        $document = $this->documents->find($type, $documentId);
        $token = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        $link = SharedDocumentLink::query()->create([
            'token_hash' => SharedDocumentLink::hash($token),
            'document_type' => $type,
            'document_id' => $document->id,
            'expires_at' => now()->addDays($this->settings->integer('windows.share_link_days')),
            'created_by' => $actor->id,
        ]);

        $this->audit->record(new AuditEntry('document.link_created', 'shared_document_link', $link->id, after: [
            'document_type' => $type->value,
            'document_id' => $document->id,
            'expires_at' => $link->expires_at->toIso8601String(),
        ], actorId: $actor->id, orderId: $this->documents->orderOf($document)->id));

        return ['link' => $link, 'url' => route('api.v1.share.show', ['token' => $token])];
    }
}
