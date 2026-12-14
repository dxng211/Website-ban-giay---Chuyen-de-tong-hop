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
    <form method="GET" action="{{ route('admin.users.index') }}" class="bar">
        <input type="text" name="q" value="{{ $currentSearch }}" placeholder="Tìm theo tên / email...">
        <select name="status" onchange="this.form.submit()">
            <option value="" {{ $currentStatus === '' ? 'selected' : '' }}>Tất cả tài khoản</option>
            <option value="active" {{ $currentStatus === 'active' ? 'selected' : '' }}>Đang hoạt động</option>
            <option value="locked" {{ $currentStatus === 'locked' ? 'selected' : '' }}>Đã khóa</option>
        </select>
        <button type="submit" class="btn sm dark"><i class="fa fa-search"></i> Tìm</button>
        @if ($currentSearch !== '' || $currentStatus !== '')
            <a href="{{ route('admin.users.index') }}" class="btn sm gray">Bỏ lọc</a>
        @endif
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
