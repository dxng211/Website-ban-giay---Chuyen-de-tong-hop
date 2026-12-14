@extends('layouts.admin')

@section('title', 'Chi tiết đơn hàng ' . ($order->order_code ?? '#' . $order->id))
@section('page-title', 'Chi Tiết Đơn Hàng ' . ($order->order_code ?? '#' . $order->id))

@section('content')
@php
    $rawStatus = $order->order_status instanceof \BackedEnum
        ? (string) $order->order_status->value
        : (string) ($order->order_status ?? 'pending');
    $statusInfo = match ($rawStatus) {
        'completed' => ['label' => 'Đã hoàn thành', 'class' => 'completed'],
        'shipping' => ['label' => 'Đang giao', 'class' => 'shipping'],
        'cancelled' => ['label' => 'Đã hủy', 'class' => 'cancelled'],
        default => ['label' => 'Chờ xử lý', 'class' => 'pending'],
    };
    $payMethod = $order->payment_method instanceof \BackedEnum ? $order->payment_method->value : (string) $order->payment_method;
    $payStatus = $order->payment_status instanceof \BackedEnum ? $order->payment_status->value : (string) $order->payment_status;
@endphp

<div class="card">
    <div class="bar">
        <h3 style="margin:0">Đơn hàng {{ $order->order_code }}</h3>
        <span class="sp"></span>
        <a href="{{ route('admin.orders.index') }}" class="btn sm gray">Quay lại</a>
    </div>

    <p><b>{{ $order->recipient_name }}</b> · SĐT {{ $order->recipient_phone }} · {{ $order->shipping_address }}</p>
    <p>Thanh toán: {{ $payMethod === 'bank_transfer' ? 'Chuyển khoản' : 'COD' }} ({{ $payStatus === 'paid' ? 'Đã thanh toán' : 'Chưa thanh toán' }})</p>
    @if ($order->note)
        <p>Ghi chú: {{ $order->note }}</p>
    @endif
    <br>

    <div class="wrap">
        <table>
            <tr><th>Sản phẩm</th><th>Size</th><th>SL</th><th class="r">Thành tiền</th></tr>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->product_name_snapshot }}</td>
                    <td>{{ $item->size_snapshot }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td class="r">{{ number_format((int) $item->subtotal, 0, ',', '.') }}₫</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3"><b>Tổng cộng</b></td>
                <td class="r price">{{ number_format((int) $order->total_amount, 0, ',', '.') }}₫</td>
            </tr>
        </table>
    </div>
    <br>

    <p>Trạng thái: <span class="badge {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span></p>
    <br>

    @if ($rawStatus === 'pending')
        <form method="POST" action="{{ route('admin.orders.status', $order->id) }}" class="inline-form">
            @csrf
            @method('PATCH')
            <input type="hidden" name="order_status" value="shipping">
            <button type="submit" class="btn sm">Chuyển: Đang giao</button>
        </form>
    @elseif ($rawStatus === 'shipping')
        <form method="POST" action="{{ route('admin.orders.status', $order->id) }}" class="inline-form">
            @csrf
            @method('PATCH')
            <input type="hidden" name="order_status" value="completed">
            <button type="submit" class="btn sm">Chuyển: Đã hoàn thành</button>
        </form>
    @endif

    @if (in_array($rawStatus, ['pending', 'shipping'], true))
        <form method="POST" action="{{ route('admin.orders.cancel', $order->id) }}" class="inline-form" onsubmit="return confirm('Xác nhận hủy đơn? Tồn kho từng size sẽ được cộng trả lại.');">
            @csrf
            <button type="submit" class="btn sm gray">Hủy đơn &amp; hoàn kho</button>
        </form>
    @endif

    @if ($payMethod === 'bank_transfer' && $payStatus !== 'paid' && $rawStatus !== 'cancelled')
        <form method="POST" action="{{ route('admin.orders.payment', $order->id) }}" class="inline-form">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn sm dark">Xác nhận đã nhận tiền</button>
        </form>
    @endif
</div>
@endsection
