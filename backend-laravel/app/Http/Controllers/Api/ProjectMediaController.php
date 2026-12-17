<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectMedia;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Photos, videos, documents and links of a project, each with a caption. */
class ProjectMediaController extends Controller
{
    private const TYPES = [
        'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'webp' => 'image', 'gif' => 'image',
        'mp4' => 'video', 'webm' => 'video',
        'pdf' => 'document', 'doc' => 'document', 'docx' => 'document',
        'ppt' => 'document', 'pptx' => 'document', 'zip' => 'document',
    ];

    public function store(Request $request, int $id): JsonResponse
    {
        $project = Project::findOrFail($id);
        Gate::authorize('update', $project);

        $request->validate([
            'files' => ['array', 'max:10'],
            // mimes checks the file's real contents, max is in kilobytes (100 MB).
            'files.*' => ['file', 'mimes:'.implode(',', array_keys(self::TYPES)), 'max:102400'],
            'captions' => ['nullable', 'string'],
            'links' => ['nullable', 'string'],
        ], [
            'files.*.mimes' => 'Use images, MP4/WebM videos, PDF, Word, PowerPoint or ZIP files.',
        ]);

        $captions = $this->jsonList($request->input('captions'));
        $links = $this->jsonList($request->input('links'));
        $stored = [];

        try {
            DB::transaction(function () use ($request, $project, $captions, $links, &$stored) {
                foreach ($request->file('files', []) as $i => $file) {
                    $url = Uploads::store($file, 'projects');
                    $stored[] = $url;

                    $project->media()->create([
                        'media_type' => self::TYPES[strtolower($file->getClientOriginalExtension())] ?? 'document',
                        'url' => $url,
                        'original_name' => $file->getClientOriginalName(),
                        'caption' => (string) ($captions[$i] ?? ''),
                    ]);
                }

                foreach ($links as $link) {
                    $url = trim((string) ($link['url'] ?? ''));

                    // Only http and https links. A javascript: link would be an XSS hole.
                    if (preg_match('#^https?://#i', $url)) {
                        $project->media()->create([
                            'media_type' => 'link', 'url' => $url, 'caption' => (string) ($link['caption'] ?? ''),
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            // Files are not part of the database transaction, so clean up by hand.
            collect($stored)->each(fn ($url) => Uploads::delete($url));
            throw $e;
        }

        return response()->json(['message' => 'Media added.'], 201);
    }

    public function updateCaption(Request $request, int $mediaId): JsonResponse
    {
        $media = ProjectMedia::findOrFail($mediaId);
        Gate::authorize('update', $media->project);

        $media->update(['caption' => (string) $request->input('caption', '')]);

        return response()->json(['media' => ['id' => $media->id, 'caption' => $media->caption]]);
    }

    public function destroy(int $mediaId): JsonResponse
    {
        $media = ProjectMedia::findOrFail($mediaId);
        Gate::authorize('update', $media->project);

        $media->delete();

        if ($media->media_type !== 'link') {
            Uploads::delete($media->url);
        }

        return response()->json(['message' => 'Removed.']);
    }

    private function jsonList(?string $value): array
    {
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
