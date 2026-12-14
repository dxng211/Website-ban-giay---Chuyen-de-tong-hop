@extends('layouts.admin')

@section('title', 'Người dùng - Admin')
@section('page-title', 'Quản Lý Người Dùng')

@section('content')
@php
    $userItems = $users ?? collect();
    $currentSearch = (string) request('q', request('search', ''));
    $currentStatus = (string) request('status', '');
@endphp

<div class="card">
    <form method="GET" action="{{ route('admin.users.index') }}" class="bar" id="userFilterForm">
        <input type="text" name="q" id="userSearchInput" value="{{ $currentSearch }}" placeholder="Tìm theo tên / email...">
        <select name="status" onchange="this.form.submit()">
            <option value="" {{ $currentStatus === '' ? 'selected' : '' }}>Tất cả tài khoản</option>
            <option value="active" {{ $currentStatus === 'active' ? 'selected' : '' }}>Đang hoạt động</option>
            <option value="locked" {{ $currentStatus === 'locked' ? 'selected' : '' }}>Đã khóa</option>
        </select>
    </form>

    <div class="wrap">
        <table>
            <tr>
                <th>Họ tên</th>
                <th>Email</th>
                <th>SĐT</th>
                <th>Địa chỉ mặc định</th>
                <th>Ngày tạo</th>
                <th>Trạng thái</th>
                <th>Thao tác</th>
            </tr>
            @forelse ($userItems as $user)
                @php
                    $fullName = $user->full_name ?? 'Người dùng';
                    $email = $user->email ?? '—';
                    $phone = $user->phone ?: '—';
                    $defaultAddr = $user->default_address ?: '—';
                    $createdText = $user->created_at
                        ? \Illuminate\Support\Carbon::parse($user->created_at)->format('d/m/Y')
                        : '—';
                    $isLocked = (bool) $user->is_locked;
                    $actionUrl = $isLocked
                        ? route('admin.users.unlock', $user->id)
                        : route('admin.users.lock', $user->id);
                @endphp
                <tr>
                    <td>{{ $fullName }}</td>
                    <td>{{ $email }}</td>
                    <td>{{ $phone }}</td>
                    <td>{{ $defaultAddr }}</td>
                    <td>{{ $createdText }}</td>
                    <td>
                        @if ($isLocked)
                            <span class="badge locked">Đã khóa</span>
                        @else
                            <span class="badge on-s">Hoạt động</span>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ $actionUrl }}" class="inline-form" onsubmit="{{ ! $isLocked ? "return confirm('Khóa tài khoản này?');" : '' }}">
                            @csrf
                            @method('PATCH')
                            @if ($isLocked)
                                <button type="submit" class="btn sm">Mở khóa</button>
                            @else
                                <button type="submit" class="btn sm gray">Khóa</button>
                            @endif
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#999">Chưa có người dùng nào.</td></tr>
            @endforelse
        </table>
    </div>

    @if (method_exists($userItems, 'links'))
        <div class="pagination-box">{{ $userItems->withQueryString()->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const input = $('userSearchInput');
        const form = $('userFilterForm');
        if (!input || !form) return;

        if (sessionStorage.getItem('admin_users_focus_search') === '1') {
            sessionStorage.removeItem('admin_users_focus_search');
            input.focus();
            const len = input.value.length;
            input.setSelectionRange(len, len);
        }

        let timer = null;
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                sessionStorage.setItem('admin_users_focus_search', '1');
                form.submit();
            }, 400);
        });
    })();
</script>
@endpush
