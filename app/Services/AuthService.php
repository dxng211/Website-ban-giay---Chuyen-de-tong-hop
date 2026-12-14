<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Phụ thuộc: User (Model, truy cập trực tiếp), CartService (gộp giỏ khi đăng nhập).
 */
class AuthService
{
    public function __construct(
        private readonly CartService $cartService,
    ) {}

    /**
     * Đăng ký (UC01). Mật khẩu để Model tự mã hóa nhờ cast 'hashed'.
     */
    public function register(array $data, ?string $guestToken = null): User
    {
        $user = DB::transaction(function () use ($data) {
            return User::query()->create([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'default_address' => $data['default_address'] ?? null,
                'role' => Role::Customer,
                'is_locked' => false,
            ]);
        });

        Auth::login($user);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->cartService->mergeCart($user->id, $guestToken);

        return $user;
    }

    /**
     * Đăng nhập (UC01). Hỗ trợ cả truyền ($email, $password, $guestToken) hoặc ($credentialsArray, $guestToken).
     */
    public function login(string|array $emailOrCredentials, string|null $passwordOrToken = null, ?string $guestToken = null, bool $remember = false): User
    {
        if (is_array($emailOrCredentials)) {
            $email = (string) ($emailOrCredentials['email'] ?? '');
            $password = (string) ($emailOrCredentials['password'] ?? '');
            $token = $passwordOrToken;
        } else {
            $email = $emailOrCredentials;
            $password = (string) $passwordOrToken;
            $token = $guestToken;
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email hoặc mật khẩu không chính xác.'],
            ]);
        }

        if ((bool) $user->is_locked) {
            throw ValidationException::withMessages([
                'email' => ['Tài khoản đã bị khóa.'],
            ]);
        }

        Auth::login($user, $remember);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->cartService->mergeCart($user->id, $token);

        return $user;
    }

    /**
     * Đăng xuất.
     */
    public function logout(): void
    {
        Auth::logout();

        if (request()->hasSession()) {
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }
    }
}
