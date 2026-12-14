<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Phụ thuộc: User (Model, truy cập trực tiếp).
 */
class UserService
{
    /**
     * Lấy hồ sơ người dùng.
     */
    public function getById(int $id): User
    {
        return User::query()->findOrFail($id);
    }

    /**
     * Cập nhật hồ sơ (họ tên, SĐT, địa chỉ). Không cho đổi email.
     */
    public function update(int $id, array $data): User
    {
        $user = User::query()->findOrFail($id);

        $user->update([
            'full_name' => $data['full_name'],
            'phone' => $data['phone'] ?? null,
            'default_address' => $data['default_address'] ?? null,
        ]);

        return $user->refresh();
    }

    /**
     * Đổi mật khẩu. Hỗ trợ truyền User hoặc user id + currentPassword.
     */
    public function changePassword(User|int $userOrId, string $newOrCurrentPassword, ?string $newPassword = null): void
    {
        if ($userOrId instanceof User) {
            $user = $userOrId;
            $passwordToSave = $newOrCurrentPassword;
        } else {
            $user = $this->getById($userOrId);
            if (! Hash::check($newOrCurrentPassword, (string) $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => 'Mật khẩu hiện tại không chính xác.',
                ]);
            }
            $passwordToSave = (string) $newPassword;
        }

        $user->update([
            'password' => $passwordToSave,
        ]);
    }

    /**
     * Khóa tài khoản (Admin). Không cho Admin tự khóa chính mình.
     */
    public function lockAccount(int $id): void
    {
        if (Auth::check() && (int) Auth::id() === $id) {
            throw ValidationException::withMessages([
                'user' => 'Không thể tự khóa tài khoản của chính mình.',
            ]);
        }

        $user = $this->getById($id);
        $user->is_locked = true;
        $user->save();
    }

    /**
     * Mở khóa tài khoản (Admin).
     */
    public function unlockAccount(int $id): void
    {
        $user = $this->getById($id);
        $user->is_locked = false;
        $user->save();
    }
}
