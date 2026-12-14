<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChatbotRequest;
use App\Services\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Exceptions\AiServiceException;
use Illuminate\Support\Facades\Auth;

class AiController extends Controller
{
    //
    public function __construct(
        private readonly AiService $aiService,
    ) {}

    /**
     * POST /chatbot/recommend (Seq02, throttle:10,1)
     */
    public function suggest(ChatbotRequest $request): JsonResponse
    {
        // TODO: gọi $this->aiService->suggest($request->validated(), Auth::user(), session()->getId())
        // TODO: bắt AiServiceException -> trả JSON {error: ...} (Hệ thống AI đang bận)
        try {
            $result = $this->aiService->suggest(
                $request->validated(),
                Auth::user(),
                $request->session()->getId()
            );

            $prevTimestamp = $request->filled('last_timestamp')
                ? (int) $request->input('last_timestamp')
                : null;

            $html = view('chatbot.partials._turn', [
                'turn' => $result,
                'prevTimestamp' => $prevTimestamp,
            ])->render();

            return response()->json([
                'html' => $html,
                'suggested_size' => $result['suggested_size'] ?? null,
            ]);
        } catch (AiServiceException $e) {
            $fallbackHtml = view('chatbot.partials._message', [
                'type' => 'ai',
                'message' => 'Hệ thống AI đang bận, vui lòng thử lại sau ít phút.',
                'showSizeGuide' => true,
                'sizeChartUrl' => route('categories.size-chart', 'shoe_vn'),
            ])->render();

            return response()->json([
                'error' => $e->getMessage(),
                'html' => $fallbackHtml,
            ], 503);
        }
    }

    /**
     * GET /chatbot/history
     */
    public function listMine(Request $request): JsonResponse
    {
        // TODO: gọi $this->aiService->listMine(Auth::user(), session()->getId())
        $logs = $this->aiService->listMine(Auth::user(), $request->session()->getId());

        $html = view('chatbot.partials._history', [
            'logs' => $logs,
        ])->render();

        return response()->json([
            'html' => $html,
            'count' => $logs->count(),
        ]);
    }
}
