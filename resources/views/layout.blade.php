<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Temer Events</title><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}"><link rel="stylesheet" href="/css/app.css?v=20261216-3"></head><body>
<header>
<a class="brand" href="/" aria-label="Temer Events home">
<img src="{{ asset('images/temer-logo.png') }}" alt=""><span>Temer Events</span>
</a>
@auth<span class="header-user">{{ auth()->user()->name }}</span>@endauth
</header>
<main>@if(session('ok'))<div class="ok">{{ session('ok') }}</div>@endif @foreach($errors->all() as $m)<div class="warn">{{ $m }}</div>@endforeach @yield('c')</main>
@auth<nav><a href="/">Dashboard</a><a href="/events">Events</a><a href="/events/new">New brief</a>
@if(auth()->user()->hasAny(['dept_head','ld_manager','pc_director','csco','coo','ceo']))<a href="/inbox">Approvals</a>@endif
@if(auth()->user()->hasAny(['dept_head','ld_manager','pc_director','csco','coo','ceo']))<a href="/calendar">Calendar</a>@endif
@if(auth()->user()->hasAny(['ld_manager','pc_director','csco','coo','ceo']))<a href="/reports">Reports</a>@endif
<form method="post" action="/logout" style="flex:1">@csrf<button style="background:none;color:inherit;margin:0">Sign out</button></form></nav>@endauth
<script src="/js/app.js"></script></body></html>
