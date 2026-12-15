<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiContentGenerator
{
    public function generate(array $parts, array $generationConfig, string $feature): Response|JsonResponse
    {
        $apiKey = config('services.gemini.api_key');
        if (! filled($apiKey)) {
            $message = $feature === 'notation'
                ? 'AI music notation generation is not configured. Set GEMINI_API_KEY on the server.'
                : 'AI verse generation is not configured. Set GEMINI_API_KEY on the server.';

            return response()->json(['message' => $message], 503);
        }

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->connectTimeout(5)
                ->timeout(90)
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'
                    .config('services.gemini.model').':generateContent', [
                        'contents' => [['parts' => $parts]],
                        'generationConfig' => $generationConfig,
                    ]);
        } catch (ConnectionException) {
            return response()->json([
                'message' => 'Gemini could not be reached. Check the server connection and try again.',
            ], 502);
        }

        if ($response->successful()) {
            return $response;
        }

        $providerStatus = $response->json('error.status');
        $providerMessage = $response->json('error.message');
        $label = $feature === 'notation' ? 'music notation' : 'verse';
        Log::warning("Gemini {$label} generation request failed.", [
            'http_status' => $response->status(),
            'provider_status' => is_string($providerStatus) ? $providerStatus : null,
            'provider_message' => is_string($providerMessage) ? substr($providerMessage, 0, 500) : null,
        ]);

        if ($response->status() === 429) {
            $status = 429;
            $message = 'Gemini is rate-limiting requests. Wait a moment and try again.';
        } elseif (in_array($response->status(), [401, 403], true)
            || $providerStatus === 'API_KEY_INVALID'
            || (is_string($providerMessage) && str_contains(strtolower($providerMessage), 'api key'))) {
            $status = 502;
            $message = 'Google rejected the API key or project. Verify the key and Gemini API access in Google AI Studio.';
        } elseif (in_array($response->status(), [400, 404], true)) {
            $status = 502;
            $message = 'Gemini rejected the request. Check the configured model and the server log for details.';
        } else {
            $status = 502;
            $message = "Gemini returned an error (HTTP {$response->status()}). Check the server log for details.";
        }

        return response()->json(['message' => $message], $status);
    }
}
