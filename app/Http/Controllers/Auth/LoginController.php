<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\ReCaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create(Request $request)
    {
        $redirect = $request->query('redirect');
        if (
            is_string($redirect)
            && strlen($redirect) <= 2048
            && str_starts_with($redirect, '/')
            && ! str_starts_with($redirect, '//')
            && ! str_contains($redirect, '\\')
            && ! preg_match('/[\x00-\x1F\x7F]/', $redirect)
        ) {
            $parts = parse_url($redirect);
            if ($parts !== false && ! isset($parts['scheme']) && ! isset($parts['host'])) {
                $request->session()->put('url.intended', $redirect);
            }
        }

        return view('auth.login');
    }

    public function store(Request $request)
    {
        $rules = [
            'email' => 'required|email',
            'password' => 'required|string',
        ];

        if (config('services.recaptcha.enabled')) {
            $rules['g-recaptcha-response'] = ['required', 'string', new ReCaptcha(0.5, 'login')];
        }

        $credentials = $request->validate($rules);

        $authCredentials = [
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ];

        $key = 'login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Too many login attempts. Try again in '.ceil($seconds / 60).' minutes.'], 429);
            }

            return back()->with('error', 'Too many login attempts. Please try again in '.ceil($seconds / 60).' minutes.');
        }

        if (Auth::attempt($authCredentials, $request->boolean('remember'))) {
            RateLimiter::clear($key);
            $request->session()->regenerate();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Logged in successfully.']);
            }

            return redirect()->intended(route('home'))->with('success', 'Welcome back!');
        }

        RateLimiter::hit($key, 60);

        if ($request->expectsJson()) {
            return response()->json(['error' => 'The provided credentials do not match our records.', 'message' => 'Invalid credentials'], 422);
        }

        throw ValidationException::withMessages([
            'email' => ['The provided credentials do not match our records.'],
        ]);
    }

    public function destroy(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been logged out.');
    }
}
