<?php

namespace App\Services;

use App\Support\PublicToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PhotoStorage
{
    public const string DISK = 'local';

    public const string DIRECTORY = 'service-photos';

    public const int MAX_FILES = 5;

    public const int MAX_SIZE_BYTES = 5 * 1024 * 1024;

    /**
     * @var array<string, string>
     */
    public const array ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{stored_name: string, original_name: string, mime_type: string, size_bytes: int, public_token: string}>
     */
    public function storeMany(array $files): array
    {
        $stored = [];
        $writtenNames = [];

        try {
            foreach ($files as $index => $file) {
                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    throw ValidationException::withMessages([
                        "photos.{$index}" => 'File foto tidak valid.',
                    ]);
                }

                $sizeBytes = $file->getSize();
                if ($sizeBytes === false || $sizeBytes <= 0) {
                    throw ValidationException::withMessages([
                        "photos.{$index}" => 'File foto kosong.',
                    ]);
                }

                $mimeType = (string) $file->getMimeType();
                $extension = self::ALLOWED_MIME_TYPES[$mimeType] ?? null;

                if ($extension === null) {
                    throw ValidationException::withMessages([
                        "photos.{$index}" => 'Foto harus berformat JPG, PNG, atau WebP.',
                    ]);
                }

                if ($sizeBytes > self::MAX_SIZE_BYTES) {
                    throw ValidationException::withMessages([
                        "photos.{$index}" => 'Ukuran setiap foto maksimal 5 MB.',
                    ]);
                }

                $storedName = Str::uuid()->toString().'.'.$extension;
                $savedPath = Storage::disk(self::DISK)->putFileAs(self::DIRECTORY, $file, $storedName);

                if ($savedPath === false) {
                    throw new RuntimeException('Gagal menyimpan file foto.');
                }

                $writtenNames[] = $storedName;

                $rawOriginalName = trim($file->getClientOriginalName());
                $originalName = $rawOriginalName !== '' ? basename($rawOriginalName) : 'foto';

                $stored[] = [
                    'stored_name' => $storedName,
                    'original_name' => $originalName,
                    'mime_type' => $mimeType,
                    'size_bytes' => (int) $sizeBytes,
                    'public_token' => PublicToken::generatePhotoToken(),
                ];
            }
        } catch (Throwable $exception) {
            $this->deleteMany($writtenNames);

            throw $exception;
        }

        return $stored;
    }

    /**
     * @param  array<int, string>  $storedNames
     */
    public function deleteMany(array $storedNames): void
    {
        $disk = Storage::disk(self::DISK);

        foreach ($storedNames as $storedName) {
            $path = $this->path($storedName);
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    public function path(string $storedName): string
    {
        return self::DIRECTORY.'/'.basename($storedName);
    }

    public function exists(string $storedName): bool
    {
        return Storage::disk(self::DISK)->exists($this->path($storedName));
    }

    public function response(string $storedName, string $mimeType): StreamedResponse
    {
        return Storage::disk(self::DISK)->response($this->path($storedName), null, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
