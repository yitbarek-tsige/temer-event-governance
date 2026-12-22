<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function form(): View
    {
        return view('login');
    }

    public function login(Request $r): RedirectResponse
    {
        $credentials = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (Auth::attempt($credentials)) {
            $r->session()->regenerate();

            return redirect('/');
        }

        return back()->withErrors(['email' => 'Wrong email or password']);
    }

    public function logout(Request $r): RedirectResponse
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/login');
    }
}
