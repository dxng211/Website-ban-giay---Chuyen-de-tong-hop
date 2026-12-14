@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/chatbot.css') }}">
    @endpush
@endonce

@php
    $mode = $mode ?? 'recommend';
    $isRecommend = $mode === 'recommend';
    $toggleLabel = $isRecommend ? 'Hỏi AI tư vấn ngay!' : 'Tư vấn sản phẩm này';
    $headerTitle = $isRecommend ? 'Tư vấn chọn giày AI' : 'AI Trợ Lý Sản Phẩm';
    $defaultGreeting = $isRecommend
        ? 'Xin chào! Để tôi giúp bạn chọn đôi giày ưng ý nhất, vui lòng nhập thông tin bên dưới nhé:'
        : 'Bạn đang xem sản phẩm <strong>' . e($product->name ?? '') . '</strong>, nhập chiều dài chân bên dưới để tôi kiểm tra size nhé!';
    $historyUrl = ($isRecommend && auth()->check()) ? route('chatbot.history') : '';
@endphp

<div class="ai-chatbot-widget"
     id="aiChatbotWidget"
     data-mode="{{ $mode }}"
     data-recommend-url="{{ route('chatbot.recommend') }}"
     data-history-url="{{ $historyUrl }}">

    {{-- Lớp phủ làm mờ nền khi phóng to --}}
    <div class="chat-backdrop" id="chatBackdrop"></div>

    <div class="chat-toggle-btn" id="chatToggleBtn">
        <i class="fa fa-comments"></i> <span>{{ $toggleLabel }}</span>
    </div>

    <div class="chat-box-popup" id="chatBox">
        <div class="chat-header">
            <span>{{ $headerTitle }}</span>
            <div class="chat-header-actions">
                <i class="fa fa-expand" id="chatExpandBtn" title="Phóng to khung chat"></i>
                <i class="fa fa-times" id="chatCloseBtn" title="Đóng"></i>
            </div>
        </div>

        {{-- Vùng hội thoại cuộn độc lập ở giữa --}}
        <div class="chat-body" id="chatBody">
            @include('chatbot.partials._message', [
                'type' => 'ai',
                'rawHtml' => $greeting ?? $defaultGreeting,
            ])

            <div id="aiHistoryContainer" style="margin-top: 10px;"></div>
            <div id="aiResult" style="margin-top: 10px;"></div>
        </div>

        {{-- Form nhập liệu ghim cố định ở đáy khung chat --}}
        <div class="chat-footer-form">
            @if($isRecommend)
                @include('chatbot.partials._form-recommend')
            @else
                @include('chatbot.partials._form-size', ['product' => $product])
            @endif
        </div>
    </div>
</div>