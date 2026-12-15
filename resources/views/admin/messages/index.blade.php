@extends('layouts.admin')

@section('title', 'Messages')

@section('content')
    <div class="page-head">
        <div>
            <h1>Messages</h1>
            <p class="small muted">Sent from the app's "Send a message" screen.</p>
        </div>
        <div style="display: flex; gap: 8px">
            <a class="chip {{ $filter === 'all' ? 'on' : '' }}" href="{{ route('admin.messages.index') }}">All</a>
            <a class="chip {{ $filter === 'unread' ? 'on' : '' }}" href="{{ route('admin.messages.index', ['filter' => 'unread']) }}">Unread</a>
        </div>
    </div>

    @if ($messages->isEmpty())
        <p class="empty">{{ $filter === 'unread' ? 'No unread messages.' : 'No messages yet.' }}</p>
    @else
        <div style="display: flex; flex-direction: column; gap: 12px">
            @foreach ($messages as $message)
                @php($hymn = $message->hymn())
                <article class="message {{ $message->isRead() ? '' : 'unread' }}">
                    <span class="dot" aria-hidden="true"></span>
                    <div style="flex: 1; min-width: 0">
                        <div class="message-meta">
                            <strong style="font-weight: {{ $message->isRead() ? 500 : 700 }}">{{ $message->name ?: 'Anonymous' }}</strong>
                            @if ($message->hymn_number)
                                @if ($hymn)
                                    <a class="tag" href="{{ route('admin.hymns.edit', $hymn) }}">Hymn {{ $message->hymn_number }}</a>
                                @else
                                    <span class="tag">Hymn {{ $message->hymn_number }}</span>
                                @endif
                            @endif
                            @if ($message->email)
                                <span class="small" style="color: var(--primary)">{{ $message->email }}</span>
                            @else
                                <span class="small muted">No email given</span>
                            @endif
                            <time class="small muted" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('j M Y, g:i a') }}</time>
                            <span class="small muted">{{ $message->isRead() ? 'Read' : 'New' }}</span>
                        </div>
                        <p class="message-body">{{ $message->body }}</p>
                        <div style="display: flex; flex-wrap: wrap; gap: 8px">
                            @if ($message->email)
                                <a class="btn btn-sm btn-primary"
                                   href="mailto:{{ $message->email }}?subject={{ rawurlencode('Re: your message about Kiribati LDS Hymns') }}">Reply by email</a>
                            @endif
                            <form method="POST" action="{{ route('admin.messages.toggle', $message) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm">{{ $message->isRead() ? 'Mark as unread' : 'Mark as read' }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.messages.destroy', $message) }}" onsubmit="return confirm('Delete this message?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-text btn-danger">Delete</button>
                            </form>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        {{ $messages->links() }}
    @endif
@endsection
