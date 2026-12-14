@extends('errors.layout')

@section('code', '404')
@section('title', 'Không tìm thấy trang')
@section('message', 'Đường dẫn bạn truy cập không tồn tại hoặc sản phẩm đã ngừng kinh doanh.')
@section('actions')
    <a href="{{ url('/') }}" class="btn">Về trang chủ</a>
    <a href="{{ url('/products') }}" class="btn btn-outline">Xem sản phẩm</a>
@endsection