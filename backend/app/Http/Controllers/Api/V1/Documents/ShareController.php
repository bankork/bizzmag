<?php

namespace App\Http\Controllers\Api\V1\Documents;

use App\Domain\Documents\Actions\OpenSharedDocument;
use App\Domain\Documents\Exceptions\LinkExpired;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * The public end of a share link (FR-RCT-005b, SEC-022): no sign-in, one
 * document, rate limited per address. A customer opens it from WhatsApp in
 * a browser, so an expired link gets a short page rather than JSON.
 */
class ShareController extends Controller
{
    public function __invoke(string $token, OpenSharedDocument $open): Response
    {
        try {
            ['filename' => $filename, 'pdf' => $pdf] = $open($token);
        } catch (LinkExpired $expired) {
            return response(view('documents.link-expired', ['message' => $expired->getMessage()])->render(), 410, [
                'Content-Type' => 'text/html; charset=utf-8',
                'Cache-Control' => 'no-store',
                'X-Robots-Tag' => 'noindex',
            ]);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
