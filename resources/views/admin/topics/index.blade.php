@extends('layouts.admin')

@section('title', 'Topics')

@section('content')
    <div class="page-head">
        <div>
            <h1>Topics</h1>
            <p class="small muted">Groups shown in the app's Topics tab. Hymns without a topic appear under "Other".</p>
        </div>
    </div>

    <form class="card" method="POST" action="{{ route('admin.topics.store') }}" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end">
        @csrf
        <label class="field" style="flex: 1 1 260px">
            New topic
            <input class="input" type="text" name="name" value="{{ old('name') }}" required maxlength="100">
            @error('name') <span class="error-text">{{ $message }}</span> @enderror
        </label>
        <button type="submit" class="btn btn-primary">Add topic</button>
    </form>

    @if ($topics->isEmpty())
        <p class="empty">No topics yet.</p>
    @else
        <div class="table-wrap">
            <table style="min-width: 560px">
                <thead><tr><th scope="col">Topic</th><th scope="col">Hymns</th><th scope="col"><span class="small muted">Actions</span></th></tr></thead>
                <tbody>
                @foreach ($topics as $topic)
                    <tr>
                        <td>
                            <form method="POST" action="{{ route('admin.topics.update', $topic) }}" style="display: flex; gap: 8px">
                                @csrf
                                @method('PATCH')
                                <input class="input" style="height: 40px" type="text" name="name" value="{{ $topic->name }}" aria-label="Topic name" required maxlength="100">
                                <button type="submit" class="btn btn-sm">Rename</button>
                            </form>
                        </td>
                        <td>{{ $topic->hymns_count }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.topics.destroy', $topic) }}"
                                  onsubmit="return confirm('Delete this topic? Its hymns will move to Other.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-text btn-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
