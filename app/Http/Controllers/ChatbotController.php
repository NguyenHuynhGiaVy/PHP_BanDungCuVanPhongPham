<?php

namespace App\Http\Controllers;

use App\Services\GeminiChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    public function message(Request $request, GeminiChatbotService $chatbot): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        /** @var array<int, array<string, mixed>> $history */
        $history = $request->session()->get('chatbot_history', []);

        $result = $chatbot->reply($request->user(), $validated['message'], $history);

        $request->session()->put('chatbot_history', $result['history']);

        return response()->json([
            'reply' => $result['reply'],
            'payment_url' => $result['payment_url'],
            'order_code' => $result['order_code'],
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->session()->forget('chatbot_history');

        return response()->json(['ok' => true]);
    }
}
