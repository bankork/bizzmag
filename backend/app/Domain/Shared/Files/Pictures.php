<?php

namespace App\Domain\Shared\Files;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pictures kept privately on the salon's own disk: a customer's photo or a
 * menu image. Each upload gets a new random name, so a replaced picture is
 * never served from a cache, and the old file is deleted only once the
 * database change is committed.
 */
final class Pictures
{
    public const RULES = ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    /**
     * Stores the file under "{folder}/{business}/" and runs $save with its
     * path inside a transaction. On failure the new file is removed.
     *
     * @template T
     *
     * @param  \Closure(string): T  $save
     * @return T
     */
    public function store(string $disk, string $folder, int $businessId, UploadedFile $file, \Closure $save): mixed
    {
        $path = $file->storeAs("{$folder}/{$businessId}", Str::uuid()->toString().'.'.$file->extension(), $disk);

        if ($path === false) {
            throw new \RuntimeException('The picture could not be stored.');
        }

        try {
            return DB::transaction(fn () => $save($path));
        } catch (\Throwable $error) {
            Storage::disk($disk)->delete($path);

            throw $error;
        }
    }

    /**
     * Deletes a picture that is no longer used, after the current
     * transaction commits.
     */
    public function forget(string $disk, ?string $path): void
    {
        if ($path !== null) {
            DB::afterCommit(fn () => Storage::disk($disk)->delete($path));
        }
    }

    public function exists(string $disk, ?string $path): bool
    {
        return $path !== null && Storage::disk($disk)->exists($path);
    }

    /**
     * The picture as a private response. The URL carries the file's name,
     * so it can be cached until the picture changes.
     */
    public function response(string $disk, string $path): StreamedResponse
    {
        return Storage::disk($disk)->response($path, basename($path), [
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * A short key that changes with the picture, for the URL.
     */
    public static function key(string $path): string
    {
        return substr(pathinfo($path, PATHINFO_FILENAME), 0, 8);
    }
}
