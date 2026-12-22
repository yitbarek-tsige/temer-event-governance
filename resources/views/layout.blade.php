<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Temer Events</title><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#202b12">
<meta name="csrf-token" content="{{ csrf_token() }}"><link rel="stylesheet" href="/css/app.css?v=20261219-3"></head><body>
<header>
<a class="brand" href="/" aria-label="Temer Events home">
<img src="{{ asset('images/temer-logo.png') }}" alt=""><span>Temer Events</span>
</a>
@auth<span class="header-user">{{ auth()->user()->name }}</span>@endauth
</header>
<main>@if(session('ok'))<div class="ok">{{ session('ok') }}</div>@endif @foreach($errors->all() as $m)<div class="warn">{{ $m }}</div>@endforeach @yield('c')</main>
@auth<nav aria-label="Main navigation">
<a href="/">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9M9 20v-6h6v6"/></svg>
<span>Dashboard</span></a>
<a href="/events">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="16" height="17" rx="2"/><path d="M8 2v4m8-4v4M4 9h16M8 13h3m-3 4h7"/></svg>
<span>Events</span></a>
@unless(auth()->user()->hasAny(['event','system_admin']))<a href="/events/new">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8m-4-4h8"/></svg>
<span>New brief</span></a>@endunless
@if(auth()->user()->hasAny(['dept_head','ld_manager','pc_director','csco','coo']))<a href="/inbox">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16v16H4z"/><path d="M4 13h4l2 3h4l2-3h4M8 8h8"/></svg>
<span>Approvals</span></a>@endif
@if(auth()->user()->hasAny(['dept_head','ld_manager','pc_director','csco','coo','event','system_admin']))<a href="/calendar">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M8 14h2m4 0h2m-8 3h2"/></svg>
<span>Calendar</span></a>@endif
@if(auth()->user()->hasAny(['ld_manager','pc_director','csco','coo']))<a href="/reports">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V4m0 16h17"/><path d="m7 15 4-4 3 2 5-6"/><path d="M16 7h3v3"/></svg>
<span>Reports</span></a>@endif
<a href="{{ route('profile.edit') }}"><span>Profile</span></a>
@if(auth()->user()->hasAny(['system_admin']))<a href="{{ route('admin.users.index') }}"><span>User management</span></a>@endif
<form method="post" action="/logout">@csrf<button type="submit">
<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5m5 5H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg>
<span>Sign out</span></button></form>
</nav>@endauth
<script src="/js/app.js?v=20261219-4"></script></body></html>
