@extends('layouts.app')

@section('title', 'Thanh Toán - Hucestore')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/cart-checkout.css') }}">
@endpush

@section('content')
    <div class="small-container" style="margin-top: 30px; margin-bottom: 60px;">
        <h2>Thông Tin Thanh Toán & Đặt Hàng</h2>

        <div id="checkoutAlert" class="checkout-alert" style="display: none;"></div>

        <form id="checkoutForm"
              data-url="{{ route('checkout.store') }}"
              data-account-url="{{ route('account') }}"
              novalidate>
            <div class="row" style="align-items: flex-start; margin-top: 20px;">
                {{-- Cột trái: Thông tin giao hàng --}}
                <div class="col-2 checkout-form">
                    @include('checkout.partials._shipping-form', ['user' => $user])
                </div>

                {{-- Cột phải: Tóm tắt đơn hàng + Phương thức thanh toán + VietQR --}}
                <div class="col-2 checkout-form">
                    @include('checkout.partials._order-summary', ['cart' => $cart])

                    @include('checkout.partials._payment-methods')

                    @include('checkout.partials._vietqr')

                    <button type="submit" id="confirmOrderBtn" class="btn" style="width: 100%; margin-top: 22px;">
                        Xác Nhận Đặt Hàng
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/checkout.js') }}"></script>
@endpush