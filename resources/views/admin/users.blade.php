@extends('layout')
@section('c')
<h2>User management</h2>
<p class="muted">Assign a user one or more predefined access roles. Only system administrators can manage accounts.</p>

<form class="card" method="post" action="{{ $editingUser ? route('admin.users.update', $editingUser) : route('admin.users.store') }}">
    @csrf
    @if($editingUser)
        @method('PUT')
    @endif
    <h3>{{ $editingUser ? 'Edit user' : 'Add user' }}</h3>
    <label>Name<input name="name" value="{{ old('name', $editingUser?->name) }}" maxlength="255" required></label>
    <label>Email<input name="email" type="email" value="{{ old('email', $editingUser?->email) }}" maxlength="255" required></label>
    <label>Department<input name="department" value="{{ old('department', $editingUser?->department) }}" maxlength="255"></label>
    <fieldset>
        <legend>Access roles</legend>
        @php($selectedRoles = old('roles', $editingUser?->roles ?? []))
        @foreach($roles as $role => $label)
            <label class="chk">
                <input type="checkbox" name="roles[]" value="{{ $role }}" @checked(in_array($role, $selectedRoles, true))>
                <span>{{ $label }}</span>
            </label>
        @endforeach
    </fieldset>
    <label>{{ $editingUser ? 'Set a new password (optional)' : 'Temporary password' }}
        <input name="password" type="password" autocomplete="new-password" @if(! $editingUser) required @endif>
    </label>
    <label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" @if(! $editingUser) required @endif></label>
    <p class="muted">Passwords must be at least 12 characters with uppercase and lowercase letters, a number, and a symbol.</p>
    <button type="submit">{{ $editingUser ? 'Save user' : 'Create user' }}</button>
    @if($editingUser)
        <a class="button-link" href="{{ route('admin.users.index') }}">Cancel</a>
    @endif
</form>

<section class="card">
    <h3>Accounts</h3>
    @forelse($users as $user)
        <a class="row-card" href="{{ route('admin.users.edit', $user) }}">
            <span class="row-card-main">
                <span class="row-card-title">{{ $user->name }}</span>
                <span class="row-card-meta">{{ $user->email }} · {{ $user->department ?: 'No department' }}</span>
                <span class="row-card-meta">{{ collect($user->roles ?? [])->map(fn ($role) => $roles[$role] ?? $role)->join(', ') }}</span>
            </span>
            <span class="row-card-side"><span class="row-card-status">Edit</span></span>
        </a>
    @empty
        <p class="muted">No accounts found.</p>
    @endforelse
    <div>
        @if($users->previousPageUrl())
            <a class="button-link" href="{{ $users->previousPageUrl() }}">Previous</a>
        @endif
        @if($users->nextPageUrl())
            <a class="button-link" href="{{ $users->nextPageUrl() }}">Next</a>
        @endif
    </div>
</section>
@endsection
