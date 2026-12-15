<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hymn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * GET /api/v1/catalog?since=<ISO 8601 time>
 *
 * Without "since": every published hymn (first sync, or to rebuild the
 * app's bundled assets/hymns.json).
 * With "since": only hymns published or changed since then, plus the hymns
 * that were deleted or unpublished, so the phone can remove them.
 * The phone stores "serverTime" from the reply and sends it next time.
 */
class CatalogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['since' => ['nullable', 'date']]);

        $serverTime = now();
        $since = $request->filled('since')
            ? Carbon::parse($request->query('since'))
            : null;

        $hymns = Hymn::published()
            ->with(['topic', 'verses', 'sheetPages'])
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderBy('number')
            ->get()
            ->map(fn (Hymn $h) => $h->toAppArray())
            ->values();

        $removed = [];
        if ($since) {
            $removed = Hymn::withTrashed()
                ->where(function ($q) use ($since) {
                    $q->where('deleted_at', '>=', $since)
                        ->orWhere(fn ($q) => $q
                            ->where('updated_at', '>=', $since)
                            ->where('status', '!=', Hymn::PUBLISHED));
                })
                ->get(['id', 'number'])
                ->map(fn (Hymn $h) => ['id' => $h->id, 'number' => $h->number])
                ->values();
        }

        return response()->json([
            'serverTime' => $serverTime->toIso8601String(),
            'full' => $since === null,
            'hymns' => $hymns,
            'removed' => $removed,
        ]);
    }
}
