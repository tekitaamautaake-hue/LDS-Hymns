@extends('layouts.admin')

@section('title', 'Admins')

@section('content')
    <div class="page-head">
        <div>
            <h1>Admins</h1>
            <p class="small muted">People who can sign in here, add hymns and read messages.</p>
        </div>
    </div>

    <div class="table-wrap">
        <table style="min-width: 520px">
            <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col"><span class="small muted">Actions</span></th></tr></thead>
            <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->name }} @if ($user->is(auth()->user()))<span class="small muted">(you)</span>@endif</td>
                    <td>{{ $user->email }}</td>
                    <td>
                        @unless ($user->is(auth()->user()))
                            <form method="POST" action="{{ route('admin.admins.destroy', $user) }}"
                                  onsubmit="return confirm('Remove {{ addslashes($user->name) }} as an admin?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-text btn-danger">Remove</button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <form class="card grid-2" method="POST" action="{{ route('admin.admins.store') }}">
        @csrf
        <h2 class="span-2">Add an admin</h2>
        <label class="field">
            Name
            <input class="input" type="text" name="name" value="{{ old('name') }}" required>
            @error('name') <span class="error-text">{{ $message }}</span> @enderror
        </label>
        <label class="field">
            Email
            <input class="input" type="email" name="email" value="{{ old('email') }}" required>
            @error('email') <span class="error-text">{{ $message }}</span> @enderror
        </label>
        <label class="field">
            Password
            <input class="input" type="password" name="password" required minlength="8" autocomplete="new-password">
            @error('password') <span class="error-text">{{ $message }}</span> @enderror
        </label>
        <label class="field">
            Confirm password
            <input class="input" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
        </label>
        <div class="span-2"><button type="submit" class="btn btn-primary">Add admin</button></div>
    </form>
@endsection
