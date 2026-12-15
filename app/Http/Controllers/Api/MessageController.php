<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/messages — from the app's "Send a message" screen.
 * Rate-limited per IP address (see AppServiceProvider). The IP address
 * is not stored with the message, matching the privacy policy.
 */
class MessageController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Honeypot: the app never fills "website"; simple spam bots do.
        if ($request->filled('website')) {
            return response()->json(['status' => 'ok'], 201);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'hymn_number' => ['nullable', 'integer', 'min:1'],
            'message' => ['required', 'string', 'max:1000'],
        ]);

        Message::create([
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
            'hymn_number' => $data['hymn_number'] ?? null,
            'body' => $data['message'],
        ]);

        return response()->json(['status' => 'ok'], 201);
    }
}
