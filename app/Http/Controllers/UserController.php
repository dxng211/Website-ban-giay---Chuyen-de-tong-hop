<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use App\Services\OrderService;
use App\Services\UserService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
        private readonly OrderService $orderService,
    ) {}

    /**
     * GET /account (route công khai)
     */
    public function getById(Request $request): View
    {
        $user = Auth::user();
        $orders = $user
            ? $this->orderService->list($user)
            : collect();

        return view('account.index', [
            'user' => $user,
            'orders' => $orders,
            'hasIntendedCheckout' => str_contains((string) $request->session()->get('url.intended'), '/checkout'),
        ]);
    }

    /**
     * PUT /account
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $this->userService->update((int) $request->user()->id, $request->validated());

        return redirect()->route('account')->with('success', 'Đã lưu thông tin cá nhân.');
    }

    /**
     * PUT /account/password
     */
    public function changePassword(ChangePasswordRequest $request): RedirectResponse
    {
        $this->userService->changePassword($request->user(), $request->string('password')->toString());

        return redirect()->route('account')->with('success', 'Đổi mật khẩu thành công.');
    }

    /**
     * GET /admin/users
     */
    public function list(Request $request): View
    {
        $q = trim((string) $request->query('q', $request->query('search', '')));
        $status = trim((string) $request->query('status', ''));

        $users = User::query()
            ->when($q !== '', function ($query) use ($q) {
                $searchableCols = array_values(array_filter(
                    ['full_name', 'name', 'username', 'email', 'phone', 'phone_number'],
                    fn ($col) => Schema::hasColumn('users', $col)
                ));

                if (! empty($searchableCols)) {
                    $query->where(function ($subQuery) use ($searchableCols, $q) {
                        foreach ($searchableCols as $idx => $col) {
                            if ($idx === 0) {
                                $subQuery->where($col, 'like', "%{$q}%");
                            } else {
                                $subQuery->orWhere($col, 'like', "%{$q}%");
                            }
                        }
                    });
                }
            })
            ->when($status !== '', function ($query) use ($status) {
                $isLockedFilter = in_array(strtolower($status), ['locked', 'blocked', 'inactive', 'banned', '0'], true);

                $query->where('is_locked', $isLockedFilter ? 1 : 0);
            })
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'q', 'status'));
    }

    /**
     * PATCH /admin/users/{id}/lock
     */
    public function lockAccount(int $id): RedirectResponse
    {
        $this->userService->lockAccount($id);

        return back()->with('success', 'Đã khóa tài khoản người dùng.');
    }

    /**
     * PATCH /admin/users/{id}/unlock
     */
    public function unlockAccount(int $id): RedirectResponse
    {
        $this->userService->unlockAccount($id);

        return back()->with('success', 'Đã mở khóa tài khoản người dùng.');
    }
}
