<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $activity = $this->query($request, $filters)->latest()->paginate(25)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json($activity);
        }

        $user = $request->user();
        $websites = Website::withTrashed()
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->whereKey($user->websiteIdsWithActivityPermission()))
            ->orderBy('name')->get(['id', 'name']);

        return view('activity.index', compact('activity', 'filters', 'websites'));
    }

    public function export(Request $request)
    {
        $query = $this->query($request, $this->filters($request));
        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Timestamp', 'User', 'Website', 'Action', 'Description', 'Before', 'After'], ',', '"', '');
            foreach ($query->lazyById(250) as $event) {
                $row = [
                    $event->created_at->toIso8601String(), $event->user?->name, $event->website?->name,
                    $event->action, $event->description, json_encode($event->before_values), json_encode($event->after_values),
                ];
                fputcsv($stream, array_map(function ($value) {
                    $text = (string) $value;
                    return preg_match('/^\s*[=+@-]|^[\t\r\n]/', $text) ? "'".$text : $text;
                }, $row), ',', '"', '');
            }
            fclose($stream);
        }, 'saka-activity.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'website_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
    }

    private function query(Request $request, array $filters): Builder
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->websiteIdsWithActivityPermission() !== [], 403);

        return ActivityLog::visibleTo($user)->with(['user:id,name', 'website:id,name'])
            ->when($filters['website_id'] ?? null, fn ($query, $id) => $query->where('website_id', $id))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['until'] ?? null, fn ($query, $until) => $query->whereDate('created_at', '<=', $until));
    }
}
