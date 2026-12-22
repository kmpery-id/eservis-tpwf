<?php

namespace Tests\Unit;

use App\Services\PhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PhotoStorageTest extends TestCase
{
    public function test_stores_photos_with_random_uuid_names_and_correct_extensions(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $storage = new PhotoStorage;

        $jpeg = UploadedFile::fake()->image('rahasia-pelanggan.jpeg');
        $png = UploadedFile::fake()->image('depan.png');
        $webp = UploadedFile::fake()->create('belakang.webp', 12, 'image/webp');

        $stored = $storage->storeMany([$jpeg, $png, $webp]);

        $this->assertCount(3, $stored);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.jpg$/', $stored[0]['stored_name']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.png$/', $stored[1]['stored_name']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.webp$/', $stored[2]['stored_name']);

        $this->assertStringNotContainsString('rahasia', $stored[0]['stored_name']);
        $this->assertSame('rahasia-pelanggan.jpeg', $stored[0]['original_name']);
        $this->assertSame('image/jpeg', $stored[0]['mime_type']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $stored[0]['public_token']);

        foreach ($stored as $item) {
            $this->assertTrue($storage->exists($item['stored_name']));
            Storage::disk(PhotoStorage::DISK)->assertExists(PhotoStorage::DIRECTORY.'/'.$item['stored_name']);
        }
    }

    public function test_cleans_up_already_written_files_when_later_file_fails(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $storage = new PhotoStorage;

        $valid = UploadedFile::fake()->image('valid.jpg');
        $invalid = UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf');

        try {
            $storage->storeMany([$valid, $invalid]);
            $this->fail('ValidationException seharusnya dilempar untuk file bukan gambar.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photos.1', $exception->errors());
        }

        $this->assertSame([], Storage::disk(PhotoStorage::DISK)->files(PhotoStorage::DIRECTORY));
    }

    public function test_rejects_empty_and_oversized_files(): void
    {
        Storage::fake(PhotoStorage::DISK);
        $storage = new PhotoStorage;

        $empty = UploadedFile::fake()->create('kosong.jpg', 0, 'image/jpeg');
        try {
            $storage->storeMany([$empty]);
            $this->fail('File kosong seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertSame('File foto kosong.', $exception->errors()['photos.0'][0]);
        }

        $oversized = UploadedFile::fake()->image('besar.jpg')->size(5121);
        try {
            $storage->storeMany([$oversized]);
            $this->fail('File lebih dari 5 MB seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertSame('Ukuran setiap foto maksimal 5 MB.', $exception->errors()['photos.0'][0]);
        }
    }
}
