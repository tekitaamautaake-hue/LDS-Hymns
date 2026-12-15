@extends('layouts.admin')

@section('title', 'Hymns')

@section('content')
    <div class="page-head">
        <div>
            <h1>Hymns</h1>
            <p class="small muted">Add hymns, audio links and sheet music. Published hymns appear in the app the next time it syncs.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.hymns.create') }}">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
            Add hymn
        </a>
    </div>

    <div class="toolbar">
        <form class="search" method="GET" action="{{ route('admin.hymns.index') }}" role="search">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#41484D" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
            <input type="search" name="q" value="{{ $q }}" placeholder="Search by number or title" aria-label="Search hymns">
            @if ($status !== 'all') <input type="hidden" name="status" value="{{ $status }}"> @endif
        </form>
        <div style="display: flex; gap: 8px" aria-label="Filter by status">
            @foreach (['all' => 'All', 'published' => 'Published', 'draft' => 'Drafts'] as $key => $label)
                <a class="chip {{ $status === $key ? 'on' : '' }}"
                   href="{{ route('admin.hymns.index', array_filter(['q' => $q ?: null, 'status' => $key === 'all' ? null : $key])) }}"
                   @if ($status === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @if ($hymns->isEmpty())
        <p class="empty">
            @if ($q !== '' || $status !== 'all')
                No hymns match. <a href="{{ route('admin.hymns.index') }}">Show all hymns</a>
            @else
                No hymns yet. <a href="{{ route('admin.hymns.create') }}">Add the first one</a>
            @endif
        </p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th scope="col" style="width: 64px">No.</th>
                    <th scope="col">Title</th>
                    <th scope="col">Topic</th>
                    <th scope="col">Audio link</th>
                    <th scope="col">Sheet music</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="small muted">Actions</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($hymns as $hymn)
                    <tr>
                        <td class="num">{{ $hymn->number }}</td>
                        <td>
                            {{ $hymn->title }}
                            @if ($hymn->english_title)<div class="small muted">{{ $hymn->english_title }}</div>@endif
                        </td>
                        <td class="muted">{{ $hymn->topic?->name ?? 'Other' }}</td>
                        <td class="{{ $hymn->audio_url ? '' : 'missing' }}">{{ $hymn->audio_url ? 'Set' : 'Missing' }}</td>
                        <td class="{{ $hymn->sheet_pages_count ? '' : 'missing' }}">
                            {{ $hymn->sheet_pages_count ? $hymn->sheet_pages_count.' '.str('page')->plural($hymn->sheet_pages_count) : 'Missing' }}
                        </td>
                        <td>
                            <span class="pill {{ $hymn->isPublished() ? 'pill-published' : 'pill-draft' }}">
                                {{ $hymn->isPublished() ? 'Published' : 'Draft' }}
                            </span>
                        </td>
                        <td><a class="btn btn-sm btn-text" href="{{ route('admin.hymns.edit', $hymn) }}">Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $hymns->links() }}
    @endif
@endsection
