<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email'))
                ->with('swal', [
                    'icon' => 'error',
                    'title' => 'Login failed',
                    'text' => 'The email or password you entered is incorrect.',
                ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'))->with('swal', [
            'icon' => 'success',
            'title' => 'Welcome back!',
            'text' => 'You are now signed in as '.Auth::user()->name.'.',
        ]);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('swal', [
            'icon' => 'success',
            'title' => 'Logged out',
            'text' => 'You have been signed out safely.',
        ]);
    }
}
