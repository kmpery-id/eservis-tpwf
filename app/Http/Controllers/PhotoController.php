<?php

namespace App\Http\Controllers;

use App\Models\ServiceActivityPhoto;
use App\Services\PhotoStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoController extends Controller
{
    public function show(string $token, PhotoStorage $photoStorage): StreamedResponse
    {
        $length = strlen($token);
        if ($length < 20 || $length > 100) {
            abort(404);
        }

        $photo = ServiceActivityPhoto::query()
            ->where('public_token', $token)
            ->first(['stored_name', 'mime_type']);

        if ($photo === null || ! $photoStorage->exists($photo->stored_name)) {
            abort(404);
        }

        return $photoStorage->response($photo->stored_name, $photo->mime_type);
    }
}
