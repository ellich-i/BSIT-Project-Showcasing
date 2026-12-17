<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * One place that knows where uploads live (Week 13).
 *
 * Files go on the "public" disk (storage/app/public, linked to /storage).
 * Laravel picks a random 40-character file name, so we never use the
 * original name and nobody can overwrite another person's file.
 * The database keeps only the path, e.g. /storage/projects/Xk3f9a....jpg
 */
class Uploads
{
    public static function store(UploadedFile $file, string $folder): string
    {
        $path = $file->store($folder, 'public');

        // The public disk does not throw by default, so we check the result.
        abort_if($path === false, 500, 'We could not save the file. Please try again.');

        return '/storage/'.$path;
    }

    public static function delete(?string $url): void
    {
        if ($url && str_starts_with($url, '/storage/')) {
            Storage::disk('public')->delete(substr($url, strlen('/storage/')));
        }
    }
}
