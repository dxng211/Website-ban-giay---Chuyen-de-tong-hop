@extends('errors.layout')

@section('code', '419')
@section('title', 'Phiên làm việc đã hết hạn')
@section('message', 'Trang đã mở quá lâu nên mã bảo mật hết hiệu lực. Vui lòng tải lại trang và thử lại.')
@section('actions')
    <button type="button" class="btn" onclick="location.reload()">Tải lại trang</button>
    <a href="{{ url('/') }}" class="btn btn-outline">Về trang chủ</a>
@endsection