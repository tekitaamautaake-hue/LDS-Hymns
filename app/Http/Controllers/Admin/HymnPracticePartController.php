<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hymn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HymnPracticePartController extends Controller
{
    private const PART_LABELS = [
        's' => 'Soprano',
        'a' => 'Alto',
        't' => 'Tenor',
        'b' => 'Bass',
        'all' => 'All parts',
    ];

    public function store(Request $request, Hymn $hymn, string $part): RedirectResponse
    {
        abort_unless(isset(self::PART_LABELS[$part]), 404);

        $field = "audio_file_{$part}";
        $validated = $request->validate([
            $field => ['required', 'file', 'mimes:mp3,m4a', 'extensions:mp3,m4a', 'max:6144'],
        ], [
            "{$field}.max" => 'Each practice recording must be 6 MB or smaller.',
            "{$field}.uploaded" => 'The recording failed to upload. Check that it is 6 MB or smaller, then try again.',
        ]);

        $path = $validated[$field]->store("practice-parts/hymn-{$hymn->id}", 'public');
        if (! is_string($path)) {
            return back()->withErrors([$field => 'The recording could not be saved. Please try again.']);
        }

        $practiceParts = $hymn->practice_parts ?? [];
        $previousPath = $practiceParts[$part] ?? null;
        $practiceParts[$part] = $path;
        $hymn->practice_parts = $practiceParts;
        $hymn->practice_line_timings = null;
        $hymn->save();

        if (is_string($previousPath)) {
            Storage::disk('public')->delete($previousPath);
        }

        return back()->with('status', self::PART_LABELS[$part].' recording uploaded.');
    }

    public function destroy(Hymn $hymn, string $part): RedirectResponse
    {
        abort_unless(isset(self::PART_LABELS[$part]), 404);

        $practiceParts = $hymn->practice_parts ?? [];
        $path = $practiceParts[$part] ?? null;
        abort_unless(is_string($path), 404);

        unset($practiceParts[$part]);
        $hymn->practice_parts = $practiceParts;
        $hymn->practice_line_timings = null;
        $hymn->save();

        Storage::disk('public')->delete($path);

        return back()->with('status', self::PART_LABELS[$part].' recording removed.');
    }
}
