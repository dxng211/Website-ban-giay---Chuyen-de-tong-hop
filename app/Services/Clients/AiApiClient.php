<?php

namespace App\Services\Clients;
use App\Exceptions\AiServiceException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Gọi Google Gemini API. Khóa API lưu trong .env, đọc qua config('services.gemini'). Chỉ gọi từ server.
 */
class AiApiClient
{
    /**
     * Gửi một lời nhắc, nhận văn bản.
     */
    public function generateText(string $prompt): string
    {
        // TODO: HTTP POST bằng Http::timeout(...); lỗi mạng, quá thời gian -> throw AiServiceException
        $apiKey = trim((string) config('services.gemini.key'));$model = trim((string) config('services.gemini.model', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';

        if ($apiKey === '') {
            throw new AiServiceException('Hệ thống AI chưa được cấu hình khóa API.');
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->post($url, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.4,
                    ],
                ]);
        } catch (Throwable $e) {
            throw new AiServiceException('Không thể kết nối tới dịch vụ AI.');
        }

        if (! $response->successful()) {
            throw new AiServiceException('Dịch vụ AI phản hồi lỗi (' . $response->status() . ').');
        }

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');

        if (trim($text) === '') {
            throw new AiServiceException('AI không trả về nội dung hợp lệ.');
        }

        return trim($text);
    }

    /**
     * Gửi nhu cầu và danh sách ứng viên, yêu cầu Gemini chỉ chọn 2-3 id trong danh sách và trả JSON {product_ids: [...], advice: '...'}.
     */
    public function generateProductSuggestionJson(string $need, array $candidates): array
    {
        // TODO: JSON sai định dạng -> throw AiServiceException
        $candidatesJson = json_encode($candidates, JSON_UNESCAPED_UNICODE);

        $prompt = <<<PROMPT
Bạn là trợ lý tư vấn giày của cửa hàng Hucestore.
Nhu cầu của khách hàng: "{$need}".
Danh sách giày ứng viên (đã kiểm tra đúng size và còn hàng trong kho):
{$candidatesJson}

Yêu cầu bắt buộc:
1. Chỉ chọn từ 2 đến 3 sản phẩm phù hợp nhất với nhu cầu trên (nếu danh sách có ít hơn 2 sản phẩm thì chọn tất cả).
2. Chỉ sử dụng các giá trị "id" có mặt trong danh sách ứng viên ở trên, tuyệt đối không bịa thêm id hay sản phẩm ngoài danh sách.
3. Viết lời tư vấn ngắn gọn, tự nhiên bằng tiếng Việt (1-2 câu) giải thích vì sao các mẫu này hợp với nhu cầu của khách.
4. Chỉ trả về duy nhất một đối tượng JSON thuần túy (không bọc markdown ```json), đúng cấu trúc:
{"product_ids": [1, 2], "advice": "Lời tư vấn ngắn gọn..."}
PROMPT;

        $raw = $this->generateText($prompt);

        // Loại bỏ markdown code fence nếu model vẫn trả kèm ```json ... ```
        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($raw));
        $decoded = json_decode((string) $cleaned, true);

        if (! is_array($decoded) || ! isset($decoded['product_ids']) || ! is_array($decoded['product_ids'])) {
            throw new AiServiceException('Dữ liệu gợi ý từ AI không đúng định dạng JSON.');
        }

        return [
            'product_ids' => array_values(array_map('intval', $decoded['product_ids'])),
            'advice' => trim((string) ($decoded['advice'] ?? '')),
        ];
    }
}
