@extends('layouts.admin')

@section('title', "Practice parts · hymn {$hymn->number}")

@section('content')
    @php
        $parts = [
            ['s', 'S', 'Soprano'],
            ['a', 'A', 'Alto'],
            ['t', 'T', 'Tenor'],
            ['b', 'B', 'Bass'],
            ['all', 'All', 'All parts together (optional)'],
        ];
        $requiredPartsReady = collect(['s', 'a', 't', 'b'])
            ->every(fn ($part) => filled($practicePartUrls[$part] ?? null));
        $preferredTimingTrack = array_key_exists('all', $timingTracks)
            ? 'all'
            : array_key_first($timingTracks);
        $savedTimingCount = array_sum(array_map('count', $practiceLineTimings));
    @endphp

    <div class="page-head">
        <div>
            <a class="small" href="{{ route('admin.hymns.index') }}" style="text-decoration: none">&larr; All hymns</a>
            <h1 style="margin-top: 8px">Edit hymn {{ $hymn->number }}</h1>
        </div>
        <a class="btn" href="{{ route('practice', $hymn->number) }}" target="_blank" rel="noopener">Open ward practice page &nearr;</a>
    </div>

    @include('admin.hymns._tabs', ['active' => 'practice'])

    <div class="cols">
        <section class="col-main card" aria-labelledby="parts-title" style="display: flex; flex-direction: column; gap: 14px">
            <div>
                <h2 id="parts-title" style="margin: 0">Voice parts</h2>
                <p class="small muted" style="margin: 6px 0 0">Upload one recording for each part. Singers can listen to individual parts or combine them in practice mode.</p>
            </div>

            @foreach ($parts as [$key, $short, $name])
                @php($audioUrl = $practicePartUrls[$key] ?? null)
                <div class="part-row">
                    <span class="part-badge">{{ $short }}</span>
                    <span style="flex: 1 1 200px; min-width: 0">
                        <span style="display: block; font-weight: 500">{{ $name }}</span>
                        @if ($audioUrl)
                            <audio controls preload="none" style="display: block; width: min(100%, 300px); margin-top: 8px" aria-label="Preview {{ $name }} recording">
                                <source src="{{ $audioUrl }}" type="{{ str_ends_with(strtolower($audioUrl), '.m4a') ? 'audio/mp4' : 'audio/mpeg' }}">
                            </audio>
                        @else
                            <span class="small muted">{{ $key === 'all' ? 'Not uploaded (optional)' : 'Not uploaded yet' }}</span>
                        @endif
                    </span>
                    <form method="POST" action="{{ route('admin.hymns.practice-parts.store', [$hymn, $key]) }}" enctype="multipart/form-data" style="display: flex; flex-wrap: wrap; align-items: end; gap: 8px">
                        @csrf
                        <label class="small">
                            {{ $audioUrl ? 'Replace recording' : 'MP3 or M4A' }}
                            <input class="input" type="file" name="audio_file_{{ $key }}" accept=".mp3,.m4a,audio/mpeg,audio/mp4" required>
                        </label>
                        <button type="submit" class="btn btn-sm">{{ $audioUrl ? 'Replace' : 'Upload' }}</button>
                        @error('audio_file_'.$key)
                            <span class="small" style="flex-basis: 100%; color: var(--error)">{{ $message }}</span>
                        @enderror
                    </form>
                    @if ($audioUrl)
                        <form method="POST" action="{{ route('admin.hymns.practice-parts.destroy', [$hymn, $key]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm" aria-label="Remove {{ $name }} recording">Remove</button>
                        </form>
                    @endif
                </div>
            @endforeach

            <p class="small muted" style="margin: 0">MP3 or M4A, up to 6 MB each. Record every part at the same speed, starting at the same moment, so they can play together. Piano or voice both work.</p>
        </section>

        <aside class="col-side">
            <section class="card" style="display: flex; flex-direction: column; gap: 12px">
                <h2 style="margin: 0">Music notation</h2>
                <p class="small muted" style="margin: 0">Upload MusicXML or create an editable score from an uploaded sheet. Generated notes must be reviewed before saving.</p>

                @if ($musicXmlUrl)
                    <div class="notation-card" data-notation-card>
                        <div class="notation-controls">
                            <button type="button" class="btn btn-sm" data-notation-play disabled>Play notes</button>
                            <button type="button" class="btn btn-sm" data-notation-stop disabled>Stop</button>
                            <label class="small">Tempo
                                <input type="range" min="50" max="125" step="5" value="100" data-notation-tempo disabled>
                                <span data-notation-tempo-value>100%</span>
                            </label>
                            <label class="small">Notation size
                                <input type="range" min="75" max="350" step="5" value="100" data-notation-zoom aria-label="Notation size" disabled>
                                <span data-notation-zoom-value>100%</span>
                            </label>
                            <progress max="1" value="0" data-notation-progress aria-label="Notation playback progress"></progress>
                        </div>
                        <p class="small muted" data-notation-status role="status" aria-live="polite">Loading saved notation…</p>
                        <div class="notation-score" id="saved-alpha-tab" data-alpha-tab data-score-url="{{ $musicXmlUrl }}"></div>
                        <p class="small muted">Score rendering and playback by <a href="https://alphatab.net" target="_blank" rel="noopener">alphaTab</a>.</p>
                        <form method="POST" action="{{ route('admin.hymns.musicxml.destroy', $hymn) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm">Remove MusicXML</button>
                        </form>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.hymns.musicxml.upload', $hymn) }}" enctype="multipart/form-data" style="display: flex; flex-wrap: wrap; align-items: end; gap: 8px">
                    @csrf
                    <label class="small">MusicXML file (.xml or .musicxml, max 5 MB)
                        <input class="input" type="file" name="musicxml_file" accept=".xml,.musicxml,application/xml,text/xml" required>
                    </label>
                    <button type="submit" class="btn btn-sm">Upload notation</button>
                    @error('musicxml_file')
                        <span class="small" style="flex-basis: 100%; color: var(--error)">{{ $message }}</span>
                    @enderror
                </form>

                <form id="generate-musicxml-form" method="POST" action="{{ route('admin.hymns.musicxml.generate', $hymn) }}" style="display: flex; flex-wrap: wrap; align-items: end; gap: 8px">
                    @csrf
                    <label class="small">Sheet to transcribe
                        <select class="input" name="sheet_page" required @disabled($hymn->sheetPages->isEmpty())>
                            @foreach ($hymn->sheetPages as $sheetPage)
                                <option value="{{ $sheetPage->id }}">Page {{ $sheetPage->page }} · {{ $sheetPage->isPdf() ? 'PDF' : 'image' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-sm" @disabled($hymn->sheetPages->isEmpty())>Generate notation with Gemini</button>
                </form>
                @if ($hymn->sheetPages->isEmpty())
                    <p class="small muted" style="margin: 0">Upload a PDF or sheet image on the Words &amp; details tab to generate notation.</p>
                @endif
                <p id="musicxml-generation-status" class="small muted" role="status" aria-live="polite"></p>

                <div id="generated-musicxml-preview" class="notation-card" data-notation-card hidden>
                    <h3 style="margin: 0">Review generated score</h3>
                    <div class="notation-controls">
                        <button type="button" class="btn btn-sm" data-notation-play disabled>Play notes</button>
                        <button type="button" class="btn btn-sm" data-notation-stop disabled>Stop</button>
                        <label class="small">Tempo
                            <input type="range" min="50" max="125" step="5" value="100" data-notation-tempo disabled>
                            <span data-notation-tempo-value>100%</span>
                        </label>
                        <label class="small">Notation size
                            <input type="range" min="75" max="350" step="5" value="100" data-notation-zoom aria-label="Notation size" disabled>
                            <span data-notation-zoom-value>100%</span>
                        </label>
                        <progress max="1" value="0" data-notation-progress aria-label="Notation playback progress"></progress>
                    </div>
                    <p class="small muted" data-notation-status role="status" aria-live="polite"></p>
                    <div class="notation-score" id="generated-alpha-tab" data-alpha-tab></div>
                    <p class="small muted">Score rendering and playback by <a href="https://alphatab.net" target="_blank" rel="noopener">alphaTab</a>.</p>
                    <form method="POST" action="{{ route('admin.hymns.musicxml.save', $hymn) }}">
                        @csrf
                        <textarea id="generated-musicxml" name="musicxml" hidden></textarea>
                        <button type="submit" class="btn btn-sm" data-save-generated-notation disabled>Save reviewed notation</button>
                    </form>
                </div>
                @error('musicxml')
                    <span class="small" style="color: var(--error)">{{ $message }}</span>
                @enderror
            </section>

            <section class="card" style="display: flex; flex-direction: column; gap: 12px">
                <h2 style="margin: 0">Link lyrics to the recording</h2>
                <p class="small muted" style="margin: 0">Play a recording and tap when each lyric line begins. Timings are cleared if the lyrics or recordings change.</p>

                @if ($practiceLineTimings)
                    <p class="small" style="margin: 0">Saved timings: {{ $savedTimingCount }} of {{ count($practiceLines) }} lines.</p>
                    <form method="POST" action="{{ route('admin.hymns.practice-timings.destroy', $hymn) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm">Remove saved timings</button>
                    </form>
                @else
                    <p class="small muted" style="margin: 0">No line timings saved.</p>
                @endif

                @if (count($practiceLines) > 0 && count($timingTracks) > 0)
                    <form id="practice-timing-form" method="POST" action="{{ route('admin.hymns.practice-timings.store', $hymn) }}" style="display: flex; flex-direction: column; gap: 10px">
                        @csrf
                        <label class="small">Recording
                            <select class="input" id="timing-track">
                                @foreach ($timingTracks as $key => $track)
                                    <option value="{{ $track['url'] }}" @selected($key === $preferredTimingTrack)>{{ $track['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <audio id="timing-audio" controls preload="metadata" style="width: 100%"></audio>
                        <p id="timing-current-line" class="small" aria-live="polite"></p>
                        <div class="practice-timing-actions">
                            <button type="button" class="btn btn-sm" id="mark-line" disabled>Mark line 1 start</button>
                            <button type="button" class="btn btn-sm" id="reset-line-timings">Start over</button>
                            <button type="submit" class="btn btn-sm" id="save-line-timings" disabled>Save line timings</button>
                        </div>
                        <div id="timing-inputs" hidden></div>
                        <p id="timing-recorder-status" class="small muted" role="status" aria-live="polite"></p>
                    </form>
                @elseif (count($practiceLines) === 0)
                    <p class="small muted" style="margin: 0">Add lyric lines on the Words &amp; details tab before setting timings.</p>
                @else
                    <p class="small muted" style="margin: 0">Upload a practice recording before setting lyric timings.</p>
                @endif
                @error('timings')
                    <span class="small" style="color: var(--error)">{{ $message }}</span>
                @enderror
            </section>

            <section class="card" style="display: flex; flex-direction: column; gap: 8px">
                <h2 style="margin: 0">Practice availability</h2>
                <p style="margin: 0">
                    <span class="pill {{ $requiredPartsReady ? 'pill-published' : 'pill-draft' }}">
                        {{ $requiredPartsReady ? 'Ready for practice' : 'Not ready yet' }}
                    </span>
                </p>
                <p class="small muted" style="margin: 0">{{ $requiredPartsReady ? 'All four voice parts are uploaded.' : 'Upload all four voice parts to turn on practice for this hymn.' }}</p>
                <a class="btn btn-sm" href="{{ route('practice', $hymn->number) }}" target="_blank" rel="noopener">Test in ward practice page</a>
            </section>
        </aside>
    </div>

    @push('scripts')
        <script>window.practiceTimingLines = @json($practiceLines);</script>
        @vite('resources/js/practice.js')
    @endpush
@endsection
