@extends('errors.layout')

@section('code', '500')
@section('title', 'Đã xảy ra lỗi hệ thống')
@section('message', 'Máy chủ đang gặp sự cố tạm thời khi xử lý yêu cầu của bạn. Vui lòng thử lại sau ít phút.')
@section('actions')
    <a href="{{ url('/') }}" class="btn">Về trang chủ</a>
    <button type="button" class="btn btn-outline" onclick="location.reload()">Thử lại</button>
@endsection