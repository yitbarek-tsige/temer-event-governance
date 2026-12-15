@extends('layout')@section('c')<h2>Sign in</h2><form class="card" method="post">@csrf<label>Email<input name="email" type="email" value="{{ old('email') }}" required></label>
<label>Password<input name="password" type="password" required></label><button>Sign in</button></form>@endsection
