<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ward practice{{ $hymn ? " · hymn {$hymn->number}" : '' }} · Kiribati LDS Hymns</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    @if ($hymn && $musicXmlUrl)
        @vite('resources/js/practice.js')
    @endif
</head>
<body class="practice-page">
<header class="practice-top">
    <span class="brand practice-brand" style="padding: 0">
        <span class="brand-mark" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#001E2E" stroke-width="2" stroke-linejoin="round"><path d="M2 5h6a4 4 0 014 4v11a3 3 0 00-3-3H2zM22 5h-6a4 4 0 00-4 4v11a3 3 0 013-3h7z"/></svg>
        </span>
        <span><strong>Ward practice</strong><span class="small muted">Kiribati LDS Hymns</span></span>
    </span>
    @if ($audioFileUrl)
        <audio class="practice-audio" controls preload="metadata" aria-label="Hymn recording" src="{{ $audioFileUrl }}">
            Your browser does not support audio playback.
        </audio>
    @endif
    @if ($hymns->isNotEmpty())
        <div class="practice-header-actions">
            <label class="field" style="flex-direction: row; align-items: center; gap: 8px">
                Hymn
                <select class="input" id="hymn-picker" style="height: 44px; width: auto; max-width: 70vw">
                    @foreach ($hymns as $h)
                        <option value="{{ route('practice', $h->number) }}" @selected($hymn && $h->id === $hymn->id)>{{ $h->number }} · {{ $h->title }}</option>
                    @endforeach
                </select>
            </label>
            @if ($musicXmlUrl)
                <button type="button" class="btn" id="projector">Projector view</button>
                <span id="projector-status" class="small muted" role="status" aria-live="polite"></span>
            @endif
        </div>
    @endif
</header>

@if (! $hymn)
    <main class="doc"><p class="empty">No published hymns yet.</p></main>
@elseif (! $musicXmlUrl)
    <main class="doc"><p class="empty">No notation has been uploaded for this hymn yet.</p></main>
@else
    <section class="card notation-card public-score" data-notation-card aria-labelledby="score-title">
        <h2 id="score-title" style="margin: 0">Music notes</h2>
        <div class="notation-controls">
            <button type="button" class="btn btn-sm" data-notation-play disabled>Play notes</button>
            <button type="button" class="btn btn-sm" data-notation-stop disabled>Stop</button>
            <label class="small">
                <input type="checkbox" data-notation-loop disabled>
                Loop playback
            </label>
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
        <div class="notation-options-row">
            <fieldset class="notation-voice-selection" data-notation-voice-selection hidden disabled>
                <legend>Voices to play</legend>
                @foreach (['s' => 'Soprano', 'a' => 'Alto', 't' => 'Tenor', 'b' => 'Bass'] as $key => $name)
                    <label>
                        <input type="checkbox" data-notation-voice="{{ $key }}" checked>
                        {{ $name }}
                    </label>
                @endforeach
                <span class="small muted" data-notation-voice-status role="status" aria-live="polite">All voices selected.</span>
            </fieldset>
            <div class="notation-display-group">
                <fieldset class="notation-display-options" data-notation-display-options disabled>
                    <legend>Notation labels</legend>
                    <label>
                        <input type="checkbox" data-notation-show-solfege checked>
                        Show sol-fa syllables
                    </label>
                    <label>
                        <input type="checkbox" data-notation-show-lyrics checked>
                        Show hymn wordings
                    </label>
                </fieldset>
                <p class="small muted">Movable-do syllables follow selected voices; Do follows the score key.</p>
            </div>
        </div>
        <p class="small muted" style="margin: 0">
            The active notes highlight as the score plays.
        </p>
        <p class="small muted" data-notation-status role="status" aria-live="polite">Loading notation…</p>
        <div class="notation-score" id="public-alpha-tab" data-alpha-tab data-score-url="{{ $musicXmlUrl }}"></div>
        <p class="small muted">Score rendering and playback by <a href="https://alphatab.net" target="_blank" rel="noopener">alphaTab</a>.</p>
    </section>
@endif

<script>
(function () {
    var picker = document.getElementById('hymn-picker');
    if (picker) {
        picker.addEventListener('change', function () {
            window.location = picker.value;
        });
    }

    var projector = document.getElementById('projector');
    projector?.addEventListener('click', function () {
        var panel = document.querySelector('[data-notation-card]');
        var status = document.getElementById('projector-status');
        if (!panel || !panel.requestFullscreen) {
            status.textContent = 'Full-screen projection is not available in this browser.';
            return;
        }

        status.textContent = '';
        panel.requestFullscreen().catch(function () {
            status.textContent = 'Could not open full-screen projection. Check browser permissions.';
        });
    });
})();
</script>
</body>
</html>
