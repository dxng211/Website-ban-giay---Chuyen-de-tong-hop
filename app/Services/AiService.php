<?php

namespace App\Services;

use App\Exceptions\AiServiceException;
use App\Models\ChatbotLog;
use App\Models\Product;
use App\Models\SizeChart;
use App\Models\User;
use App\Repositories\ProductRepository;
use App\Services\Clients\AiApiClient;
use Illuminate\Support\Collection;

/**
 * Phụ thuộc: AiApiClient, ProductRepository, SizeChart và ChatbotLog (Model, truy cập trực tiếp).
 * Nguyên tắc: code quy đổi size và lọc sản phẩm; Gemini chỉ chọn 2-3 mẫu trong danh sách đã lọc và viết lời tư vấn.
 */
class AiService
{
    public function __construct(
        private readonly AiApiClient $aiClient,
        private readonly ProductRepository $products,
    ) {}

    /**
     * Tư vấn size và gợi ý sản phẩm (UC08, Seq02).
     */
    public function suggest(array $data, ?User $user, string $sessionToken): array
    {
        // TODO: tra size: SizeChart::where('chart_key', 'shoe_vn')->coveringValue($footLength)->first(); không có -> trả Notice (chân ngoài bảng)
        // TODO: $this->products->getProductsBySizeAndPrice(size, giá min, giá max); rỗng -> trả size kèm Notice (không gọi Gemini)
        // TODO: $this->aiClient->generateProductSuggestionJson(need, ứng viên); lỗi -> throw AiServiceException
        // TODO: kiểm tra id Gemini chọn thuộc danh sách ứng viên (loại id lạ); ChatbotLog::create(...) ghi lịch sử
        // TODO: return ['suggested_size' => ..., 'products' => ..., 'ai_reply' => ...]
        $mode = $data['mode'] ?? 'recommend';
        $footLength = round((float) $data['foot_length_cm'], 1);

        if ($mode === 'size') {
            return $this->suggestForSingleProduct((int) $data['product_id'], $footLength);
        }

        $need = trim((string) $data['need_type']);
        $gender = $data['gender'] ?? null;
        $priceMin = $data['price_min'] ?? null;
        $priceMax = $data['price_max'] ?? null;

        // Bước 2 (code): tra bảng size_charts của giày
        $sizeRow = SizeChart::query()
            ->where('chart_key', 'shoe_vn')
            ->coveringValue($footLength)
            ->orderBy('sort_order')
            ->first();

        if (! $sizeRow) {
            return [
                'mode' => 'recommend',
                'status' => 'out_of_range',
                'foot_length_cm' => $footLength,
                'need_type' => $need,
                'gender' => $gender,
                'price_min' => $priceMin,
                'price_max' => $priceMax,
                'suggested_size' => null,
                'products' => collect(),
                'ai_reply' => "Với chiều dài chân {$footLength} cm, hiện cửa hàng chưa có size tương ứng trong bảng quy đổi. Bạn có thể mở bảng hướng dẫn chọn size để đối chiếu thêm nhé!",
                'show_size_guide' => true,
                'size_chart_key' => 'shoe_vn',
                'created_at' => now('Asia/Ho_Chi_Minh'),
            ];
        }

        $sizeLabel = (string) $sizeRow->size_label;

        // Bước 3 (code): lấy danh sách giày ứng viên còn size, đúng giới tính & trong khoảng giá
        $candidates = $this->products->getProductsBySizeAndPrice($sizeLabel, $priceMin, $priceMax, 10, $gender);

        if ($candidates->isEmpty()) {
            return [
                'mode' => 'recommend',
                'status' => 'no_stock',
                'foot_length_cm' => $footLength,
                'need_type' => $need,
                'gender' => $gender,
                'price_min' => $priceMin,
                'price_max' => $priceMax,
                'suggested_size' => $sizeLabel,
                'products' => collect(),
                'ai_reply' => "Với chân dài {$footLength} cm, size phù hợp của bạn là {$sizeLabel}. Tuy nhiên các mẫu theo tiêu chí bạn chọn hiện đang hết size {$sizeLabel}, bạn thử nới rộng khoảng giá hoặc đổi bộ lọc giới tính để xem thêm mẫu nhé!",
                'show_size_guide' => false,
                'size_chart_key' => 'shoe_vn',
                'created_at' => now('Asia/Ho_Chi_Minh'),
            ];
        }

        // Bước 4 (AI): chuẩn bị dữ liệu rút gọn của các ứng viên để gửi cho Gemini
        $candidatePayload = $candidates->map(function (Product $product) {
            $hasDiscount = $product->sale_price && $product->sale_price > 0 && $product->sale_price < $product->base_price;
            $effectivePrice = (int) ($hasDiscount ? $product->sale_price : $product->base_price);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'price_vnd' => $effectivePrice,
                'gender' => is_object($product->gender) ? $product->gender->value : $product->gender,
                'description' => mb_substr(strip_tags((string) $product->description), 0, 140),
            ];
        })->values()->all();

        $aiResult = $this->aiClient->generateProductSuggestionJson($need, $candidatePayload);

        // Bước 5 (code): lọc chặt ID Gemini chọn phải nằm trong danh sách ứng viên
        $candidateMap = $candidates->keyBy('id');
        $selectedProducts = collect($aiResult['product_ids'])
            ->unique()
            ->filter(fn (int $id) => $candidateMap->has($id))
            ->take(3)
            ->map(fn (int $id) => $candidateMap->get($id))
            ->values();

        if ($selectedProducts->isEmpty()) {
            $selectedProducts = $candidates->take(3)->values();
        }

        $advice = $aiResult['advice'] !== ''
            ? $aiResult['advice']
            : 'Dưới đây là các mẫu giày phù hợp với nhu cầu của bạn và đang sẵn hàng tại cửa hàng.';

        $fullReply = "Với chân dài {$footLength} cm, size phù hợp là {$sizeLabel}. {$advice}";

        // Bước 6 (code): chỉ lưu lịch sử cho người đã đăng nhập (Guest không lưu)
        if ($user) {
            $storedNeedType = $gender ? "{$need}|{$gender}" : $need;

            ChatbotLog::query()->create([
                'user_id' => $user->id,
                'session_token' => $sessionToken,
                'need_type' => $storedNeedType,
                'foot_length_cm' => $footLength,
                'price_min' => $priceMin,
                'price_max' => $priceMax,
                'suggested_product_ids' => $selectedProducts->pluck('id')->all(),
                'ai_reply' => $fullReply,
            ]);
        }

        return [
            'mode' => 'recommend',
            'status' => 'ok',
            'foot_length_cm' => $footLength,
            'need_type' => $need,
            'gender' => $gender,
            'price_min' => $priceMin,
            'price_max' => $priceMax,
            'suggested_size' => $sizeLabel,
            'products' => $selectedProducts,
            'ai_reply' => $fullReply,
            'show_size_guide' => false,
            'size_chart_key' => 'shoe_vn',
            'created_at' => now('Asia/Ho_Chi_Minh'),
        ];
    }

    /**
     * Chế độ hỏi size trực tiếp cho sản phẩm đang xem ở trang chi tiết (mục 12.2, không lưu lịch sử).
     */
    private function suggestForSingleProduct(int $productId, float $footLength): array
    {
        $product = $this->products->findWithSizes($productId);

        if (! $product) {
            throw new AiServiceException('Không tìm thấy thông tin sản phẩm.');
        }

        $chartKey = $product->category?->size_chart_key;

        if (! $chartKey) {
            return [
                'mode' => 'size',
                'status' => 'no_chart',
                'foot_length_cm' => $footLength,
                'suggested_size' => null,
                'ai_reply' => "Sản phẩm \"{$product->name}\" không áp dụng bảng quy đổi theo chiều dài bàn chân.",
                'show_size_guide' => false,
                'size_chart_key' => null,
                'created_at' => now('Asia/Ho_Chi_Minh'),
            ];
        }

        $sizeRow = SizeChart::query()
            ->where('chart_key', $chartKey)
            ->coveringValue($footLength)
            ->orderBy('sort_order')
            ->first();

        if (! $sizeRow) {
            return [
                'mode' => 'size',
                'status' => 'out_of_range',
                'foot_length_cm' => $footLength,
                'suggested_size' => null,
                'ai_reply' => "Với chiều dài chân {$footLength} cm, chưa tìm thấy size tương ứng trong bảng kích cỡ của sản phẩm này. Bạn có thể mở bảng hướng dẫn chọn size để xem chi tiết.",
                'show_size_guide' => true,
                'size_chart_key' => $chartKey,
                'created_at' => now('Asia/Ho_Chi_Minh'),
            ];
        }

        $sizeLabel = (string) $sizeRow->size_label;
        $variant = $product->variants->firstWhere('size', $sizeLabel);
        $inStock = $variant && (int) $variant->stock_quantity > 0;
        $stockQty = $variant ? (int) $variant->stock_quantity : 0;

        $stockStatusText = $inStock
            ? "đang còn hàng ({$stockQty} sản phẩm)"
            : 'hiện đang tạm hết hàng';

        $prompt = <<<PROMPT
Bạn là trợ lý tư vấn của cửa hàng Hucestore.
Khách hàng đang xem sản phẩm "{$product->name}" và có chiều dài chân {$footLength} cm.
Hệ thống đã đối chiếu bảng size chính xác: size phù hợp là "{$sizeLabel}" và tình trạng kho của size này là "{$stockStatusText}".
Hãy viết 1-2 câu tư vấn ngắn gọn, thân thiện bằng tiếng Việt báo rõ size phù hợp và tình trạng còn/hết hàng cho khách (không bịa thêm thông tin ngoài dữ liệu trên, chỉ dùng văn bản thuần, không dùng ký tự định dạng Markdown).
PROMPT;

        $reply = $this->aiClient->generateText($prompt);

        return [
            'mode' => 'size',
            'status' => 'ok',
            'foot_length_cm' => $footLength,
            'suggested_size' => $sizeLabel,
            'in_stock' => $inStock,
            'ai_reply' => $reply,
            'show_size_guide' => ! $inStock,
            'size_chart_key' => $chartKey,
            'created_at' => now('Asia/Ho_Chi_Minh'),
        ];
    }

    /**
     * Lịch sử tư vấn của người dùng (hoặc của phiên Guest).
     */
    public function listMine(?User $user, string $sessionToken): Collection
    {
        // TODO: ChatbotLog::where(...)->latest()->get()
        if (! $user) {
            return collect();
        }

        $logs = ChatbotLog::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->reverse()
            ->values();

        $allProductIds = $logs
            ->flatMap(fn (ChatbotLog $log) => $log->suggested_product_ids ?? [])
            ->unique()
            ->filter()
            ->values()
            ->all();

        $productsById = Product::query()
            ->whereIn('id', $allProductIds)
            ->with([
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'category',
            ])
            ->get()
            ->keyBy('id');

        return $logs->map(function (ChatbotLog $log) use ($productsById) {
            $products = collect($log->suggested_product_ids ?? [])
                ->map(fn ($id) => $productsById->get((int) $id))
                ->filter()
                ->values();

            $rawNeed = (string) $log->need_type;
            $parsedNeed = $rawNeed;
            $parsedGender = null;

            if (str_contains($rawNeed, '|')) {
                [$parsedNeed, $genderPart] = explode('|', $rawNeed, 2);
                $parsedGender = in_array($genderPart, ['male', 'female', 'unisex'], true)
                    ? $genderPart
                    : null;
            }

            $log->setAttribute('resolved_products', $products);
            $log->setAttribute('parsed_need_type', $parsedNeed);
            $log->setAttribute('parsed_gender', $parsedGender);

            return $log;
        });
    }
}
