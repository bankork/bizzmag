<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Documents\Exceptions\LinkExpired;
use App\Domain\Documents\Models\SharedDocumentLink;
use App\Domain\Documents\Support\DocumentLibrary;
use App\Domain\Shared\Tenancy\CurrentBusiness;

/**
 * Opens the one document a share link names, without signing in
 * (SEC-022). Unknown, expired and revoked links all answer the same.
 * Each open is counted.
 */
final class OpenSharedDocument
{
    public function __construct(
        private readonly DocumentLibrary $documents,
        private readonly CurrentBusiness $business,
    ) {}

    /**
     * @return array{filename: string, pdf: string}
     */
    public function __invoke(string $token): array
    {
        $link = SharedDocumentLink::query()->withoutGlobalScopes()->where('token_hash', SharedDocumentLink::hash($token))->first();

        if ($link === null || ! $link->isUsable()) {
            throw new LinkExpired;
        }

        return $this->business->within($link->business_id, function () use ($link): array {
            $document = $this->documents->find($link->document_type, $link->document_id);
            $link->forceFill(['opened_count' => $link->opened_count + 1, 'last_opened_at' => now()])->save();

            return ['filename' => $this->documents->filename($document), 'pdf' => $this->documents->pdf($document)];
        });
    }
}
