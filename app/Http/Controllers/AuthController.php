<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
class AuthController extends Controller {
  public function form() { return view('login'); }
  public function login(Request $r) { if (Auth::attempt($r->only('email', 'password'))) { $r->session()->regenerate(); return redirect('/'); } return back()->withErrors(['email' => 'Wrong email or password']); }
  public function logout(Request $r) { Auth::logout(); $r->session()->invalidate(); return redirect('/login'); }
}
