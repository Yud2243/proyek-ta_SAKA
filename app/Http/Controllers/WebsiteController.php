<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Models\Website;
use App\Models\WebsiteRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebsiteController extends Controller
{
    use RecordsActivity;

    public function index()
    {
        return view('websites.index', ['websites' => Website::latest()->paginate(10)]);
    }

    public function create()
    {
        return view('websites.form', ['website' => new Website]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $website = Website::create($data['website'] + ['api_key' => Str::random(48)]);
        $this->syncRepository($website, $data);
        $this->recordActivity('create', $website, "Menambahkan website {$website->name}.");

        return redirect()->route('websites.index')->with('success', 'Website berhasil ditambahkan. Simpan API key untuk integrasi website.');
    }

    public function edit(Website $website)
    {
        return view('websites.form', compact('website'));
    }

    public function update(Request $request, Website $website)
    {
        $data = $this->validated($request, $website);
        if ($request->boolean('regenerate_api_key')) {
            $data['website']['api_key'] = Str::random(48);
        }
        $website->update($data['website']);
        $this->syncRepository($website, $data);
        $this->recordActivity('update', $website, "Memperbarui website {$website->name}.");

        return redirect()->route('websites.index')->with('success', 'Website berhasil diperbarui.');
    }

    public function destroy(Website $website)
    {
        $name = $website->name;
        $this->recordActivity('delete', $website, "Menghapus website {$name}.");
        $website->delete();

        return back()->with('success', 'Website berhasil dihapus.');
    }

    private function validated(Request $request, ?Website $website = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'alpha_dash', 'max:100', Rule::unique('websites', 'slug')->ignore($website)],
            'domain' => ['required', 'string', 'max:150', Rule::unique('websites', 'domain')->ignore($website)],
            'is_active' => ['nullable', 'boolean'],
            'repository_enabled' => ['nullable', 'boolean'],
            'repository' => ['sometimes', 'array'],
            'repository.owner' => ['required_if:repository_enabled,1', 'nullable', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/iD'],
            'repository.repository' => ['required_if:repository_enabled,1', 'nullable', 'string', 'max:100', 'regex:/^[a-z0-9_-][a-z0-9_.-]*$/iD'],
            'repository.branch' => ['required_if:repository_enabled,1', 'nullable', 'string', 'max:191', 'regex:/^(?!.*\.\.)[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*$/iD'],
            'repository.product_directory' => ['required_if:repository_enabled,1', 'nullable', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'],
            'repository.article_directory' => ['required_if:repository_enabled,1', 'nullable', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'],
            'repository.image_directory' => ['required_if:repository_enabled,1', 'nullable', 'string', 'max:255', 'regex:/^(?:\.|[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD'],
            'repository.field_mapping' => ['nullable', 'array'],
            'repository.field_mapping.*' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/iD'],
        ]);
        $repository = $validated['repository'] ?? [];
        $mapping = $repository['field_mapping'] ?? [];
        abort_if(
            array_diff(array_keys($mapping), WebsiteRepository::MAPPABLE_FIELDS) !== [],
            422,
            'Field mapping berisi field produk yang tidak didukung.'
        );
        $repository['field_mapping'] = array_filter($mapping, fn ($path) => is_string($path) && $path !== '');

        return [
            'website' => collect($validated)->only(['name', 'slug', 'domain'])->all()
                + ['is_active' => $request->boolean('is_active')],
            'repository_enabled' => $request->boolean('repository_enabled'),
            'repository' => $repository,
        ];
    }

    private function syncRepository(Website $website, array $data): void
    {
        if ($data['repository_enabled']) {
            $website->repository()->updateOrCreate([], $data['repository']);
        }
    }
}
