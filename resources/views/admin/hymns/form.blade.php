@extends('layouts.admin')

@php
    $editing = $hymn->exists;
    // Verse blocks: old input after a failed save, else the saved verses, else one empty verse.
    $blocks = old('verses', $editing
        ? $hymn->verses->map(fn ($v) => ['kind' => $v->kind, 'text' => $v->text])->all()
        : [['kind' => 'verse', 'text' => '']]);
    if (empty($blocks)) {
        $blocks = [['kind' => 'verse', 'text' => '']];
    }
    $status = old('status', $hymn->status ?: 'draft');
@endphp

@section('title', $editing ? "Edit hymn {$hymn->number}" : 'Add hymn')

@section('content')
<form method="POST" enctype="multipart/form-data"
      action="{{ $editing ? route('admin.hymns.update', $hymn) : route('admin.hymns.store') }}"
      style="display: flex; flex-direction: column; gap: 24px">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="page-head">
        <div>
            <a class="small" href="{{ route('admin.hymns.index') }}" style="text-decoration: none">&larr; All hymns</a>
            <h1 style="margin-top: 8px">{{ $editing ? "Edit hymn {$hymn->number}" : 'Add hymn' }}</h1>
        </div>
        <div style="display: flex; gap: 12px">
            <button type="submit" name="status" value="draft" class="btn">Save draft</button>
            <button type="submit" name="status" value="published" class="btn btn-primary">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>
                Publish
            </button>
        </div>
    </div>

    @if ($editing)
        @include('admin.hymns._tabs', ['active' => 'details'])
    @endif

    <div class="cols">
        <section class="col-main" aria-label="Hymn details">
            <div class="card grid-2">
                <h2 class="span-2">Details</h2>
                <label class="field">
                    Hymn number
                    <input class="input" type="number" name="number" min="1" value="{{ old('number', $hymn->number) }}" required>
                    @error('number') <span class="error-text">{{ $message }}</span> @enderror
                </label>
                <label class="field">
                    Topic
                    <select class="input" name="topic_id">
                        <option value="">Other / none</option>
                        @foreach ($topics as $topic)
                            <option value="{{ $topic->id }}" @selected((string) old('topic_id', $hymn->topic_id) === (string) $topic->id)>{{ $topic->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field span-2">
                    …or add a new topic
                    <input class="input" type="text" name="new_topic" value="{{ old('new_topic') }}" placeholder="Leave blank to use the topic above">
                    @error('new_topic') <span class="error-text">{{ $message }}</span> @enderror
                </label>
                <label class="field span-2">
                    Title (Kiribati)
                    <input class="input" type="text" name="title" value="{{ old('title', $hymn->title) }}" required>
                    @error('title') <span class="error-text">{{ $message }}</span> @enderror
                </label>
                <label class="field span-2">
                    English title (optional)
                    <input class="input" type="text" name="english_title" value="{{ old('english_title', $hymn->english_title) }}">
                </label>
            </div>

            <div class="card" style="display: flex; flex-direction: column; gap: 14px">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px">
                    <h2 style="margin: 0">Words</h2>
                    <div style="display: flex; gap: 8px">
                        <button type="button" class="btn btn-sm" data-add="verse">+ Verse</button>
                        <button type="button" class="btn btn-sm" data-add="chorus">+ Chorus</button>
                    </div>
                </div>
                <p class="hint" style="margin: 0">One line of the hymn per row. Verses are numbered automatically. Empty blocks are skipped.</p>
                @error('verses.*.text') <span class="error-text">{{ $message }}</span> @enderror

                <div id="blocks" style="display: flex; flex-direction: column; gap: 12px">
                    @foreach ($blocks as $i => $block)
                        <div class="block {{ $block['kind'] === 'chorus' ? 'chorus' : '' }}" data-block>
                            <div class="block-head">
                                <span class="block-label" data-label></span>
                                <input type="hidden" name="verses[{{ $i }}][kind]" value="{{ $block['kind'] }}" data-kind>
                                <button type="button" class="icon-btn" data-move="-1" aria-label="Move up">&uarr;</button>
                                <button type="button" class="icon-btn" data-move="1" aria-label="Move down">&darr;</button>
                                <button type="button" class="icon-btn" data-remove aria-label="Remove">&times;</button>
                            </div>
                            <textarea class="input" rows="4" name="verses[{{ $i }}][text]" aria-label="Words">{{ $block['text'] }}</textarea>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <aside class="col-side">
            <div class="card" style="display: flex; flex-direction: column; gap: 12px">
                <h2 style="margin: 0">Audio</h2>
                <label class="field">
                    Audio link (URL)
                    <input class="input" type="url" name="audio_url" id="audio-url" value="{{ old('audio_url', $hymn->audio_url) }}" placeholder="https://example.com/hymns/004.mp3">
                    <span class="hint">A direct link to an MP3 or M4A file. The app downloads it the first time someone plays this hymn, then keeps it on the phone.</span>
                    @error('audio_url') <span class="error-text">{{ $message }}</span> @enderror
                </label>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap">
                    <button type="button" class="btn btn-sm" id="test-audio">&#9654; Test link</button>
                    <span id="audio-status" class="small" role="status"></span>
                </div>
                <audio id="audio-player" controls preload="none" style="width: 100%; display: none"></audio>
                <div style="border-top: 1px solid var(--line); padding-top: 12px">
                    <label class="field">
                        Upload MP3 or M4A
                        <input class="input" type="file" name="audio_file" id="audio-file" accept=".mp3,.m4a,audio/mpeg,audio/mp4">
                        <span class="hint">Use this if no audio link is available. An uploaded file replaces the audio link. Maximum 6 MB.</span>
                        @error('audio_file') <span class="error-text">{{ $message }}</span> @enderror
                    </label>
                </div>
            </div>

            <div class="card" style="display: flex; flex-direction: column; gap: 12px">
                <h2 style="margin: 0">Sheet music</h2>
                @if ($editing && $hymn->sheetPages->isNotEmpty())
                    <div class="pages">
                        @foreach ($hymn->sheetPages as $page)
                            <div class="page-thumb">
                                <a href="{{ $page->url() }}" target="_blank" rel="noopener">
                                    @if ($page->isPdf())
                                        <span class="pill" style="display: inline-block; padding: 18px 12px">PDF document</span>
                                    @else
                                        <img src="{{ $page->url() }}" alt="Page {{ $page->page }}">
                                    @endif
                                </a>
                                <label>Order <input type="number" min="1" name="page_order[{{ $page->id }}]" value="{{ $page->page }}"></label>
                                <label><input type="checkbox" name="remove_pages[]" value="{{ $page->id }}"> Remove</label>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="hint" style="margin: 0">No pages yet.</p>
                @endif
                <label class="field">
                    Add pages
                    <input type="file" name="sheet_pages[]" accept="image/png,image/jpeg,image/webp,application/pdf,.pdf" multiple>
                    <span class="hint">PNG, JPG, WebP or PDF, up to 5 MB each. About 1,200 pixels wide works well for images. New pages go at the end.</span>
                    @error('sheet_pages.*') <span class="error-text">{{ $message }}</span> @enderror
                </label>
                <div style="display: flex; flex-direction: column; gap: 8px; border-top: 1px solid var(--line); padding-top: 12px">
                    <button type="button" class="btn btn-sm" id="generate-verses">Generate title and verses from selected sheet</button>
                    <span class="hint">Gemini will transcribe the first selected file. Review and edit the verses before saving. The sheet is sent to Google for processing; API usage may incur charges.</span>
                    <div id="generated-title-suggestion" style="display: none; align-items: center; gap: 8px; flex-wrap: wrap">
                        <span>Detected title: <strong id="generated-title"></strong></span>
                        <button type="button" class="btn btn-sm" id="use-generated-title">Use detected title</button>
                    </div>
                    <span id="generate-status" class="small" role="status" aria-live="polite"></span>
                </div>
            </div>

            <div class="card" style="display: flex; flex-direction: column; gap: 8px">
                <h2 style="margin: 0">Visibility</h2>
                <p class="small" style="margin: 0">
                    Now:
                    <span class="pill {{ $status === 'published' ? 'pill-published' : 'pill-draft' }}">{{ $status === 'published' ? 'Published' : 'Draft' }}</span>
                </p>
                <p class="hint" style="margin: 0"><strong>Save draft</strong> keeps it hidden from the app. <strong>Publish</strong> sends it to phones on their next sync.</p>
            </div>
        </aside>
    </div>
</form>

@if ($editing)
    <form method="POST" action="{{ route('admin.hymns.destroy', $hymn) }}"
          onsubmit="return confirm('Delete hymn {{ $hymn->number }}? It will also disappear from phones.');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-sm btn-text btn-danger">Delete this hymn</button>
    </form>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var list = document.getElementById('blocks');

    // Renumber labels and field names so the order on screen is the order saved.
    function refresh() {
        var verseNo = 0;
        list.querySelectorAll('[data-block]').forEach(function (block, i) {
            var kind = block.querySelector('[data-kind]');
            var chorus = kind.value === 'chorus';
            if (!chorus) verseNo++;
            block.classList.toggle('chorus', chorus);
            block.querySelector('[data-label]').textContent = chorus ? 'Chorus' : 'Verse ' + verseNo;
            kind.name = 'verses[' + i + '][kind]';
            block.querySelector('textarea').name = 'verses[' + i + '][text]';
        });
    }

    function addBlock(kind) {
        var template = list.querySelector('[data-block]');
        var block = template.cloneNode(true);
        block.querySelector('[data-kind]').value = kind;
        block.querySelector('textarea').value = '';
        list.appendChild(block);
        refresh();
        block.querySelector('textarea').focus();
    }

    document.querySelectorAll('[data-add]').forEach(function (btn) {
        btn.addEventListener('click', function () { addBlock(btn.getAttribute('data-add')); });
    });

    list.addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        var block = btn.closest('[data-block]');
        if (btn.hasAttribute('data-remove')) {
            if (list.querySelectorAll('[data-block]').length > 1) {
                block.remove();
            } else {
                block.querySelector('textarea').value = '';
            }
        } else if (btn.hasAttribute('data-move')) {
            var up = btn.getAttribute('data-move') === '-1';
            var sibling = up ? block.previousElementSibling : block.nextElementSibling;
            if (sibling) list.insertBefore(block, up ? sibling : sibling.nextElementSibling);
        }
        refresh();
    });

    refresh();

    // "Test link": try to play the audio link in this browser.
    var urlInput = document.getElementById('audio-url');
    var player = document.getElementById('audio-player');
    var status = document.getElementById('audio-status');
    document.getElementById('test-audio').addEventListener('click', function () {
        var url = urlInput.value.trim();
        if (!url) { status.textContent = 'Enter a link first.'; status.style.color = '#BA1A1A'; return; }
        status.textContent = 'Checking…'; status.style.color = '';
        player.style.display = 'block';
        player.src = url;
        player.play().then(function () {
            status.textContent = '✓ Link works · plays audio'; status.style.color = '#1B6B3A';
        }).catch(function () {
            status.textContent = "Couldn't play this link. It must go straight to an MP3 or M4A file.";
            status.style.color = '#BA1A1A';
        });
    });

    var generateButton = document.getElementById('generate-verses');
    var sheetInput = document.querySelector('input[name="sheet_pages[]"]');
    var generateStatus = document.getElementById('generate-status');
    var titleInput = document.querySelector('input[name="title"]');
    var titleSuggestion = document.getElementById('generated-title-suggestion');
    var generatedTitle = document.getElementById('generated-title');
    document.getElementById('use-generated-title').addEventListener('click', function () {
        titleInput.value = generatedTitle.textContent;
        titleInput.focus();
    });

    generateButton.addEventListener('click', async function () {
        var file = sheetInput.files[0];
        if (!file) {
            generateStatus.textContent = 'Choose a PDF or sheet image first.';
            return;
        }

        var hasWords = Array.from(list.querySelectorAll('textarea')).some(function (textarea) {
            return textarea.value.trim() !== '';
        });
        if (hasWords && !window.confirm('Replace the current verse text with generated text? You can review it before saving.')) {
            return;
        }

        var formData = new FormData();
        formData.append('sheet', file);
        formData.append('_token', document.querySelector('input[name="_token"]').value);
        generateButton.disabled = true;
        generateStatus.textContent = 'Reading sheet music…';
        titleSuggestion.style.display = 'none';
        generatedTitle.textContent = '';

        try {
            var response = await fetch('{{ route('admin.hymns.generate-verses') }}', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData
            });
            var result = await response.json();
            if (!response.ok) {
                throw new Error(result.errors && result.errors.sheet ? result.errors.sheet[0] : result.message);
            }
            if (!Array.isArray(result.verses) || result.verses.length === 0) {
                throw new Error('No verses were returned. Try a clearer sheet.');
            }

            var templateBlock = list.querySelector('[data-block]').cloneNode(true);
            list.replaceChildren();
            result.verses.forEach(function (verse) {
                var block = templateBlock.cloneNode(true);
                block.querySelector('[data-kind]').value = verse.kind;
                block.querySelector('textarea').value = verse.text;
                list.appendChild(block);
            });
            refresh();
            if (result.title.trim() !== '') {
                generatedTitle.textContent = result.title;
                titleSuggestion.style.display = 'flex';
                if (!titleInput.value.trim()) {
                    titleInput.value = result.title;
                    generateStatus.textContent = 'Title and verses detected. Review them before saving.';
                } else {
                    generateStatus.textContent = 'Verses generated. Review the detected title and use it if appropriate.';
                }
            } else {
                generateStatus.textContent = 'Verses generated, but no clear title was found. Review the text before saving.';
            }
        } catch (error) {
            generateStatus.textContent = error.message || 'Could not generate verses. Try again.';
        } finally {
            generateButton.disabled = false;
        }
    });
})();
</script>
@endpush
