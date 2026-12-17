<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Services\Bunny\Bunny;
use App\Services\Bunny\BunnyException;
use App\Services\Bunny\StorageZone;
use App\Services\Bunny\VideoLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class StoredFileController extends Controller
{
    /** A public file that has moved from the hosting to Bunny. */
    public function public(string $path)
    {
        $cdn = Bunny::cdn();
        abort_unless($cdn && StoredFile::at('public', $path), 404);

        return redirect()->away($cdn.'/'.StorageZone::encode($path), 302, ['Cache-Control' => 'public, max-age=3600']);
    }

    /** The same file from our own address, for the upload fields in the admin panel. */
    public function admin(string $path)
    {
        abort_if(str_contains($path, '..'), 404);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"]);
    }

    public function startVideo(Request $request, VideoLibrary $library)
    {
        $title = $request->validate(['title' => 'required|string|max:200'])['title'];
        try {
            return response()->json($library->startUpload($title))->header('Cache-Control', 'no-store');
        } catch (BunnyException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
