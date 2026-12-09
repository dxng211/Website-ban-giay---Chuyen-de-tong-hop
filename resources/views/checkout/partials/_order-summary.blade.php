<h3>Đơn Hàng Của Bạn</h3>
<div class="checkout-summary-box">
    @foreach($cart->items as $item)
        @php
            $product = $item->variant?->product;
            $sizeText = ($item->variant && $item->variant->size !== 'Mặc định')
                ? " ({$item->variant->size})"
                : '';
        @endphp
        <div class="checkout-summary-item">
            <span>
                {{ $product?->name ?? 'Sản phẩm' }}{{ $sizeText }}
                <strong>x{{ $item->quantity }}</strong>
            </span>
            <strong>{{ number_format((int) $item->subtotal, 0, ',', '.') }}₫</strong>
        </div>
    @endforeach

    <div class="checkout-summary-total">
        <span>Tổng thanh toán:</span>
        <strong style="color: #ff523b; font-size: 18px;">
            {{ number_format((int) $cart->total, 0, ',', '.') }}₫
        </strong>
    </div>
</div>