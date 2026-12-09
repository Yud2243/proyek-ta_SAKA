<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Requests\WebsiteRepositoryRequest;
use App\Models\Website;
use App\Models\WebsiteRepository;
use App\Support\GitHubRepositoryReader;
use Illuminate\Http\RedirectResponse;

class WebsiteRepositoryController extends Controller
{
    use RecordsActivity;

    public function update(WebsiteRepositoryRequest $request, Website $website): RedirectResponse
    {
        $before = $website->repository ? $this->activitySnapshot($website->repository) : null;
        $repository = WebsiteRepository::saveForWebsite($website, $request->validated());
        $this->recordActivity('update', $repository, "Memperbarui repo GitHub untuk {$website->name}.", $before, $website);

        return redirect($this->settingsUrl($website))->with('success', 'Pemetaan repo GitHub tersimpan.');
    }

    public function check(Website $website, GitHubRepositoryReader $reader): RedirectResponse
    {
        $repository = $website->repository;
        if (! $repository) {
            return redirect($this->settingsUrl($website))->withErrors(['repository_check' => 'Simpan pemetaan repo terlebih dahulu.']);
        }

        $check = $reader->check($repository);

        return redirect($this->settingsUrl($website))->with('repository_check', $check['directories']);
    }

    private function settingsUrl(Website $website): string
    {
        return route('websites.edit', $website).'#github-repository';
    }
}
