<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GymService;
use App\Services\MailService;
use App\Services\NotificationService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect(Auth::user()->homeRoute());
        }

        return view('auth.login');
    }

    public function showRegister()
    {
        if (! is_saas()) {
            abort(404);
        }

        if (Auth::check()) {
            return redirect()->intended(Auth::user()->homeRoute());
        }

        return view('auth.register');
    }

    public function register(Request $request)
    {
        if (! is_saas()) {
            abort(404);
        }

        $data = $request->validate([
            'gym_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $gym = app(GymService::class)->create($data);

        $user = User::where('email', $data['email'])->first();

        audit_log('auth.register', 'auth', $user->id, "Gym registered ({$gym->name}) by {$user->name}");

        app(NotificationService::class)->gymRegistered($gym);

        $otp = app(OtpService::class)->issue($user);

        app(MailService::class)->sendOtp($user, $otp, 'Email verification');

        $request->session()->put('verify_email', $user->email);

        return redirect()->route('register.verify')
            ->with('status', 'Your gym account has been created. Enter the verification code sent to your email to finish signing up.');
    }

    public function showVerifyEmail(Request $request)
    {
        $email = $request->session()->get('verify_email');

        if (! $email) {
            return redirect()->route('register');
        }

        $user = User::where('email', $email)->first();

        if (! $user || $user->email_verified_at) {
            $request->session()->forget('verify_email');

            return redirect()->route('login');
        }

        return view('auth.verify-email', [
            'email' => $email,
            'verifyRoute' => route('register.verify'),
            'resendRoute' => route('register.verify.resend'),
        ]);
    }

    public function verifyEmail(Request $request)
    {
        $email = $request->session()->get('verify_email');

        if (! $email) {
            return redirect()->route('register');
        }

        $data = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ]);

        $user = User::where('email', $email)->first();

        if (! $user || $user->email_verified_at) {
            return redirect()->route('login');
        }

        if (! app(OtpService::class)->verify($user, $data['otp'])) {
            return back()->withErrors(['otp' => 'The verification code is invalid or has expired.'])->onlyInput('otp');
        }

        app(OtpService::class)->clear($user);
        $user->markEmailAsVerified();

        $request->session()->forget('verify_email');

        Auth::login($user, true);
        $request->session()->regenerate();

        audit_log('auth.verify_email', 'auth', $user->id, "Email verified ({$user->email})");

        return redirect()->intended($user->homeRoute())
            ->with('success', 'Your email has been verified. Welcome to '.($user->gym?->name ?? 'Jack Gym').'!');
    }

    public function resendVerification(Request $request)
    {
        $email = $request->session()->get('verify_email');

        if (! $email) {
            return redirect()->route('register');
        }

        $user = User::where('email', $email)->first();

        if (! $user || $user->email_verified_at) {
            return redirect()->route('login');
        }

        $otp = app(OtpService::class)->issue($user);

        app(MailService::class)->sendOtp($user, $otp, 'Email verification');

        return back()->with('status', 'A new verification code has been sent to your email.');
    }

    public function showVerification(Request $request)
    {
        $user = $request->user();

        if ($user->email_verified_at) {
            return redirect($user->homeRoute());
        }

        return view('auth.verify-email', [
            'email' => $user->email,
            'verifyRoute' => route('verification.verify'),
            'resendRoute' => route('verification.resend'),
        ]);
    }

    public function verifyCurrentEmail(Request $request)
    {
        $user = $request->user();

        if ($user->email_verified_at) {
            return redirect($user->homeRoute());
        }

        $data = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ]);

        if (! app(OtpService::class)->verify($user, $data['otp'])) {
            return back()->withErrors(['otp' => 'The verification code is invalid or has expired.'])->onlyInput('otp');
        }

        app(OtpService::class)->clear($user);
        $user->markEmailAsVerified();

        audit_log('auth.verify_email', 'auth', $user->id, "Email verified ({$user->email})");

        return redirect($user->homeRoute())
            ->with('success', 'Your email is verified.');
    }

    public function resendCurrentVerification(Request $request)
    {
        $user = $request->user();

        if ($user->email_verified_at) {
            return redirect($user->homeRoute());
        }

        $otp = app(OtpService::class)->issue($user);

        app(MailService::class)->sendOtp($user, $otp, 'Email verification');

        return back()->with('status', 'A new verification code has been sent to your email.');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower($data['email']);
        $key = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return $this->loginFailed($request, [
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $user = User::where('email', $email)->first();

        $attempt = Auth::attempt(['email' => $email, 'password' => $data['password']], $request->boolean('remember'));

        if (! $attempt) {
            RateLimiter::hit($key, 60);

            audit_log('auth.failed', 'auth', $user?->id, 'Failed login attempt');

            return $this->loginFailed($request, [
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($key);

        $user = Auth::user();

        if ($user->status === 'inactive' || $user->status === 'suspended') {
            Auth::logout();

            return $this->loginFailed($request, [
                'email' => 'This account has been deactivated. Contact the gym administrator.',
            ]);
        }

        if (is_saas() && $user->gym && ! $user->gym->isSubscriptionActive()) {
            $request->session()->regenerate();

            audit_log('auth.login', 'auth', $user->id, "User logged in ({$user->name})");

            return redirect()->route('subscription.index')
                ->with('status', 'Your gym\'s subscription has expired. Please renew your plan to restore access.');
        }

        $request->session()->regenerate();

        // Drop any page saved before login, so every role starts on its own
        // home page (for example SaaS owner -> /saas).
        $request->session()->forget('url.intended');

        audit_log('auth.login', 'auth', $user->id, "User logged in ({$user->name})");

        return redirect($user->homeRoute());
    }

    /**
     * Login errors: a JSON 422 answer for the AJAX login form, so the fields
     * get a red border at once. A normal post gets the errors in the session.
     */
    private function loginFailed(Request $request, array $errors)
    {
        if ($request->expectsJson()) {
            throw ValidationException::withMessages($errors);
        }

        return back()->withErrors($errors)->onlyInput('email');
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            audit_log('auth.logout', 'auth', $user->id, "User logged out ({$user->name})");
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
