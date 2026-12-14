<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    public function showAdminLogin()
    {
        if (view()->exists('admin.auth.login')) {
            return view('admin.auth.login');
        }

        if (view()->exists('admin.login')) {
            return view('admin.login');
        }

        return view('auth.login');
    }

    public function adminLogin(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Email hoặc mật khẩu không chính xác.']);
        }

        $request->session()->regenerate();

        $user = Auth::user();
        $roleValue = $user?->role instanceof \BackedEnum
            ? (string) $user->role->value
            : (string) ($user?->role ?? '');

        $isAdmin = $user && ((method_exists($user, 'isAdmin') && $user->isAdmin()) || $roleValue === 'admin');

        if (! $isAdmin) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Tài khoản này không có quyền truy cập khu vực quản trị.']);
        }

        if ($user->is_locked ?? false) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'Tài khoản đã bị khóa.']);
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $guestToken = $request->cookie('cart_token');
        $remember = $request->boolean('remember');

        $user = $this->authService->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $guestToken,
            $remember
        );

        if ($guestToken) {
            Cookie::queue(Cookie::forget('cart_token'));
        }

        $request->session()->regenerate();

        $isAdmin = (method_exists($user, 'isAdmin') && $user->isAdmin())
            || (($user->role instanceof \BackedEnum ? $user->role->value : $user->role) === 'admin');

        if ($isAdmin) {
            return redirect()->intended(route('admin.dashboard'));
        }

        $intended = $request->session()->pull('url.intended');
        if ($intended && ! str_contains($intended, '/admin')) {
            return redirect()->to($intended)->with('success', 'Đăng nhập thành công.');
        }

        if ($request->input('redirect') === 'checkout' || str_contains((string) $request->headers->get('referer'), 'redirect=checkout')) {
            return redirect()->route('checkout')->with('success', 'Đăng nhập thành công.');
        }

        return redirect()->route('account')->with('success', 'Chào mừng ' . $user->full_name . ' quay trở lại!');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        $guestToken = $request->cookie('cart_token');
        $this->authService->register($request->validated(), $guestToken);

        if ($guestToken) {
            Cookie::queue(Cookie::forget('cart_token'));
        }

        $request->session()->regenerate();

        $intended = $request->session()->pull('url.intended');
        if ($intended && ! str_contains($intended, '/admin')) {
            return redirect()->to($intended)->with('success', 'Đăng ký tài khoản thành công.');
        }

        if ($request->input('redirect') === 'checkout' || str_contains((string) $request->headers->get('referer'), 'redirect=checkout')) {
            return redirect()->route('checkout')->with('success', 'Đăng ký tài khoản thành công.');
        }

        return redirect()->route('account')->with('success', 'Đăng ký tài khoản thành công.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        $wasAdmin = $user && (
            (method_exists($user, 'isAdmin') && $user->isAdmin())
            || (($user->role instanceof \BackedEnum ? $user->role->value : $user->role) === 'admin')
        );

        $this->authService->logout();

        if ($wasAdmin && str_contains((string) $request->headers->get('referer'), '/admin')) {
            return redirect()->route('admin.login');
        }

        return redirect()->route('account')->with('info', 'Bạn đã đăng xuất.');
    }
}
