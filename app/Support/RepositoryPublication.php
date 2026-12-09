<?php

namespace App\Support;

use App\Models\ContentPublication;
use App\Models\ActivityLog;
use App\Models\Website;
use App\Models\WebsiteRepository;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepositoryPublication
{
    public function __construct(private GitHubContentClient $github) {}

    public static function rules(): array
    {
        return [
            'preview' => ['sometimes', 'boolean'],
            'mode' => ['sometimes', Rule::in(['commit', 'pull_request'])],
            'confirmation' => ['nullable', 'string', 'size:64'],
        ];
    }

    public function run(Request $request, Website $website, WebsiteRepository $repository, array $file, array $options): array
    {
        $mode = $options['mode'] ?? 'commit';
        $identity = $repository->only(['owner', 'repository', 'branch']);
        $target = ['website_id' => $website->id, 'user_id' => $request->user()->id, 'kind' => $file['kind'], 'path' => $file['path']];
        $confirmation = hash_hmac('sha256', json_encode([
            $identity, $target, $mode, $file['sha'], hash('sha256', $file['content']),
        ], JSON_THROW_ON_ERROR), config('app.key'));

        if ($options['preview'] ?? false) {
            return [
                'path' => $file['path'], 'branch' => $repository->branch, 'sha' => $file['sha'],
                'mode' => $mode, 'confirmation' => $confirmation, 'publication_status' => 'preview',
                'live_status' => 'unverified',
            ];
        }
        if ($mode === 'pull_request' || isset($options['confirmation'])) {
            abort_unless(isset($options['confirmation']) && hash_equals($confirmation, $options['confirmation']),
                409, 'Pratinjau publikasi perlu diperbarui sebelum konfirmasi.');
        }

        try {
            $parameters = [$repository, $file['path'], $file['content'], $file['sha'], $file['message'], $file['kind']];
            $result = $mode === 'pull_request'
                ? $this->github->openPullRequest(...$parameters)
                : $this->github->writeFile(...$parameters);
        } catch (DomainException $error) {
            $failed = ContentPublication::create($target + $identity + ['publication_status' => 'failed', 'error' => $error->getMessage()]);
            $this->logFailure($request, $failed);
            abort(str_starts_with($error->getMessage(), 'Konflik SHA') ? 409 : 502, $error->getMessage());
        }

        $publication = ContentPublication::create($result + $target + $identity + ['publication_status' => 'commit_succeeded']);
        if ($publication->error !== null) {
            $this->logFailure($request, $publication);
        }

        return [
            'publication_id' => $publication->id, 'path' => $publication->path, 'branch' => $publication->branch,
            'sha' => $publication->file_sha, 'commit_sha' => $publication->commit_sha,
            'pull_request_number' => $publication->pull_request_number, 'publication_status' => $publication->publication_status,
            'live_status' => 'unverified', 'error' => $publication->error,
        ];
    }

    private function logFailure(Request $request, ContentPublication $publication): void
    {
        ActivityLog::create([
            'user_id' => $publication->user_id,
            'website_id' => $publication->website_id,
            'action' => 'publication_failed',
            'subject_type' => ContentPublication::class,
            'subject_id' => $publication->id,
            'description' => "Publikasi GitHub gagal untuk {$publication->path}.",
            'ip_address' => $request->ip(),
            'after_values' => $publication->only(['path', 'branch', 'publication_status', 'error']),
        ]);
    }
}
