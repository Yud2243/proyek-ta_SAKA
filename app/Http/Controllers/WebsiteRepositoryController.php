<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Models\Website;
use App\Support\GitHubRepositoryReader;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WebsiteRepositoryController extends Controller
{
    use RecordsActivity;

    public function update(Request $request, Website $website): RedirectResponse
    {
        $directoryRules = ['required', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'];
        $data = $request->validate([
            'owner' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/iD'],
            'repository' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-][a-z0-9_.-]*$/iD'],
            'branch' => ['required', 'string', 'max:191', 'regex:/^(?!.*\.\.)[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*$/iD'],
            'product_directory' => $directoryRules,
            'article_directory' => $directoryRules,
        ], [], [
            'owner' => 'pemilik repo',
            'repository' => 'nama repo',
            'branch' => 'cabang GitHub',
            'product_directory' => 'folder produk',
            'article_directory' => 'folder artikel',
        ]);

        $website->repository()->updateOrCreate([], $data);
        $this->recordActivity('update', $website, "Memperbarui repo GitHub untuk {$website->name}.");

        return redirect($this->settingsUrl($website))->with('success', 'Pemetaan repo GitHub tersimpan.');
    }

    public function check(Website $website, GitHubRepositoryReader $reader): RedirectResponse
    {
        $repository = $website->repository;
        if (! $repository) {
            return redirect($this->settingsUrl($website))->withErrors(['repository_check' => 'Simpan pemetaan repo terlebih dahulu.']);
        }

        $results = [];
        foreach (['Produk' => $repository->product_directory, 'Artikel' => $repository->article_directory] as $type => $directory) {
            try {
                $results[$type] = [
                    'directory' => $directory,
                    'count' => $reader->fileCount($repository, $directory),
                ];
            } catch (ConnectionException) {
                $results[$type] = ['directory' => $directory, 'error' => 'Server belum bisa terhubung ke GitHub. Coba lagi.'];
            } catch (DomainException $error) {
                $results[$type] = ['directory' => $directory, 'error' => $error->getMessage()];
            }
        }

        return redirect($this->settingsUrl($website))->with('repository_check', $results);
    }

    private function settingsUrl(Website $website): string
    {
        return route('websites.edit', $website).'#github-repository';
    }
}
