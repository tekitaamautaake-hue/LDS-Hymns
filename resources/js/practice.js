const notationPlayers = new WeakMap();
const solfegeEntriesByScore = new WeakMap();

const satbVoiceRoles = [
    { key: 's', label: 'Soprano', staffIndex: 0, voiceIndex: 0 },
    { key: 'a', label: 'Alto', staffIndex: 0, voiceIndex: 1 },
    { key: 't', label: 'Tenor', staffIndex: 1, voiceIndex: 0 },
    { key: 'b', label: 'Bass', staffIndex: 1, voiceIndex: 1 },
];

const majorSolfegeSharps = ['Do', 'Di', 'Re', 'Ri', 'Mi', 'Fa', 'Fi', 'Sol', 'Si', 'La', 'Li', 'Ti'];
const majorSolfegeFlats = ['Do', 'Ra', 'Re', 'Me', 'Mi', 'Fa', 'Se', 'Sol', 'Le', 'La', 'Te', 'Ti'];
const minorSolfegeSharps = ['La', 'Li', 'Ti', 'Do', 'Di', 'Re', 'Ri', 'Mi', 'Fa', 'Fi', 'Sol', 'Si'];
const minorSolfegeFlats = ['La', 'Te', 'Ti', 'Do', 'Ra', 'Re', 'Me', 'Mi', 'Fa', 'Se', 'Sol', 'Le'];

function getSolfegeSyllable(note, bar, alphaTab) {
    if (note.isPercussion || !Number.isFinite(note.tone)) {
        return null;
    }

    const keySignature = Number.isFinite(bar.keySignature) ? bar.keySignature : 0;
    const isMinor = bar.keySignatureType === alphaTab.model.KeySignatureType.Minor;
    const majorTonic = ((keySignature * 7) % 12 + 12) % 12;
    const tonic = (majorTonic - (isMinor ? 3 : 0) + 12) % 12;
    const pitchClass = ((Math.round(note.tone) % 12) + 12) % 12;
    const interval = (pitchClass - tonic + 12) % 12;
    const usesFlats = keySignature < 0;
    const syllables = isMinor
        ? (usesFlats ? minorSolfegeFlats : minorSolfegeSharps)
        : (usesFlats ? majorSolfegeFlats : majorSolfegeSharps);

    return syllables[interval];
}

function getMovableDoLyrics(score, alphaTab) {
    if (solfegeEntriesByScore.has(score)) {
        return solfegeEntriesByScore.get(score);
    }

    const entries = [];
    score.tracks.forEach((track) => {
        track.staves.forEach((staff, staffIndex) => {
            const existingLyricLines = staff.bars.reduce((lineCount, bar) => (
                Math.max(lineCount, ...bar.voices.flatMap((voice) => (
                    voice.beats.map((beat) => beat.lyrics?.length ?? 0)
                )))
            ), 0);

            staff.bars.forEach((bar) => {
                bar.voices.forEach((voice) => {
                    voice.beats.forEach((beat) => {
                        const syllables = beat.notes
                            .map((note) => getSolfegeSyllable(note, bar, alphaTab))
                            .filter(Boolean);
                        entries.push({
                            beat,
                            originalLyrics: beat.lyrics ? [...beat.lyrics] : null,
                            existingLyricLines,
                            staffIndex,
                            voiceIndex: voice.index,
                            solfege: syllables.length > 0 ? syllables.join(' / ') : null,
                        });
                    });
                });
            });
        });
    });

    solfegeEntriesByScore.set(score, entries);

    return entries;
}

function setNotationLabelVisibility(entries, showSolfege, showHymnLyrics, selectedVoiceKeys = null) {
    const solfegeOffsetsByStaff = new Map();
    if (selectedVoiceKeys !== null) {
        satbVoiceRoles.forEach((role) => {
            if (!selectedVoiceKeys.has(role.key)) {
                return;
            }

            if (!solfegeOffsetsByStaff.has(role.staffIndex)) {
                solfegeOffsetsByStaff.set(role.staffIndex, new Map());
            }
            const voiceOffsets = solfegeOffsetsByStaff.get(role.staffIndex);
            voiceOffsets.set(role.voiceIndex, voiceOffsets.size);
        });
    }

    entries.forEach(({ beat, originalLyrics, existingLyricLines, staffIndex, voiceIndex, solfege }) => {
        const lyrics = showHymnLyrics && originalLyrics ? [...originalLyrics] : [];
        const voiceOffset = selectedVoiceKeys === null
            ? voiceIndex
            : solfegeOffsetsByStaff.get(staffIndex)?.get(voiceIndex);
        if (showSolfege && solfege && voiceOffset !== undefined) {
            const lyricLineIndex = (showHymnLyrics ? existingLyricLines : 0) + voiceOffset;
            while (lyrics.length <= lyricLineIndex) {
                lyrics.push('');
            }
            lyrics[lyricLineIndex] = solfege;
        }

        beat.lyrics = lyrics.length > 0 ? lyrics : null;
    });
}

function findSatbVoiceRoles(score) {
    if (score.tracks.length !== 1) {
        return null;
    }

    const track = score.tracks[0];
    if ((track.shortName ?? '').trim().toUpperCase() !== 'SATB' || track.staves.length !== 2) {
        return null;
    }

    const hasVoice = (staff, voiceIndex) => staff.bars.some((bar) => (
        bar.voices.some((voice) => (
            voice.index === voiceIndex
            && voice.beats.some((beat) => beat.notes.length > 0)
        ))
    ));
    const hasUnexpectedVoices = track.staves.some((staff) => (
        staff.bars.some((bar) => bar.voices.some((voice) => (
            voice.beats.some((beat) => beat.notes.length > 0)
            && ![0, 1].includes(voice.index)
        )))
    ));

    if (hasUnexpectedVoices || !satbVoiceRoles.every((role) => hasVoice(track.staves[role.staffIndex], role.voiceIndex))) {
        return null;
    }

    return satbVoiceRoles;
}

async function createNotationPlayer(container) {
    if (notationPlayers.has(container)) {
        return notationPlayers.get(container);
    }

    const alphaTab = await import('@coderline/alphatab');
    const card = container.closest('[data-notation-card]');
    const status = card?.querySelector('[data-notation-status]');
    const playButton = card?.querySelector('[data-notation-play]');
    const stopButton = card?.querySelector('[data-notation-stop]');
    const loopInput = card?.querySelector('[data-notation-loop]');
    const tempoInput = card?.querySelector('[data-notation-tempo]');
    const tempoValue = card?.querySelector('[data-notation-tempo-value]');
    const zoomInput = card?.querySelector('[data-notation-zoom]');
    const zoomValue = card?.querySelector('[data-notation-zoom-value]');
    const progress = card?.querySelector('[data-notation-progress]');
    const voiceFieldset = card?.querySelector('[data-notation-voice-selection]');
    const voiceStatus = card?.querySelector('[data-notation-voice-status]');
    const voiceInputs = Array.from(card?.querySelectorAll('[data-notation-voice]') ?? []);
    const displayOptions = card?.querySelector('[data-notation-display-options]');
    const solfegeInput = card?.querySelector('[data-notation-show-solfege]');
    const hymnLyricsInput = card?.querySelector('[data-notation-show-lyrics]');
    const saveButton = card?.querySelector('[data-save-generated-notation]');
    const isPublicScore = card?.classList.contains('public-score') ?? false;
    let lastCursorScrollAt = Number.NEGATIVE_INFINITY;
    let playerIsReady = false;
    let playerIsPlaying = false;
    let availableVoiceRoles = null;
    let pendingVoiceUpdate = null;
    let movableDoLyrics = null;

    const playerSettings = {
        enablePlayer: true,
        playerMode: alphaTab.PlayerMode.EnabledSynthesizer,
        soundFont: new URL('/soundfont/sonivox.sf2', window.location.href).toString(),
        enableCursor: true,
        enableElementHighlighting: true,
    };
    const api = new alphaTab.AlphaTabApi(container, {
        core: {
            fontDirectory: new URL('/font/', window.location.href).toString(),
        },
        player: playerSettings,
    });

    const getSelectedVoiceKeys = () => {
        if (!availableVoiceRoles) {
            return null;
        }

        return new Set(voiceInputs
            .filter((input) => input.checked)
            .map((input) => input.dataset.notationVoice));
    };
    const updateNotationLabels = () => {
        if (!movableDoLyrics) {
            return;
        }

        setNotationLabelVisibility(
            movableDoLyrics,
            solfegeInput?.checked ?? true,
            hymnLyricsInput?.checked ?? true,
            getSelectedVoiceKeys(),
        );
        api.render();
    };
    [solfegeInput, hymnLyricsInput].forEach((input) => {
        input?.addEventListener('change', updateNotationLabels);
    });

    api.error.on((error) => {
        if (status) {
            status.textContent = `The score could not be loaded or played: ${error.message}`;
        }
        if (pendingVoiceUpdate) {
            pendingVoiceUpdate = null;
            if (voiceFieldset) {
                voiceFieldset.disabled = !playerIsReady;
            }
            if (playButton) {
                playButton.disabled = !playerIsReady;
            }
            if (stopButton) {
                stopButton.disabled = !playerIsReady;
            }
            if (voiceStatus) {
                voiceStatus.textContent = `The selected voices could not be loaded: ${error.message}`;
            }
        }
        if (playButton) {
            playButton.disabled = true;
        }
        if (stopButton) {
            stopButton.disabled = true;
        }
        if (loopInput) {
            loopInput.disabled = true;
        }
        if (saveButton) {
            saveButton.disabled = true;
        }
        if (zoomInput) {
            zoomInput.disabled = true;
        }
        if (voiceFieldset) {
            voiceFieldset.disabled = true;
        }
        if (displayOptions) {
            displayOptions.disabled = true;
        }
    });
    api.scoreLoaded.on((score) => {
        availableVoiceRoles = findSatbVoiceRoles(score);
        if (isPublicScore) {
            movableDoLyrics = getMovableDoLyrics(score, alphaTab);
            setNotationLabelVisibility(
                movableDoLyrics,
                solfegeInput?.checked ?? true,
                hymnLyricsInput?.checked ?? true,
                getSelectedVoiceKeys(),
            );
            if (displayOptions) {
                displayOptions.disabled = false;
            }
        }
        if (status) {
            status.textContent = saveButton
                ? `Loaded ${score.title || 'MusicXML score'}. Review the notes before saving.`
                : `Loaded ${score.title || 'MusicXML score'}. Use Play notes to hear the score.`;
        }
        if (saveButton) {
            saveButton.disabled = false;
        }
        if (zoomInput) {
            zoomInput.disabled = false;
        }
        if (availableVoiceRoles && voiceFieldset) {
            voiceFieldset.hidden = false;
            voiceFieldset.disabled = !playerIsReady;
        }
    });
    api.playerReady.on(() => {
        playerIsReady = true;
        if (playButton) {
            playButton.disabled = false;
        }
        if (stopButton) {
            stopButton.disabled = false;
        }
        if (loopInput) {
            loopInput.disabled = false;
        }
        if (tempoInput) {
            tempoInput.disabled = false;
        }
        if (availableVoiceRoles && voiceFieldset) {
            voiceFieldset.disabled = false;
        }
    });
    api.playerStateChanged.on((event) => {
        playerIsPlaying = event.state === alphaTab.synth.PlayerState.Playing;
        if (playButton) {
            playButton.textContent = playerIsPlaying
                ? 'Pause notes'
                : 'Play notes';
        }
    });
    api.midiLoaded.on((event) => {
        if (!pendingVoiceUpdate) {
            return;
        }

        const { position, resumePlayback } = pendingVoiceUpdate;
        pendingVoiceUpdate = null;
        api.timePosition = Math.min(position, event.endTime);
        voiceFieldset.disabled = false;
        if (playButton) {
            playButton.disabled = false;
        }
        if (stopButton) {
            stopButton.disabled = false;
        }
        voiceStatus.textContent = `Selected for playback: ${voiceInputs
            .filter((input) => input.checked)
            .map((input) => satbVoiceRoles.find((role) => role.key === input.dataset.notationVoice)?.label)
            .filter(Boolean)
            .join(', ')}.`;
        if (displayOptions) {
            displayOptions.disabled = false;
        }
        if (solfegeInput?.checked) {
            updateNotationLabels();
        }
        if (resumePlayback) {
            api.play();
        }
    });
    const scrollProjectorCursor = () => {
        if (!isPublicScore || document.fullscreenElement !== card) {
            return;
        }

        const cursor = container.querySelector('.at-cursor-beat');
        if (!cursor) {
            return;
        }

        const containerBounds = container.getBoundingClientRect();
        const cursorBounds = cursor.getBoundingClientRect();
        const cursorIsOutside = cursorBounds.top < containerBounds.top
            || cursorBounds.bottom > containerBounds.bottom
            || cursorBounds.left < containerBounds.left
            || cursorBounds.right > containerBounds.right;
        const now = performance.now();
        if (!cursorIsOutside || now - lastCursorScrollAt < 400) {
            return;
        }

        cursor.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        lastCursorScrollAt = now;
    };
    if (isPublicScore) {
        api.renderFinished.on(scrollProjectorCursor);
        document.addEventListener('fullscreenchange', () => {
            lastCursorScrollAt = Number.NEGATIVE_INFINITY;
            if (document.fullscreenElement === card) {
                requestAnimationFrame(() => requestAnimationFrame(scrollProjectorCursor));
            }
        });
    }
    api.playerPositionChanged.on((event) => {
        if (progress) {
            progress.max = Math.max(event.endTime, 1);
            progress.value = event.currentTime;
        }
        scrollProjectorCursor();
    });

    const updateVoicePlayback = (event) => {
        if (!availableVoiceRoles || !voiceFieldset || !api.score) {
            return;
        }

        const selectedVoices = new Set(voiceInputs
            .filter((input) => input.checked)
            .map((input) => input.dataset.notationVoice));
        if (selectedVoices.size === 0) {
            event.currentTarget.checked = true;
            voiceStatus.textContent = 'Select at least one voice to play.';
            return;
        }

        const suppressedNotes = [];
        const position = api.timePosition;
        const resumePlayback = playerIsPlaying;
        pendingVoiceUpdate = { position, resumePlayback };
        voiceFieldset.disabled = true;
        if (displayOptions) {
            displayOptions.disabled = true;
        }
        if (playButton) {
            playButton.disabled = true;
        }
        if (stopButton) {
            stopButton.disabled = true;
        }
        voiceStatus.textContent = 'Updating voice playback…';
        let midiLoadFailed = false;

        try {
            api.pause();
            api.score.tracks[0].staves.forEach((staff, staffIndex) => {
                staff.bars.forEach((bar) => {
                    bar.voices.forEach((voice) => {
                        const role = availableVoiceRoles.find((item) => (
                            item.staffIndex === staffIndex && item.voiceIndex === voice.index
                        ));
                        if (role && selectedVoices.has(role.key)) {
                            return;
                        }

                        voice.beats.forEach((beat) => {
                            suppressedNotes.push([beat, beat.notes]);
                            beat.notes = [];
                        });
                    });
                });
            });
            api.loadMidiForScore();
        } catch (error) {
            midiLoadFailed = true;
            pendingVoiceUpdate = null;
            voiceFieldset.disabled = false;
            if (displayOptions) {
                displayOptions.disabled = false;
            }
            if (playButton) {
                playButton.disabled = false;
            }
            if (stopButton) {
                stopButton.disabled = false;
            }
            const message = error instanceof Error ? error.message : String(error);
            voiceStatus.textContent = `The selected voices could not be loaded: ${message}`;
        } finally {
            suppressedNotes.forEach(([beat, notes]) => {
                beat.notes = notes;
            });
        }
        if (midiLoadFailed && solfegeInput?.checked) {
            updateNotationLabels();
        }
    };
    voiceInputs.forEach((input) => {
        input.addEventListener('change', updateVoicePlayback);
    });

    if (loopInput) {
        api.isLooping = loopInput.checked;
        loopInput.addEventListener('change', () => {
            api.isLooping = loopInput.checked;
        });
    }
    playButton?.addEventListener('click', () => api.playPause());
    stopButton?.addEventListener('click', () => api.stop());
    tempoInput?.addEventListener('input', () => {
        api.playbackSpeed = Number(tempoInput.value) / 100;
        if (tempoValue) {
            tempoValue.textContent = `${tempoInput.value}%`;
        }
    });
    zoomInput?.addEventListener('input', () => {
        api.settings.display.scale = Number(zoomInput.value) / 100;
        api.updateSettings();
        api.render();
        if (zoomValue) {
            zoomValue.textContent = `${zoomInput.value}%`;
        }
    });

    notationPlayers.set(container, api);
    return api;
}

async function loadNotation(container, source) {
    const card = container.closest('[data-notation-card]');
    const status = card?.querySelector('[data-notation-status]');
    const saveButton = card?.querySelector('[data-save-generated-notation]');
    if (status) {
        status.textContent = 'Loading score and synthesizer…';
    }
    if (saveButton) {
        saveButton.disabled = true;
    }

    const api = await createNotationPlayer(container);
    const scoreData = source.trimStart().startsWith('<')
        ? new TextEncoder().encode(source)
        : source;
    if (!api.load(scoreData)) {
        throw new Error('The notation file format is not supported.');
    }
}

document.querySelectorAll('[data-alpha-tab]').forEach((container) => {
    const scoreUrl = container.dataset.scoreUrl;
    if (!scoreUrl) {
        return;
    }
    loadNotation(container, scoreUrl).catch((error) => {
        const status = container.closest('[data-notation-card]')?.querySelector('[data-notation-status]');
        if (status) {
            status.textContent = error.message;
        }
    });
});

const generationForm = document.querySelector('#generate-musicxml-form');
generationForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = generationForm.querySelector('button[type="submit"]');
    const status = document.querySelector('#musicxml-generation-status');
    const preview = document.querySelector('#generated-musicxml-preview');
    const container = document.querySelector('#generated-alpha-tab');
    const musicXmlInput = document.querySelector('#generated-musicxml');
    if (!button || !status || !preview || !container || !musicXmlInput) {
        return;
    }

    button.disabled = true;
    status.textContent = 'Reading the sheet and creating a score. This may take a minute…';
    preview.hidden = true;

    try {
        const response = await fetch(generationForm.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: new FormData(generationForm),
        });
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.message || 'Music notation generation failed.');
        }

        musicXmlInput.value = result.musicxml;
        preview.hidden = false;
        status.textContent = 'Notation generated. Review the rendered score before saving.';
        await loadNotation(container, result.musicxml);
    } catch (error) {
        status.textContent = error instanceof Error ? error.message : 'Music notation generation failed.';
    } finally {
        button.disabled = false;
    }
});

const timingForm = document.querySelector('#practice-timing-form');
if (timingForm) {
    const lines = window.practiceTimingLines || [];
    const audio = timingForm.querySelector('#timing-audio');
    const trackSelect = timingForm.querySelector('#timing-track');
    const currentLine = timingForm.querySelector('#timing-current-line');
    const markButton = timingForm.querySelector('#mark-line');
    const resetButton = timingForm.querySelector('#reset-line-timings');
    const saveButton = timingForm.querySelector('#save-line-timings');
    const marksContainer = timingForm.querySelector('#timing-inputs');
    const status = timingForm.querySelector('#timing-recorder-status');
    let nextLine = 0;
    let marks = [];

    function renderCurrentLine() {
        if (nextLine >= lines.length) {
            currentLine.textContent = 'All lyric lines have been marked.';
            markButton.disabled = true;
            saveButton.disabled = marks.length !== lines.length;
            status.textContent = `${marks.length} of ${lines.length} lines marked.`;
            return;
        }

        const line = lines[nextLine];
        currentLine.textContent = `${line.section}, line ${line.line_index + 1}: ${line.text}`;
        markButton.textContent = `Mark line ${nextLine + 1} start`;
        markButton.disabled = audio.paused;
        saveButton.disabled = true;
        status.textContent = `${marks.length} of ${lines.length} lines marked. Play the recording and tap when each line begins.`;
    }

    function renderTimingInputs() {
        marksContainer.replaceChildren();
        marks.forEach((mark, index) => {
            for (const [key, value] of Object.entries(mark)) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `timings[${index}][${key}]`;
                input.value = String(value);
                marksContainer.appendChild(input);
            }
        });
    }

    function resetMarks() {
        nextLine = 0;
        marks = [];
        renderTimingInputs();
        renderCurrentLine();
    }

    if (lines.length > 0) {
        audio.src = trackSelect.value;
        audio.load();
        renderCurrentLine();

        trackSelect.addEventListener('change', () => {
            audio.pause();
            audio.src = trackSelect.value;
            audio.load();
            resetMarks();
        });
        audio.addEventListener('play', renderCurrentLine);
        audio.addEventListener('pause', renderCurrentLine);
        markButton.addEventListener('click', () => {
            if (audio.paused || nextLine >= lines.length) {
                return;
            }
            const time = Math.round(audio.currentTime * 1000) / 1000;
            const previousTime = marks.length ? marks[marks.length - 1].time : -1;
            if (time < previousTime) {
                status.textContent = 'The recording moved backwards. Restart the timing marks or continue from the current position.';
                return;
            }

            const line = lines[nextLine];
            marks.push({
                verse_id: line.verse_id,
                line_index: line.line_index,
                time,
            });
            nextLine++;
            renderTimingInputs();
            renderCurrentLine();
        });
        resetButton.addEventListener('click', resetMarks);
        timingForm.addEventListener('submit', (event) => {
            if (marks.length !== lines.length) {
                event.preventDefault();
                status.textContent = 'Mark the start of every lyric line before saving.';
            }
        });
    }
}
