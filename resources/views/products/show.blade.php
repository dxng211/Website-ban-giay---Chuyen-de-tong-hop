@extends('layouts.app')

@section('title', $product->name . ' - Hucestore')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/product-detail.css') }}">
@endpush

@section('content')
    <div class="small-container single-product">
        <div class="row">
            @include('products.partials._gallery')
            @include('products.partials._info')
        </div>

        @include('products.partials._reviews')
        @include('products.partials._related')
    </div>

    @if($product->category?->size_chart_key)
        @include('chatbot.partials._widget', [
            'mode' => 'size',
            'product' => $product,
        ])
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/product-detail.js') }}"></script>
    @if($product->category?->size_chart_key)
        <script src="{{ asset('js/chatbot.js') }}"></script>
    @endif
@endpush