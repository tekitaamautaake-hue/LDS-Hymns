<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Admin') · Kiribati LDS Hymns</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
@php($section = request()->segment(2))
<div class="shell">
    <nav class="sidebar" aria-label="Admin">
        <div class="brand">
            <span class="brand-mark" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#001E2E" stroke-width="2" stroke-linejoin="round"><path d="M2 5h6a4 4 0 014 4v11a3 3 0 00-3-3H2zM22 5h-6a4 4 0 00-4 4v11a3 3 0 013-3h7z"/></svg>
            </span>
            <span><strong>Hymns Admin</strong><span class="small muted">Kiribati LDS Hymns</span></span>
        </div>

        <a class="nav-link {{ $section === 'hymns' ? 'active' : '' }}" href="{{ route('admin.hymns.index') }}">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/></svg>
            <span class="label">Hymns</span>
        </a>
        <a class="nav-link {{ $section === 'topics' ? 'active' : '' }}" href="{{ route('admin.topics.index') }}">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/></svg>
            <span class="label">Topics</span>
        </a>
        <a class="nav-link {{ $section === 'messages' ? 'active' : '' }}" href="{{ route('admin.messages.index') }}">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M4 5h16v11H9l-5 4z"/></svg>
            <span class="label">Messages</span>
            @if ($unreadMessages > 0)
                <span class="badge" aria-label="{{ $unreadMessages }} unread">{{ $unreadMessages }}</span>
            @endif
        </a>
        <a class="nav-link {{ $section === 'admins' ? 'active' : '' }}" href="{{ route('admin.admins.index') }}">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M17 11l2 2 4-4"/></svg>
            <span class="label">Admins</span>
        </a>

        <a class="nav-link" href="{{ route('practice') }}" target="_blank" rel="noopener">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0014 0M12 17v5M8 22h8"/></svg>
            <span class="label">Ward practice</span>
        </a>

        <span class="spacer"></span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="nav-link">
                <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h4a1 1 0 011 1v14a1 1 0 01-1 1h-4M10 17l5-5-5-5M15 12H3"/></svg>
                <span class="label">Sign out</span>
            </button>
        </form>
    </nav>

    <main class="content">
        <div class="container">
            @if (session('status'))
                <div class="flash flash-ok" role="status">{{ session('status') }}</div>
            @endif
            @if (session('warning'))
                <div class="flash flash-warn" role="alert">{{ session('warning') }}</div>
            @endif
            @if ($errors->any())
                <div class="flash flash-error" role="alert">
                    Please fix the highlighted fields.
                </div>
            @endif

            @yield('content')
        </div>
    </main>
</div>
@stack('scripts')
</body>
</html>
