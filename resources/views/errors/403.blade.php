@extends('errors.layout')

@section('code', '403')
@section('title', 'Không có quyền truy cập')
@section('message')
    {{ $exception->getMessage() ?: 'Bạn không có quyền truy cập trang hoặc thực hiện thao tác này.' }}
@endsection
@section('actions')
    <a href="{{ url('/') }}" class="btn">Về trang chủ</a>
    <button type="button" class="btn btn-outline" onclick="history.back()">Quay lại</button>
@endsection