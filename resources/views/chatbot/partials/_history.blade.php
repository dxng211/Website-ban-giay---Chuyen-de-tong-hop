@if($logs->isNotEmpty())
    <div style="font-size: 11px; color: #888; text-align: center; margin: 6px 0;">
        — Lịch sử tư vấn gần đây —
    </div>

    @php $prevTimestamp = null; @endphp

    @foreach($logs as $log)
        @include('chatbot.partials._turn', [
            'prevTimestamp' => $prevTimestamp,
            'turn' => [
                'mode' => 'recommend',
                'foot_length_cm' => $log->foot_length_cm,
                'need_type' => $log->parsed_need_type ?? $log->need_type,
                'gender' => $log->parsed_gender ?? null,
                'price_min' => $log->price_min,
                'price_max' => $log->price_max,
                'ai_reply' => $log->ai_reply,
                'products' => $log->resolved_products ?? collect(),
                'show_size_guide' => false,
                'created_at' => $log->created_at,
            ],
        ])

        @php
            $prevTimestamp = $log->created_at?->timestamp;
        @endphp
    @endforeach
@endif