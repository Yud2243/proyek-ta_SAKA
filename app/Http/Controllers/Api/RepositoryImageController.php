<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Support\GitHubContentClient;
use App\Support\RepositoryPublication;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepositoryImageController extends Controller
{
    use RecordsActivity;

    public function store(Request $request, Website $website, GitHubContentClient $github, RepositoryPublication $publication)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['product', 'article'])],
            'image' => ['required', 'image', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:1024'],
        ]);
        abort_unless($request->user()->hasWebsitePermission($website, 'upload_'.$data['type'].'_image'), 403);
        $repository = $website->repository;
        abort_unless($repository?->image_directory, 422, 'Folder gambar GitHub belum dikonfigurasi.');

        $extension = match ($data['image']->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        };
        $content = $data['image']->get();
        $path = $repository->image_directory.'/'.$data['type'].'s/'.hash('sha256', $content).'.'.$extension;
        try {
            $current = $github->readFile($repository, $path);
            if ($current !== null) {
                abort_unless(hash_equals($current['content'], $content), 409, 'File GitHub di path gambar sudah berbeda.');
                return response()->json(['data' => ['path' => $path, 'sha' => $current['sha'], 'publication_status' => 'already_uploaded']]);
            }
        } catch (DomainException $error) {
            abort(502, $error->getMessage());
        }

        $result = $publication->run($request, $website, $repository, [
            'path' => $path, 'content' => $content, 'sha' => null,
            'message' => 'Upload website image from SAKA Hub', 'kind' => 'image',
        ], []);
        $this->recordActivity('upload_repository_image', $website, "Mengunggah gambar GitHub {$path}: {$result['commit_sha']}.");

        return response()->json(['data' => $result], 201);
    }
}
