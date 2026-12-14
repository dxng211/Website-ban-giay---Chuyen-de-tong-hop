<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SizeChart;
use App\Models\SizeChartGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_chatbot_recommend_returns_200_with_fake_gemini_response(): void
    {
        // Arrange
        $product = $this->seedShoeCatalogForChatbot();
        $this->fakeGeminiResponse($product->id, 'Giày Runner Pro êm ái và rất phù hợp để chạy bộ.');

        // Act
        $response = $this->postJson('/chatbot/recommend', [
            'mode' => 'recommend',
            'foot_length_cm' => 25.0,
            'need_type' => 'chạy bộ',
        ]);

        // Assert
        $response->assertOk();
        $response->assertJsonStructure(['html', 'suggested_size']);
        $response->assertJsonPath('suggested_size', '40');
        $this->assertStringContainsString('Giày Runner Pro', (string) $response->json('html'));

        Http::assertSentCount(1);
    }

    public function test_chatbot_recommend_returns_429_when_exceeding_10_requests_per_minute(): void
    {
        // Arrange
        $product = $this->seedShoeCatalogForChatbot();
        $this->fakeGeminiResponse($product->id, 'Gợi ý phù hợp cho bạn.');

        $payload = [
            'mode' => 'recommend',
            'foot_length_cm' => 25.0,
            'need_type' => 'chạy bộ',
        ];

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/chatbot/recommend', $payload)->assertOk();
        }

        // Act
        $response = $this->postJson('/chatbot/recommend', $payload);

        // Assert
        $response->assertStatus(429);
    }

    public function test_guest_accessing_chatbot_history_is_blocked(): void
    {
        // Arrange

        // Act
        $webResponse = $this->get('/chatbot/history');
        $jsonResponse = $this->getJson('/chatbot/history');

        // Assert
        $webResponse->assertRedirect(route('account'));
        $jsonResponse->assertUnauthorized();
    }

    private function seedShoeCatalogForChatbot(): Product
    {
        SizeChartGroup::create([
            'chart_key' => 'shoe_vn',
            'chart_name' => 'Bảng size giày Việt Nam',
            'size_column_label' => 'Size VN',
            'reference_column_label' => 'Chiều dài chân',
            'unit' => 'cm',
        ]);

        SizeChart::create([
            'chart_key' => 'shoe_vn',
            'size_label' => '40',
            'reference_min' => 24.50,
            'reference_max' => 25.20,
            'sort_order' => 1,
        ]);

        $category = Category::create([
            'name' => 'Giày chạy bộ',
            'group_type' => 'shoe',
            'slug' => 'giay-chay-bo',
            'size_chart_key' => 'shoe_vn',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'RUN-001',
            'name' => 'Giày Runner Pro',
            'description' => 'Giày chạy bộ êm ái, thoáng khí.',
            'gender' => 'unisex',
            'base_price' => 1200000,
            'is_active' => true,
        ]);

        ProductVariant::create([
            'product_id' => $product->id,
            'size' => '40',
            'variant_sku' => 'RUN-001-40',
            'stock_quantity' => 5,
        ]);

        return $product;
    }

    private function fakeGeminiResponse(int $productId, string $advice): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'product_ids' => [$productId],
                                        'advice' => $advice,
                                    ], JSON_UNESCAPED_UNICODE),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);
    }
}
