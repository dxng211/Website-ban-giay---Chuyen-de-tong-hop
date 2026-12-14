@extends('errors.layout')

@section('code', '503')
@section('title', 'Hệ thống đang bảo trì')
@section('message', 'Hucestore đang nâng cấp hệ thống để phục vụ bạn tốt hơn. Vui lòng quay lại sau ít phút.')
@section('actions')
    <button type="button" class="btn" onclick="location.reload()">Kiểm tra lại</button>
@endsection