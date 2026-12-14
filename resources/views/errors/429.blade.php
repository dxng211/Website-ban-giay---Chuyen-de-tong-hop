@extends('errors.layout')

@section('code', '429')
@section('title', 'Thao tác quá nhanh')
@section('message', 'Bạn đã gửi quá nhiều yêu cầu trong thời gian ngắn. Vui lòng chờ khoảng 1 phút rồi thử lại.')
@section('actions')
    <button type="button" class="btn" onclick="history.back()">Quay lại</button>
    <a href="{{ url('/') }}" class="btn btn-outline">Về trang chủ</a>
@endsection