<?php

namespace App\Http\Controllers;

use App\Models\Image;
use Illuminate\Http\Request;

class ImageController extends Controller
{
    /**
     * Store an uploaded image and return the path to save in the settings.
     */
    public function store(Request $request)
    {
        // SVG is left out on purpose: it can carry scripts.
        $request->validate(['image' => 'required|file|mimetypes:image/jpeg,image/png,image/webp|max:2048']);
        $file = $request->file('image');

        $image = Image::create([
            'mime' => $file->getMimeType(),
            'data' => base64_encode($file->getContent()),
        ]);

        return response()->json(['path' => $image->path()], 201);
    }

    /**
     * Serve an image. Its content never changes, so browsers may keep it.
     */
    public function show(Image $image)
    {
        return response(base64_decode($image->data), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
