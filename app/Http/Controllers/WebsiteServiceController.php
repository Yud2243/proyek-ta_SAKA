<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Models\Website;
use App\Models\WebsiteService;
use App\Support\WebsiteServicePublisher;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebsiteServiceController extends Controller
{
    use RecordsActivity;

    public function index(Request $request, Website $site)
    {
        $this->ensureAccess($request, $site, 'read_service');

        return view('services.index', [
            'site' => $site,
            'services' => $site->services()->latest()->paginate(10),
            'canCreate' => $request->user()->hasWebsitePermission($site, 'create_service'),
            'canEdit' => $request->user()->hasWebsitePermission($site, 'update_service'),
            'canPublish' => $request->user()->hasWebsitePermission($site, 'publish_service'),
        ]);
    }

    public function create(Request $request, Website $site)
    {
        $this->ensureAccess($request, $site, 'create_service');

        return view('services.form', [
            'site' => $site, 'service' => new WebsiteService,
            'canPublish' => $request->user()->hasWebsitePermission($site, 'publish_service'),
        ]);
    }

    public function store(Request $request, Website $site, WebsiteServicePublisher $publisher)
    {
        $this->ensureAccess($request, $site, 'create_service');

        return $this->save($request, $site, new WebsiteService, $publisher);
    }

    public function edit(Request $request, Website $site, WebsiteService $service)
    {
        $this->ensureAccess($request, $site, 'update_service');
        $canPublish = $request->user()->hasWebsitePermission($site, 'publish_service');
        abort_if($service->status === 'published' && ! $canPublish, 403);

        return view('services.form', compact('site', 'service', 'canPublish'));
    }

    public function update(Request $request, Website $site, WebsiteService $service, WebsiteServicePublisher $publisher)
    {
        $this->ensureAccess($request, $site, 'update_service');

        return $this->save($request, $site, $service, $publisher);
    }

    private function save(Request $request, Website $site, WebsiteService $service, WebsiteServicePublisher $publisher)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);
        $creating = ! $service->exists;
        try {
            $commit = DB::transaction(function () use ($request, $site, $service, $data, $publisher, $creating) {
                $record = $creating ? $service : $site->services()->lockForUpdate()->findOrFail($service->id);
                $record->slug ??= (Str::limit(Str::slug($data['name']), 160, '') ?: 'layanan').'-'.Str::lower(Str::random(12));
                $commit = null;
                if ($record->status === 'published' || $data['status'] === 'published') {
                    abort_unless($request->user()->hasWebsitePermission($site, 'publish_service'), 403);
                    $commit = $publisher->synchronize($site, $record, $data);
                }

                $site->services()->save($record->fill($data));
                $this->recordActivity($creating ? 'create' : 'update', $record, "Menyimpan layanan {$record->name}.");

                return $commit;
            });
        } catch (DomainException $error) {
            return back()->withInput()->withErrors(['status' => $error->getMessage()]);
        }

        $message = $commit
            ? 'Layanan tersimpan dan dikirim ke GitHub. Halaman Layanan diperbarui setelah deployment.'
            : 'Layanan tersimpan di SAKA.';

        return redirect()->route('sites.services.index', ['site' => $site])->with('success', $message);
    }

    private function ensureAccess(Request $request, Website $site, string $permission): void
    {
        abort_unless($site->is_active && $site->servicePage(), 404);
        abort_unless($request->user()->hasWebsitePermission($site, 'read_service')
            && $request->user()->hasWebsitePermission($site, $permission), 403);
    }
}
