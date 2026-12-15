<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Sign in · Kiribati LDS Hymns</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<div class="center-page">
    <main class="auth-card">
        <div style="text-align: center; display: flex; flex-direction: column; align-items: center; gap: 10px">
            <span class="brand-mark" style="width: 56px; height: 56px; border-radius: 16px" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#001E2E" stroke-width="2" stroke-linejoin="round"><path d="M2 5h6a4 4 0 014 4v11a3 3 0 00-3-3H2zM22 5h-6a4 4 0 00-4 4v11a3 3 0 013-3h7z"/></svg>
            </span>
            <h1 style="font-size: 24px">Kiribati LDS Hymns</h1>
            <p class="muted small" style="margin: 0">Admin sign in</p>
        </div>

        <form method="POST" action="{{ url('/login') }}" style="display: flex; flex-direction: column; gap: 16px">
            @csrf
            <label class="field">
                Email
                <input class="input" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                @error('email') <span class="error-text">{{ $message }}</span> @enderror
            </label>
            <label class="field">
                Password
                <input class="input" type="password" name="password" required autocomplete="current-password">
            </label>
            <label class="small" style="display: flex; align-items: center; gap: 8px">
                <input type="checkbox" name="remember" value="1"> Keep me signed in
            </label>
            <button type="submit" class="btn btn-primary">Sign in</button>
        </form>

        <p class="small muted" style="margin: 0; text-align: center">Only approved admins can sign in. Ask the app owner for an account.</p>
    </main>
</div>
</body>
</html>
