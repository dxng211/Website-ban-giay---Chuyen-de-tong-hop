@extends('layouts.admin')

@section('title', 'Đơn hàng - Admin')
@section('page-title', 'Quản Lý Đơn Hàng')

@section('content')
@php
    $orderItems = $orders ?? collect();
    $currentStatus = (string) request('status', '');
@endphp

<div class="card">
    <form method="GET" action="{{ route('admin.orders.index') }}" class="bar">
        <select name="status" id="fs" onchange="this.form.submit()">
            <option value="" {{ $currentStatus === '' ? 'selected' : '' }}>Tất cả trạng thái</option>
            <option value="pending" {{ $currentStatus === 'pending' ? 'selected' : '' }}>Chờ xử lý</option>
            <option value="shipping" {{ $currentStatus === 'shipping' ? 'selected' : '' }}>Đang giao</option>
            <option value="completed" {{ $currentStatus === 'completed' ? 'selected' : '' }}>Đã hoàn thành</option>
            <option value="cancelled" {{ $currentStatus === 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
        </select>
    </form>

    <div class="wrap">
        <table>
            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>Ngày đặt</th>
                    <th>Thanh toán</th>
                    <th class="r">Tổng tiền</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orderItems as $order)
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

                        $orderCode = $order->order_code ?? ('#' . $order->id);
                        $customerName = $order->recipient_name ?? optional($order->user)->full_name ?? 'Khách lẻ';
                        $dateText = $order->created_at ? \Illuminate\Support\Carbon::parse($order->created_at)->format('d/m/Y') : '—';

                        $payMethod = $order->payment_method instanceof \BackedEnum
                            ? (string) $order->payment_method->value
                            : (string) ($order->payment_method ?? 'cod');
                        $payText = $payMethod === 'bank_transfer' ? 'Chuyển khoản' : 'COD';

                        $payStatus = $order->payment_status instanceof \BackedEnum
                            ? (string) $order->payment_status->value
                            : (string) ($order->payment_status ?? 'unpaid');
                        $payStatusText = $payStatus === 'paid' ? 'Đã thanh toán' : 'Chưa thanh toán';

                        $totalAmount = (int) ($order->total_amount ?? 0);

                        $orderPayload = [
                            'id' => $order->id,
                            'code' => $orderCode,
                            'customer' => $customerName,
                            'phone' => $order->recipient_phone ?? '',
                            'address' => $order->shipping_address ?? '',
                            'note' => $order->note ?? '',
                            'payment_method' => $payMethod,
                            'payment_text' => $payText,
                            'payment_status' => $payStatus,
                            'payment_status_text' => $payStatusText,
                            'status' => $rawStatus,
                            'status_label' => $statusInfo['label'],
                            'status_class' => $statusInfo['class'],
                            'total_amount' => $totalAmount,
                            'status_url' => route('admin.orders.status', $order->id),
                            'cancel_url' => route('admin.orders.cancel', $order->id),
                            'payment_url' => route('admin.orders.payment', $order->id),
                            'items' => collect($order->items ?? [])->map(fn ($it) => [
                                'name' => $it->product_name_snapshot,
                                'size' => $it->size_snapshot,
                                'qty' => (int) $it->quantity,
                                'subtotal' => (int) $it->subtotal,
                            ])->values()->all(),
                        ];
                    @endphp
                    <tr>
                        <td><b>{{ $orderCode }}</b></td>
                        <td>{{ $customerName }}</td>
                        <td>{{ $dateText }}</td>
                        <td>{{ $payText }}</td>
                        <td class="r">{{ number_format($totalAmount, 0, ',', '.') }}₫</td>
                        <td><span class="badge {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span></td>
                        <td>
                            <button type="button" class="btn sm" onclick='showOrder(@json($orderPayload))'>Chi tiết</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;color:#999">Chưa có đơn hàng nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (method_exists($orderItems, 'links'))
        <div class="pagination-box">{{ $orderItems->withQueryString()->links() }}</div>
    @endif
</div>

<div class="modal" id="om">
    <div class="mc">
        <span class="x" onclick="closeM('om')">&times;</span>
        <h3 id="ot"></h3>
        <div id="ob"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showOrder(o) {
        $('ot').textContent = 'Đơn hàng ' + o.code;

        const itemsHtml = (o.items || []).map(x =>
            `<tr>
                <td>${esc(x.name)}</td>
                <td>${esc(x.size)}</td>
                <td>${Number(x.qty)}</td>
                <td class="r">${money(x.subtotal)}</td>
            </tr>`
        ).join('');

        let actionsHtml = '';
        if (o.status === 'pending') {
            actionsHtml += `
                <form method="POST" action="${esc(o.status_url)}" class="inline-form">
                    <input type="hidden" name="_token" value="${csrfToken}">
                    <input type="hidden" name="_method" value="PATCH">
                    <input type="hidden" name="order_status" value="shipping">
                    <button type="submit" class="btn sm">Chuyển: Đang giao</button>
                </form> `;
        } else if (o.status === 'shipping') {
            actionsHtml += `
                <form method="POST" action="${esc(o.status_url)}" class="inline-form">
                    <input type="hidden" name="_token" value="${csrfToken}">
                    <input type="hidden" name="_method" value="PATCH">
                    <input type="hidden" name="order_status" value="completed">
                    <button type="submit" class="btn sm">Chuyển: Đã hoàn thành</button>
                </form> `;
        }

        if (o.status === 'pending' || o.status === 'shipping') {
            actionsHtml += `
                <form method="POST" action="${esc(o.cancel_url)}" class="inline-form" onsubmit="return confirm('Xác nhận hủy đơn? Tồn kho từng size sẽ được cộng trả lại.');">
                    <input type="hidden" name="_token" value="${csrfToken}">
                    <button type="submit" class="btn sm gray">Hủy đơn &amp; hoàn kho</button>
                </form> `;
        }

        if (o.payment_method === 'bank_transfer' && o.payment_status !== 'paid' && o.status !== 'cancelled') {
            actionsHtml += `
                <form method="POST" action="${esc(o.payment_url)}" class="inline-form">
                    <input type="hidden" name="_token" value="${csrfToken}">
                    <input type="hidden" name="_method" value="PATCH">
                    <button type="submit" class="btn sm dark">Xác nhận đã nhận tiền</button>
                </form>`;
        }

        const noteHtml = o.note ? `<p>Ghi chú: ${esc(o.note)}</p>` : '';

        $('ob').innerHTML = `
            <p><b>${esc(o.customer)}</b> · SĐT ${esc(o.phone)} · ${esc(o.address)}</p>
            <p>Thanh toán: ${esc(o.payment_text)} (${esc(o.payment_status_text)})</p>
            ${noteHtml}
            <br>
            <table>
                <tr><th>Sản phẩm</th><th>Size</th><th>SL</th><th class="r">Thành tiền</th></tr>
                ${itemsHtml}
                <tr><td colspan="3"><b>Tổng cộng</b></td><td class="r price">${money(o.total_amount)}</td></tr>
            </table>
            <br>
            <p>Trạng thái: <span class="badge ${esc(o.status_class)}">${esc(o.status_label)}</span></p>
            <br>
            ${actionsHtml}
        `;

        openM('om');
    }
</script>
@endpush
