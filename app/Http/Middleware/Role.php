<?php
namespace App\Http\Middleware;
use Closure;
class Role { public function handle($r, Closure $next, ...$roles) { abort_unless($r->user() && $r->user()->hasAny($roles), 403, 'Your role cannot do this'); return $next($r); } }
