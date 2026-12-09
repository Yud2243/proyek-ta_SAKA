<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ContentPublication;
use App\Models\Website;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Http\Request;

class WebsitePublicationController extends Controller
{
    public function index(Request $request, Website $website)
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->hasWebsitePermission($website, 'view_own_activity'), 403);
        $publications = ContentPublication::where('website_id', $website->id)
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->latest('id')
            ->paginate(20);

        if ($request->expectsJson()) {
            return response()->json($publications);
        }

        return view('websites.publications', compact('website', 'publications'));
    }

    public function check(Request $request, Website $website, ContentPublication $publication, GitHubContentClient $github)
    {
        abort_unless($publication->website_id === $website->id, 404);
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || ($publication->user_id === $user->id && $user->hasWebsitePermission($website, 'view_own_activity')), 403);
        $repository = $website->repository;
        abort_unless($repository && strcasecmp($repository->owner, $publication->owner) === 0
            && strcasecmp($repository->repository, $publication->repository) === 0, 422, 'Repo untuk publikasi ini sudah berubah.');
        abort_unless($publication->commit_sha, 422, 'Publikasi belum memiliki commit.');

        $changes = ['live_status' => 'unverified', 'live_url' => null, 'error' => null, 'checked_at' => now()];
        try {
            $sha = $publication->commit_sha;
            if ($publication->pull_request_number !== null) {
                $pull = $github->pullRequest($repository, $publication->pull_request_number);
                $sha = ($pull['merged'] ?? false) ? ($pull['merge_commit_sha'] ?? null) : null;
                $changes['publication_status'] = $sha ? 'pull_request_merged' : (
                    ($pull['state'] ?? null) === 'closed' ? 'pull_request_closed' : 'pull_request_open'
                );
                $changes['merge_sha'] = $sha;
            }

            if ($sha) {
                $changes = $github->checkDeployment($repository, $sha, $website->domain) + $changes;
            }
            $publication->update($changes);
        } catch (DomainException $error) {
            $publication->update(array_replace($changes, ['error' => $error->getMessage()]));
            ActivityLog::create([
                'user_id' => $user->id,
                'website_id' => $website->id,
                'action' => 'deployment_check_failed',
                'subject_type' => ContentPublication::class,
                'subject_id' => $publication->id,
                'description' => "Pemeriksaan deployment gagal untuk {$publication->path}.",
                'ip_address' => $request->ip(),
                'after_values' => $publication->only(['path', 'live_status', 'error']),
            ]);
            if ($request->expectsJson()) {
                return response()->json(['data' => $publication, 'message' => $error->getMessage()], 502);
            }

            return back()->withErrors(['publication' => $error->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $publication]);
        }

        return back()->with('success', 'Status publikasi diperbarui.');
    }
}
