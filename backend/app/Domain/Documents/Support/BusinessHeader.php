<?php

namespace App\Domain\Documents\Support;

use App\Domain\Business\Actions\UpdateLogo;
use App\Domain\Business\Models\Business;
use Illuminate\Support\Facades\Storage;

/**
 * The salon's name, contact lines and logo at the top of every document.
 */
final class BusinessHeader
{
    /**
     * @return array{name: string, address: ?string, phone: ?string, email: ?string, footer: ?string, logo: ?string}
     */
    public function for(Business $business, ?string $footer): array
    {
        return [
            'name' => $business->name,
            'address' => $business->address,
            'phone' => $business->phone,
            'email' => $business->email,
            'footer' => $footer,
            'logo' => $this->logo($business),
        ];
    }

    private function logo(Business $business): ?string
    {
        if ($business->logo_path === null || ! Storage::disk(UpdateLogo::DISK)->exists($business->logo_path)) {
            return null;
        }

        $mime = Storage::disk(UpdateLogo::DISK)->mimeType($business->logo_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk(UpdateLogo::DISK)->get($business->logo_path));
    }
}
