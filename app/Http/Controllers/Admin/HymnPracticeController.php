<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hymn;
use App\Services\GeminiContentGenerator;
use DOMDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HymnPracticeController extends Controller
{
    private const MAX_MUSICXML_BYTES = 5 * 1024 * 1024;

    public function generateMusicXml(
        Request $request,
        Hymn $hymn,
        GeminiContentGenerator $geminiContentGenerator
    ): JsonResponse {
        $validated = $request->validate([
            'sheet_page' => ['required', 'integer'],
        ]);
        $sheetPage = $hymn->sheetPages()->findOrFail($validated['sheet_page']);
        $disk = Storage::disk('public');

        if (! $disk->exists($sheetPage->path)) {
            return response()->json(['message' => 'The selected sheet file is missing from storage.'], 422);
        }

        $mimeType = $sheetPage->isPdf() ? 'application/pdf' : $disk->mimeType($sheetPage->path);
        if (! in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
            return response()->json(['message' => 'Select a PDF or PNG, JPG, or WebP sheet image.'], 422);
        }

        $response = $geminiContentGenerator->generate([
            [
                'text' => 'Transcribe the complete hymn sheet into valid MusicXML 4.0 using a score-partwise root. Preserve every visible vocal and instrumental part, clefs, key and time signatures, measure boundaries, pitches, octaves, rhythms, rests, ties, pickups, and tempo. Attach printed lyric syllables to the correct notes with MusicXML syllabic begin, middle, end, or single values. Do not invent unreadable notes or lyrics. Return only the complete XML document, without markdown fences or explanation.',
            ],
            [
                'inlineData' => [
                    'mimeType' => $mimeType,
                    'data' => base64_encode($disk->get($sheetPage->path)),
                ],
            ],
        ], [
            'temperature' => 0.1,
            'maxOutputTokens' => 32768,
        ], 'notation');

        if ($response instanceof JsonResponse) {
            return $response;
        }

        $musicXml = $response->json('candidates.0.content.parts.0.text');
        $musicXml = is_string($musicXml) ? trim($musicXml) : null;
        if (! is_string($musicXml)
            || strlen($musicXml) > self::MAX_MUSICXML_BYTES
            || ! $this->isValidMusicXml($musicXml)) {
            return response()->json([
                'message' => 'Gemini did not return valid playable notation. Try a clearer sheet and review the result before saving.',
            ], 502);
        }

        return response()->json(['musicxml' => $musicXml]);
    }

    public function uploadMusicXml(Request $request, Hymn $hymn): RedirectResponse
    {
        $validated = $request->validate([
            'musicxml_file' => ['required', 'file', 'extensions:xml,musicxml', 'max:5120'],
        ], [
            'musicxml_file.max' => 'MusicXML files must be 5 MB or smaller.',
        ]);

        $musicXml = $validated['musicxml_file']->getContent();
        if (! $this->isValidMusicXml($musicXml)) {
            return back()->withErrors([
                'musicxml_file' => 'Upload a valid MusicXML score containing at least one part.',
            ]);
        }

        $path = $validated['musicxml_file']->store("musicxml/hymn-{$hymn->id}", 'public');
        if (! is_string($path)) {
            return back()->withErrors(['musicxml_file' => 'The MusicXML file could not be saved. Please try again.']);
        }

        $this->replaceMusicXml($hymn, $path);

        return back()->with('status', 'MusicXML notation uploaded.');
    }

    public function saveGeneratedMusicXml(Request $request, Hymn $hymn): RedirectResponse
    {
        $validated = $request->validate([
            'musicxml' => ['required', 'string'],
        ]);
        $musicXml = $validated['musicxml'];

        if (strlen($musicXml) > self::MAX_MUSICXML_BYTES) {
            return back()->withErrors(['musicxml' => 'MusicXML files must be 5 MB or smaller.']);
        }

        if (! $this->isValidMusicXml($musicXml)) {
            return back()->withErrors(['musicxml' => 'Review a valid MusicXML score before saving it.']);
        }

        $path = "musicxml/hymn-{$hymn->id}/".Str::uuid().'.musicxml';
        if (! Storage::disk('public')->put($path, $musicXml)) {
            return back()->withErrors(['musicxml' => 'The MusicXML notation could not be saved. Please try again.']);
        }

        $this->replaceMusicXml($hymn, $path);

        return back()->with('status', 'Reviewed MusicXML notation saved.');
    }

    public function destroyMusicXml(Hymn $hymn): RedirectResponse
    {
        $path = $hymn->musicxml_path;
        abort_unless(is_string($path), 404);

        $hymn->musicxml_path = null;
        $hymn->save();
        Storage::disk('public')->delete($path);

        return back()->with('status', 'MusicXML notation removed.');
    }

    public function saveLineTimings(Request $request, Hymn $hymn): RedirectResponse
    {
        if (empty($hymn->practice_parts)) {
            return back()->withErrors(['timings' => 'Upload a practice recording before setting lyric timings.']);
        }

        $validated = $request->validate([
            'timings' => ['required', 'array'],
            'timings.*.verse_id' => ['required', 'integer'],
            'timings.*.line_index' => ['required', 'integer', 'min:0'],
            'timings.*.time' => ['required', 'numeric', 'min:0', 'max:7200'],
        ]);

        $expectedLines = [];
        foreach ($hymn->verses as $verse) {
            foreach ($verse->lines() as $lineIndex => $_line) {
                $expectedLines[] = ['verse_id' => $verse->id, 'line_index' => $lineIndex];
            }
        }

        $submittedTimings = $validated['timings'];
        if ($expectedLines === [] || count($submittedTimings) !== count($expectedLines)) {
            return back()->withErrors(['timings' => 'Mark the start of every lyric line before saving timings.']);
        }

        $lineTimings = [];
        $previousTime = -1;
        foreach ($expectedLines as $index => $expectedLine) {
            $submitted = $submittedTimings[$index] ?? null;
            if (! is_array($submitted)
                || (int) $submitted['verse_id'] !== $expectedLine['verse_id']
                || (int) $submitted['line_index'] !== $expectedLine['line_index']) {
                return back()->withErrors(['timings' => 'Mark lyric lines in the same order they appear in the hymn.']);
            }

            $time = (float) $submitted['time'];
            if ($time < $previousTime) {
                return back()->withErrors(['timings' => 'Line timings must move forward through the recording.']);
            }

            $lineTimings[$expectedLine['verse_id']][$expectedLine['line_index']] = round($time, 3);
            $previousTime = $time;
        }

        $hymn->practice_line_timings = $lineTimings;
        $hymn->save();

        return back()->with('status', 'Lyric timings saved.');
    }

    public function destroyLineTimings(Hymn $hymn): RedirectResponse
    {
        abort_unless(is_array($hymn->practice_line_timings), 404);

        $hymn->practice_line_timings = null;
        $hymn->save();

        return back()->with('status', 'Lyric timings removed.');
    }

    private function replaceMusicXml(Hymn $hymn, string $path): void
    {
        $previousPath = $hymn->musicxml_path;
        $hymn->musicxml_path = $path;
        $hymn->save();

        if (is_string($previousPath)) {
            Storage::disk('public')->delete($previousPath);
        }
    }

    private function isValidMusicXml(string $musicXml): bool
    {
        if (strlen($musicXml) > self::MAX_MUSICXML_BYTES || preg_match('/<!ENTITY\b/i', $musicXml) === 1) {
            return false;
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $loaded = $document->loadXML($musicXml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        $root = $document->documentElement;

        return $loaded
            && $root !== null
            && in_array($root->localName, ['score-partwise', 'score-timewise'], true)
            && $root->getElementsByTagNameNS('*', 'part-list')->length > 0
            && $root->getElementsByTagNameNS('*', 'part')->length > 0
            && $root->getElementsByTagNameNS('*', 'note')->length > 0;
    }
}
