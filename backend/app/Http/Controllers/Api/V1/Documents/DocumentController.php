<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Business\Models\Business;
use App\Domain\Documents\Actions\CreateShareLink;
use App\Domain\Documents\Actions\RenderReceiptPdf;
use App\Domain\Documents\Actions\RevokeShareLink;
use App\Domain\Documents\Actions\SendDocumentByEmail;
use App\Domain\Documents\Models\SharedDocumentLink;
use App\Domain\Documents\Support\DocumentLibrary;
use App\Domain\Payments\Models\Receipt;
use App\Domain\Shared\Exceptions\RecordNotFound;
use App\Domain\Shared\Tenancy\CurrentBusiness;
use App\Http\Controllers\Api\V1\Concerns\FindsVisits;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PaymentPresenter;
use App\Http\Requests\V1\Documents\DocumentRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Receipts, share links and email (SRS §4.14). Everything here needs
 * document.share. A share link opens one document only (SEC-022); an email
 * is queued and its outcome recorded (FR-RCT-009).
 */
class DocumentController extends Controller
{
    use FindsVisits;

    public function receipt(int $receipt, PaymentPresenter $payments): JsonResponse
    {
        return ApiResponse::success($payments->receipt($this->findReceipt($receipt)));
    }

    public function receiptPdf(int $receipt, RenderReceiptPdf $render): Response
    {
        $found = $this->findReceipt($receipt);

        return response($render($found), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9\-_.]/', '-', $found->number).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function shareLink(DocumentRequest $request, CreateShareLink $create, DocumentLibrary $documents): JsonResponse
    {
        ['link' => $link, 'url' => $url] = $create($this->viewer($request), $request->type(), $request->documentId());
        $document = $documents->find($request->type(), $request->documentId());
        $order = $documents->orderOf($document);
        $phone = $order->customer->phone_e164 ?? $order->guest_phone_e164;
        $message = "{$documents->title($document)} from {$this->businessName()}: {$url}";

        return ApiResponse::success([
            'id' => $link->id,
            'url' => $url,
            'expires_at' => $link->expires_at->toIso8601String(),
            'message' => $message,
            'whatsapp_url' => 'https://wa.me/'.($phone === null ? '' : ltrim($phone, '+')).'?text='.rawurlencode($message),
        ], status: 201);
    }

    public function revokeLink(Request $request, int $link, RevokeShareLink $revoke): JsonResponse
    {
        $found = SharedDocumentLink::query()->whereKey($link)->first() ?? throw new RecordNotFound;
        $revoke($this->viewer($request), $found);

        return ApiResponse::success(['id' => $found->id, 'revoked_at' => $found->revoked_at?->toIso8601String()]);
    }

    public function email(DocumentRequest $request, SendDocumentByEmail $send, PaymentPresenter $payments): JsonResponse
    {
        $delivery = $send($this->viewer($request), $request->type(), $request->documentId(), $request->email());

        return ApiResponse::success($payments->delivery($delivery->refresh()), status: 202);
    }

    private function findReceipt(int $id): Receipt
    {
        return Receipt::query()->whereKey($id)->first() ?? throw new RecordNotFound;
    }

    private function businessName(): string
    {
        return (string) Business::query()->whereKey(app(CurrentBusiness::class)->require())->value('name');
    }
}
