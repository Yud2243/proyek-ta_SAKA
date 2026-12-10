<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Models\Website;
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
        $data['api_key'] = Str::random(48);
        $website = Website::create($data);
        $this->recordActivity('create', $website, "Menambahkan website {$website->name}.");

        return redirect()->route('websites.index')->with('success', 'Website berhasil ditambahkan. Simpan API key untuk integrasi website.');
    }

    public function edit(Website $website)
    {
        $website->load('repository');

        return view('websites.form', compact('website'));
    }

    public function update(Request $request, Website $website)
    {
        $data = $this->validated($request, $website);
        if ($request->boolean('regenerate_api_key')) {
            $data['api_key'] = Str::random(48);
        }
        $website->update($data);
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
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'alpha_dash', 'max:100', Rule::unique('websites', 'slug')->ignore($website)],
            'domain' => ['required', 'string', 'max:150', Rule::unique('websites', 'domain')->ignore($website)],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
