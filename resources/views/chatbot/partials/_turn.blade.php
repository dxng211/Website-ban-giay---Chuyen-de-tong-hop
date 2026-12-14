@php
    use Illuminate\Support\Carbon;

    $isRecommend = ($turn['mode'] ?? 'recommend') === 'recommend';
    $footLength = rtrim(rtrim((string) ($turn['foot_length_cm'] ?? ''), '0'), '.');
    $needType = trim((string) ($turn['need_type'] ?? ''));
    $gender = $turn['gender'] ?? null;
    $priceMin = $turn['price_min'] ?? null;
    $priceMax = $turn['price_max'] ?? null;
    $products = $turn['products'] ?? collect();
    $showSizeGuide = (bool) ($turn['show_size_guide'] ?? false);
    $chartKey = $turn['size_chart_key'] ?? 'shoe_vn';

    $genderPhrase = match ($gender) {
        'male' => ' dành cho Nam',
        'female' => ' dành cho Nữ',
        'unisex' => ' dành cho Unisex',
        default => '',
    };

    $pricePhrase = '';
    if ($priceMin !== null && $priceMax !== null) {
        $pricePhrase = ' nằm trong khoảng giá '
            . number_format((int) $priceMin, 0, ',', '.')
            . ' - '
            . number_format((int) $priceMax, 0, ',', '.')
            . ' vnđ';
    } elseif ($priceMin !== null) {
        $pricePhrase = ' có giá từ ' . number_format((int) $priceMin, 0, ',', '.') . ' vnđ trở lên';
    } elseif ($priceMax !== null) {
        $pricePhrase = ' có giá dưới ' . number_format((int) $priceMax, 0, ',', '.') . ' vnđ';
    }

    if ($isRecommend) {
        $userSentence = "Tôi cần tìm giày phục vụ nhu cầu {$needType}{$genderPhrase} với chiều dài chân là {$footLength} cm{$pricePhrase}";
    } else {
        $userSentence = "Tôi đang xem mẫu này với chiều dài chân là {$footLength} cm, không biết có size nào phù hợp không?";
    }

    $createdAt = isset($turn['created_at'])
        ? Carbon::parse($turn['created_at'])->timezone('Asia/Ho_Chi_Minh')
        : now('Asia/Ho_Chi_Minh');

    $prevDt = isset($prevTimestamp) && $prevTimestamp !== null
        ? Carbon::createFromTimestamp((int) $prevTimestamp, 'Asia/Ho_Chi_Minh')
        : null;

    $diffMinutes = $prevDt
        ? (intdiv($createdAt->timestamp, 60) - intdiv($prevDt->timestamp, 60))
        : null;

    $showTimestamp = $prevDt === null
        || ! $createdAt->isSameDay($prevDt)
        || $diffMinutes >= 15;

    $timeLabel = $createdAt->isToday()
        ? $createdAt->format('H:i')
        : $createdAt->format('H:i d/m/Y');
@endphp

<div class="chat-turn" data-timestamp="{{ $createdAt->timestamp }}" style="margin-top: 10px;">
    @if($showTimestamp)
        <div class="chat-timestamp">{{ $timeLabel }}</div>
    @endif

    {{-- Bong bóng tin nhắn màu cam của người dùng --}}
    <div class="chat-msg user">{{ $userSentence }}</div>

    {{-- Lời tư vấn của AI --}}
    @include('chatbot.partials._message', [
        'type' => 'ai',
        'message' => $turn['ai_reply'] ?? '',
        'showSizeGuide' => $showSizeGuide,
        'sizeChartUrl' => $chartKey ? route('categories.size-chart', $chartKey) : '',
    ])

    {{-- Danh sách 2-3 thẻ sản phẩm thật từ CSDL --}}
    @foreach($products as $item)
        @php
            $firstImage = $item->images->first()?->image_url ?? 'images/product-11.jpg';
            $hasDiscount = $item->sale_price && $item->sale_price > 0 && $item->sale_price < $item->base_price;
            $displayPrice = (int) ($hasDiscount ? $item->sale_price : $item->base_price);
        @endphp
        <a href="{{ route('products.show', $item->id) }}"
           target="_blank"
           rel="noopener"
           class="chat-card"
           title="Xem chi tiết {{ $item->name }}">
            <img src="{{ asset($firstImage) }}" alt="{{ $item->name }}">
            <div class="chat-card-info">
                <h5>{{ $item->name }}</h5>
                <p>{{ number_format($displayPrice, 0, ',', '.') }}₫</p>
            </div>
            <i class="fa fa-angle-right chat-card-arrow"></i>
        </a>
    @endforeach
</div>