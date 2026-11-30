<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Documents\Models\SharedDocumentLink;
use App\Domain\Documents\Support\DocumentLibrary;
use App\Domain\Shared\Audit\AuditEntry;
use App\Domain\Shared\Audit\AuditRecorder;
use App\Models\User;

/**
 * Stops a share link from working before it expires (SEC-022).
 */
final class RevokeShareLink
{
    public function __construct(
        private readonly DocumentLibrary $documents,
        private readonly AuditRecorder $audit,
    ) {}

    public function __invoke(User $actor, SharedDocumentLink $link): SharedDocumentLink
    {
        if ($link->revoked_at === null) {
            $link->forceFill(['revoked_at' => now()])->save();

            $this->audit->record(new AuditEntry('document.link_revoked', 'shared_document_link', $link->id,
                after: ['document_type' => $link->document_type->value, 'document_id' => $link->document_id],
                actorId: $actor->id, orderId: $this->documents->orderOf($this->documents->find($link->document_type, $link->document_id))->id));
        }

        return $link;
    }
}
