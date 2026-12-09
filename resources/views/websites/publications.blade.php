@extends('layouts.app')

@section('title', 'Riwayat publikasi · '.$website->name)

@section('content')
    <a class="ui-link mb-4" href="{{ route('sites.show', ['site' => $website->slug]) }}">← {{ $website->name }}</a>
    <section class="ui-panel overflow-x-auto" aria-label="Publikasi GitHub">
        @if($publications->isNotEmpty())
            <table class="ui-table">
                <thead>
                    <tr>
                        <th scope="col">File dan commit</th>
                        <th scope="col">Publikasi</th>
                        <th scope="col">Produksi</th>
                        <th scope="col">Pemeriksaan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($publications as $entry)
                        @php($repositoryUrl = 'https://github.com/'.rawurlencode($entry->owner).'/'.rawurlencode($entry->repository))
                        <tr>
                            <td>
                                <p class="break-all font-semibold">{{ $entry->path }}</p>
                                <p class="text-xs text-slate-600">{{ $entry->branch }}</p>
                                @if($entry->commit_sha)
                                    <a class="ui-link" href="{{ $repositoryUrl.'/commit/'.rawurlencode($entry->commit_sha) }}" rel="noopener noreferrer" target="_blank">{{ substr($entry->commit_sha, 0, 8) }}</a>
                                @endif
                            </td>
                            <td>
                                {{ match($entry->publication_status) {
                                    'commit_succeeded' => 'Commit berhasil',
                                    'pull_request_open' => 'Pull request terbuka',
                                    'pull_request_merged' => 'Pull request digabung',
                                    'pull_request_closed' => 'Pull request ditutup',
                                    default => 'Publikasi gagal',
                                } }}
                                @if($entry->pull_request_number)
                                    <a class="ui-link" href="{{ $repositoryUrl.'/pull/'.$entry->pull_request_number }}" rel="noopener noreferrer" target="_blank">#{{ $entry->pull_request_number }}</a>
                                @endif
                                @if($entry->error)<p class="text-xs text-rose-800">{{ $entry->error }}</p>@endif
                            </td>
                            <td>
                                {{ match($entry->live_status) {
                                    'live' => 'Terbit di produksi',
                                    'pending' => 'Sedang diproses',
                                    'failed' => 'Deployment gagal',
                                    'inactive' => 'Deployment dinonaktifkan',
                                    default => 'Belum terverifikasi',
                                } }}
                            </td>
                            <td>
                                @if($entry->commit_sha)
                                    <form method="POST" action="{{ route('sites.publications.check', ['website' => $website->slug, 'publication' => $entry]) }}">
                                        @csrf
                                        <button class="btn-secondary">Cek status</button>
                                    </form>
                                @endif
                                @if($entry->checked_at)
                                    <time class="mt-1 block text-xs text-slate-600" datetime="{{ $entry->checked_at->toIso8601String() }}">{{ $entry->checked_at->locale('id')->diffForHumans() }}</time>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p class="p-5 text-sm text-slate-600">Belum ada publikasi GitHub yang tercatat.</p>
        @endif
    </section>
    @if($publications->hasPages())
        <div class="mt-5">{{ $publications->links() }}</div>
    @endif
@endsection
