<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hymn;
use App\Models\SheetPage;
use App\Models\Topic;
use App\Services\GeminiContentGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HymnController extends Controller
{
    private bool $audioChanged = false;

    public function __construct(private GeminiContentGenerator $geminiContentGenerator) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $hymns = Hymn::with('topic')
            ->withCount('sheetPages')
            ->when($q !== '', function ($query) use ($q) {
                if (ctype_digit($q)) {
                    $query->where('number', (int) $q);
                } else {
                    $query->where(fn ($w) => $w
                        ->where('title', 'like', "%{$q}%")
                        ->orWhere('english_title', 'like', "%{$q}%"));
                }
            })
            ->when(in_array($status, [Hymn::DRAFT, Hymn::PUBLISHED], true),
                fn ($query) => $query->where('status', $status))
            ->orderBy('number')
            ->paginate(50)
            ->withQueryString();

        return view('admin.hymns.index', compact('hymns', 'q', 'status'));
    }

    public function create(): View
    {
        $hymn = new Hymn([
            'status' => Hymn::DRAFT,
            'number' => ((int) Hymn::max('number')) + 1,
        ]);

        return view('admin.hymns.form', [
            'hymn' => $hymn,
            'topics' => Topic::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $hymn = $this->save($request, new Hymn);

        return $this->afterSave($hymn, "Hymn {$hymn->number} added.");
    }

    public function edit(Hymn $hymn): View
    {
        $hymn->load(['verses', 'sheetPages']);

        return view('admin.hymns.form', [
            'hymn' => $hymn,
            'topics' => Topic::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Hymn $hymn): RedirectResponse
    {
        $this->save($request, $hymn);

        return $this->afterSave($hymn, "Hymn {$hymn->number} saved.");
    }

    public function generateVerses(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sheet' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'extensions:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $apiKey = config('services.gemini.api_key');
        if (! filled($apiKey)) {
            return response()->json([
                'message' => 'AI verse generation is not configured. Set GEMINI_API_KEY on the server.',
            ], 503);
        }

        $file = $validated['sheet'];
        $mimeType = $file->getMimeType();
        if (! in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
            return response()->json(['message' => 'Upload a PDF or PNG, JPG, or WebP sheet image.'], 422);
        }

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'title' => [
                    'type' => 'STRING',
                    'description' => 'The hymn title exactly as printed on the sheet. Use an empty string if no clear title is visible.',
                ],
                'verses' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'kind' => ['type' => 'STRING', 'enum' => ['verse', 'chorus']],
                            'text' => ['type' => 'STRING'],
                        ],
                        'required' => ['kind', 'text'],
                    ],
                ],
            ],
            'required' => ['title', 'verses'],
        ];

        $response = $this->geminiContentGenerator->generate([
            [
                'text' => 'Read the hymn title and transcribe the lyrics visible in this sheet music. Return the title exactly as printed in the original language; use an empty title if none is clearly visible. Many sheets are in Kiribati; preserve the original language, spelling, punctuation, and line breaks. Do not translate or invent missing words; mark unreadable lyric words as [unclear]. Return each stanza as kind "verse", and use kind "chorus" only for a clearly marked refrain. Omit other headings and musical directions.',
            ],
            [
                'inlineData' => [
                    'mimeType' => $mimeType,
                    'data' => base64_encode($file->getContent()),
                ],
            ],
        ], [
            'responseMimeType' => 'application/json',
            'responseJsonSchema' => $schema,
        ], 'verses');

        if ($response instanceof JsonResponse) {
            return $response;
        }

        $generatedText = $response->json('candidates.0.content.parts.0.text');
        try {
            $result = is_string($generatedText) ? json_decode($generatedText, true, flags: JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException) {
            $result = null;
        }

        $title = $result['title'] ?? null;
        if (! is_string($title) || mb_strlen($title) > 255) {
            return response()->json([
                'message' => 'Gemini returned an invalid title. Please try again.',
            ], 502);
        }

        $verses = $result['verses'] ?? null;
        if (! is_array($verses) || $verses === [] || count($verses) > 30) {
            return response()->json([
                'message' => 'Gemini did not return usable verses. Try a clearer or smaller sheet image.',
            ], 502);
        }

        $normalizedVerses = [];
        foreach ($verses as $verse) {
            if (! is_array($verse)
                || ! in_array($verse['kind'] ?? null, ['verse', 'chorus'], true)
                || ! is_string($verse['text'] ?? null)
                || trim($verse['text']) === ''
                || mb_strlen($verse['text']) > 5000) {
                return response()->json([
                    'message' => 'Gemini returned an invalid verse list. Please try again.',
                ], 502);
            }

            $normalizedVerses[] = [
                'kind' => $verse['kind'],
                'text' => trim($verse['text']),
            ];
        }

        return response()->json([
            'title' => trim($title),
            'verses' => $normalizedVerses,
        ]);
    }

    public function practice(Hymn $hymn): View
    {
        $hymn->load(['verses', 'sheetPages']);

        $practicePartUrls = collect($hymn->practice_parts ?? [])
            ->map(fn (string $path) => Storage::disk('public')->url($path))
            ->all();

        $musicXmlUrl = $hymn->musicxml_path
            ? Storage::disk('public')->url($hymn->musicxml_path)
            : null;
        $practiceLineTimings = $hymn->practice_line_timings ?? [];
        $practiceLines = [];
        $verseNumber = 0;

        foreach ($hymn->verses as $verse) {
            $section = $verse->isChorus() ? 'Chorus' : 'Verse '.(++$verseNumber);
            foreach ($verse->lines() as $lineIndex => $text) {
                $practiceLines[] = [
                    'verse_id' => $verse->id,
                    'line_index' => $lineIndex,
                    'section' => $section,
                    'text' => $text,
                ];
            }
        }

        $timingTrackLabels = [
            's' => 'Soprano',
            'a' => 'Alto',
            't' => 'Tenor',
            'b' => 'Bass',
            'all' => 'All parts together',
        ];

        $timingTracks = collect($practicePartUrls)
            ->mapWithKeys(fn (string $url, string $key) => [$key => [
                'label' => $timingTrackLabels[$key],
                'url' => $url,
            ]])
            ->all();

        return view('admin.hymns.practice', compact(
            'hymn',
            'practicePartUrls',
            'musicXmlUrl',
            'practiceLineTimings',
            'practiceLines',
            'timingTracks'
        ));
    }

    public function destroy(Hymn $hymn): RedirectResponse
    {
        // Soft delete: phones learn about it on their next sync and remove it.
        $hymn->delete();

        return redirect()->route('admin.hymns.index')
            ->with('status', "Hymn {$hymn->number} deleted.");
    }

    private function rules(?Hymn $existing): array
    {
        return [
            'number' => [
                'required', 'integer', 'min:1', 'max:9999',
                Rule::unique('hymns', 'number')
                    ->ignore($existing?->id)
                    ->whereNull('deleted_at'),
            ],
            'title' => ['required', 'string', 'max:255'],
            'english_title' => ['nullable', 'string', 'max:255'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'new_topic' => ['nullable', 'string', 'max:100'],
            'audio_url' => ['nullable', 'url:http,https', 'max:2048'],
            'audio_file' => ['nullable', 'file', 'mimes:mp3,m4a', 'extensions:mp3,m4a', 'max:6144'],
            'status' => ['required', Rule::in([Hymn::DRAFT, Hymn::PUBLISHED])],
            'verses' => ['array'],
            'verses.*.kind' => ['required', Rule::in(['verse', 'chorus'])],
            'verses.*.text' => ['nullable', 'string', 'max:5000'],
            'sheet_pages' => ['array'],
            'sheet_pages.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'extensions:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'remove_pages' => ['array'],
            'remove_pages.*' => ['integer'],
            'page_order' => ['array'],
            'page_order.*' => ['integer', 'min:1', 'max:999'],
        ];
    }

    private function save(Request $request, Hymn $hymn): Hymn
    {
        $data = $request->validate($this->rules($hymn->exists ? $hymn : null), [
            'number.unique' => 'Another hymn already has this number.',
            'audio_url.url' => 'Enter a full link starting with https://',
            'audio_file.max' => 'The audio file must be 6 MB or smaller.',
            'audio_file.uploaded' => 'The audio upload failed. Check that the file is 6 MB or smaller, then try again.',
            'sheet_pages.*.max' => 'Each sheet-music page must be 5 MB or smaller.',
        ]);

        DB::transaction(function () use ($request, $data, $hymn) {
            $topicId = $data['topic_id'] ?? null;
            if (filled($data['new_topic'] ?? null)) {
                $topicId = Topic::firstOrCreate(['name' => trim($data['new_topic'])])->id;
            }

            $wasPublished = $hymn->exists && $hymn->isPublished();
            $oldAudioUrl = $hymn->audio_url;
            $audioUrl = filled($data['audio_url'] ?? null) ? trim($data['audio_url']) : null;
            $uploadedAudio = $request->file('audio_file');
            if ($uploadedAudio) {
                $path = $uploadedAudio->store("audio/hymn-{$data['number']}", 'public');
                $audioUrl = Storage::disk('public')->url($path);
            }

            $hymn->fill([
                'number' => $data['number'],
                'title' => trim($data['title']),
                'english_title' => filled($data['english_title'] ?? null) ? trim($data['english_title']) : null,
                'topic_id' => $topicId,
                'audio_url' => $audioUrl,
                'status' => $data['status'],
            ]);
            if ($hymn->status === Hymn::PUBLISHED && ! $wasPublished) {
                $hymn->published_at = now();
            }
            $this->audioChanged = $hymn->isDirty('audio_url');
            $hymn->save();

            if ($uploadedAudio && $oldAudioUrl !== $hymn->audio_url) {
                $this->deleteUploadedAudio($oldAudioUrl);
            }

            // Words are recreated, so previously recorded line timing is no longer valid.
            $hymn->practice_line_timings = null;
            // Words: replace all blocks with what the form sent, in order.
            $hymn->verses()->delete();
            $position = 0;
            foreach ($data['verses'] ?? [] as $block) {
                $text = trim((string) ($block['text'] ?? ''));
                if ($text === '') {
                    continue;
                }
                $hymn->verses()->create([
                    'position' => ++$position,
                    'kind' => $block['kind'],
                    'text' => $text,
                ]);
            }

            // Sheet music: remove, reorder, then add new uploads at the end.
            $pages = SheetPage::where('hymn_id', $hymn->id);
            foreach ((clone $pages)->whereIn('id', $data['remove_pages'] ?? [])->get() as $page) {
                Storage::disk('public')->delete($page->path);
                $page->delete();
            }
            foreach ($data['page_order'] ?? [] as $id => $order) {
                (clone $pages)->whereKey($id)->update(['page' => (int) $order]);
            }
            $next = (int) (clone $pages)->max('page');
            foreach ($request->file('sheet_pages', []) as $file) {
                $path = $file->store("sheet-music/hymn-{$hymn->id}", 'public');
                $hymn->sheetPages()->create(['page' => ++$next, 'path' => $path]);
            }
            $n = 0;
            foreach ((clone $pages)->orderBy('page')->orderBy('id')->get() as $page) {
                $page->update(['page' => ++$n]);
            }

            // Make sure phones see the change on their next sync.
            $hymn->touch();
        });

        return $hymn;
    }

    private function afterSave(Hymn $hymn, string $message): RedirectResponse
    {
        $redirect = redirect()->route('admin.hymns.edit', $hymn)->with('status', $message);

        // Only check the link when it was added or changed (it can take a few seconds).
        if ($this->audioChanged
            && $hymn->audio_url
            && ! str_contains($hymn->audio_url, '/storage/')
            && ! $this->audioLinkWorks($hymn->audio_url)) {
            $redirect->with('warning',
                "Saved, but the audio link didn't look like an audio file. "
                .'Check that it goes straight to an MP3 or M4A file.');
        }

        return $redirect;
    }

    private function deleteUploadedAudio(?string $url): void
    {
        if (! $url) {
            return;
        }

        $marker = '/storage/';
        $position = strpos($url, $marker);
        if ($position === false) {
            return;
        }

        Storage::disk('public')->delete(substr($url, $position + strlen($marker)));
    }

    /** Best-effort check that a link answers with audio. */
    private function audioLinkWorks(string $url): bool
    {
        try {
            $response = Http::timeout(8)->head($url);
            if (! $response->successful()) {
                $response = Http::timeout(8)->withHeaders(['Range' => 'bytes=0-1'])->get($url);
            }
            $type = strtolower((string) $response->header('Content-Type'));

            return $response->successful()
                && (str_starts_with($type, 'audio/') || str_starts_with($type, 'application/octet-stream'));
        } catch (\Throwable) {
            return false;
        }
    }
}
