@extends('layout')
@section('c')
<h2>Your profile</h2>
<form class="card" method="post" action="{{ route('profile.update') }}">
    @csrf
    @method('PUT')
    <h3>Display name</h3>
    <label>Name<input name="name" value="{{ old('name', $user->name) }}" maxlength="255" required></label>
    <button type="submit">Save name</button>
</form>
<form class="card" method="post" action="{{ route('profile.password') }}">
    @csrf
    @method('PUT')
    <h3>Change password</h3>
    <label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
    <label>New password<input name="password" type="password" autocomplete="new-password" required></label>
    <label>Confirm new password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
    <p class="muted">Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol.</p>
    <button type="submit">Change password</button>
</form>
@endsection
