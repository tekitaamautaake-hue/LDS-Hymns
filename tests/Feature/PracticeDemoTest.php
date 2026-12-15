<?php

use App\Models\Hymn;
use App\Models\SheetPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function practiceHymn(int $number, string $status = Hymn::PUBLISHED): Hymn
{
    $hymn = Hymn::create(['number' => $number, 'title' => "Hymn title {$number}", 'status' => $status]);
    $hymn->verses()->create(['position' => 1, 'kind' => 'verse', 'text' => "First line {$number}\nSecond line"]);
    $hymn->verses()->create(['position' => 2, 'kind' => 'chorus', 'text' => 'Chorus line']);

    return $hymn;
}

function practiceMusicXml(): string
{
    return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<score-partwise version="4.0">
  <part-list><score-part id="P1"><part-name>Voice</part-name></score-part></part-list>
  <part id="P1">
    <measure number="1">
      <attributes><divisions>1</divisions><key><fifths>0</fifths></key><time><beats>4</beats><beat-type>4</beat-type></time><clef><sign>G</sign><line>2</line></clef></attributes>
      <note><pitch><step>C</step><octave>4</octave></pitch><duration>4</duration><type>whole</type><lyric><syllabic>single</syllabic><text>Te</text></lyric></note>
    </measure>
  </part>
</score-partwise>
XML;
}

function practiceSatbMusicXml(): string
{
    return <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<score-partwise version="4.0">
  <part-list>
    <score-part id="P1"><part-name>Choir</part-name><part-abbreviation>SATB</part-abbreviation></score-part>
  </part-list>
  <part id="P1">
    <measure number="1">
      <attributes>
        <divisions>4</divisions>
        <time><beats>4</beats><beat-type>4</beat-type></time>
        <staves>2</staves>
        <clef number="1"><sign>G</sign><line>2</line></clef>
        <clef number="2"><sign>F</sign><line>4</line></clef>
      </attributes>
      <note><pitch><step>C</step><octave>5</octave></pitch><duration>16</duration><voice>1</voice><type>whole</type><staff>1</staff></note>
      <backup><duration>16</duration></backup>
      <note><pitch><step>A</step><octave>4</octave></pitch><duration>16</duration><voice>2</voice><type>whole</type><staff>1</staff></note>
      <backup><duration>16</duration></backup>
      <note><pitch><step>F</step><octave>3</octave></pitch><duration>16</duration><voice>3</voice><type>whole</type><staff>2</staff></note>
      <backup><duration>16</duration></backup>
      <note><pitch><step>C</step><octave>3</octave></pitch><duration>16</duration><voice>4</voice><type>whole</type><staff>2</staff></note>
    </measure>
  </part>
</score-partwise>
XML;
}

function practiceSheetPage(Hymn $hymn): SheetPage
{
    $path = "sheet-music/hymn-{$hymn->id}/sheet.pdf";
    Storage::disk('public')->put($path, "%PDF-1.4\n%%EOF");

    return $hymn->sheetPages()->create(['page' => 1, 'path' => $path]);
}

it('shows working practice-part upload controls to admins', function () {
    $hymn = practiceHymn(4);
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.hymns.edit', $hymn))
        ->assertOk()->assertSee('Words &amp; details', false)->assertSee('Practice parts');

    $this->get(route('admin.hymns.practice', $hymn))
        ->assertOk()
        ->assertSee('Voice parts')->assertSee('Soprano')->assertSee('Bass')
        ->assertSee('name="audio_file_s"', false)
        ->assertSee('MP3 or M4A, up to 6 MB each')
        ->assertDontSee('Demo')
        ->assertSee('Not ready yet')
        ->assertSee(route('practice', 4));

    $hymn->practice_parts = ['s' => 's.mp3', 'a' => 'a.mp3', 't' => 't.mp3', 'b' => 'b.mp3'];
    $hymn->save();

    $this->get(route('admin.hymns.practice', $hymn))
        ->assertOk()
        ->assertSee('Ready for practice')
        ->assertSee('All four voice parts are uploaded.');
});

it('keeps the practice parts tab behind sign-in', function () {
    $this->get(route('admin.hymns.practice', practiceHymn(4)))->assertRedirect('/login');
    $this->post(route('admin.hymns.practice-parts.store', [practiceHymn(5), 's']), [
        'audio_file_s' => UploadedFile::fake()->create('soprano.mp3', 100, 'audio/mpeg'),
    ])->assertRedirect('/login');
    $this->post(route('admin.hymns.musicxml.generate', practiceHymn(6)), [
        'sheet_page' => 1,
    ])->assertRedirect('/login');
});

it('shows a published hymn on the ward practice page', function () {
    practiceHymn(2);
    practiceHymn(4);

    $this->get('/practice')->assertOk()
        ->assertSee('Ward practice')
        ->assertSee('No notation has been uploaded for this hymn yet.')
        ->assertDontSee('First line 2')
        ->assertDontSee('Parts');

    $this->get('/practice/4')->assertOk()
        ->assertSee('No notation has been uploaded for this hymn yet.')
        ->assertDontSee('First line 4')
        ->assertDontSee('id="lines"', false)
        ->assertDontSee('id="projector-target"', false);
});

it('uploads replaces and removes practice recordings', function () {
    Storage::fake('public');
    $hymn = practiceHymn(4);
    $this->actingAs(User::factory()->create());

    $this->post(route('admin.hymns.practice-parts.store', [$hymn, 's']), [
        'audio_file_s' => UploadedFile::fake()->create('soprano.mp3', 100, 'audio/mpeg'),
    ])->assertSessionHasNoErrors();

    $firstPath = $hymn->refresh()->practice_parts['s'];
    Storage::disk('public')->assertExists($firstPath);

    $this->post(route('admin.hymns.practice-parts.store', [$hymn, 's']), [
        'audio_file_s' => UploadedFile::fake()->create('soprano-replacement.mp3', 100, 'audio/mpeg'),
    ])->assertSessionHasNoErrors();

    $hymn->practice_line_timings = [1 => [0 => 0.5]];
    $hymn->save();
    $this->post(route('admin.hymns.practice-parts.store', [$hymn, 's']), [
        'audio_file_s' => UploadedFile::fake()->create('soprano-retimed.mp3', 100, 'audio/mpeg'),
    ])->assertSessionHasNoErrors();

    $replacementPath = $hymn->refresh()->practice_parts['s'];
    expect($replacementPath)->not->toBe($firstPath)
        ->and($hymn->practice_line_timings)->toBeNull();
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($replacementPath);

    $this->delete(route('admin.hymns.practice-parts.destroy', [$hymn, 's']))
        ->assertSessionHasNoErrors();

    expect($hymn->refresh()->practice_parts)->not->toHaveKey('s');
    Storage::disk('public')->assertMissing($replacementPath);
});

it('rejects invalid and oversized practice recordings', function () {
    Storage::fake('public');
    $hymn = practiceHymn(4);
    $this->actingAs(User::factory()->create());

    $this->post(route('admin.hymns.practice-parts.store', [$hymn, 's']), [
        'audio_file_s' => UploadedFile::fake()->create('lyrics.txt', 100, 'text/plain'),
    ])->assertSessionHasErrors('audio_file_s');

    $this->post(route('admin.hymns.practice-parts.store', [$hymn, 's']), [
        'audio_file_s' => UploadedFile::fake()->create('large-soprano.mp3', 6145, 'audio/mpeg'),
    ])->assertSessionHasErrors([
        'audio_file_s' => 'Each practice recording must be 6 MB or smaller.',
    ]);

    expect($hymn->refresh()->practice_parts)->toBeNull();
});

it('keeps practice tracks and non-audio links off the public page', function () {
    Storage::fake('public');
    $hymn = practiceHymn(4);
    $path = "practice-parts/hymn-{$hymn->id}/soprano.mp3";
    Storage::disk('public')->put($path, 'audio');
    $hymn->practice_parts = ['s' => $path];
    $hymn->audio_url = 'https://example.test/hymn-page';
    $hymn->save();

    $this->get('/practice/4')->assertOk()
        ->assertSee('No notation has been uploaded for this hymn yet.')
        ->assertDontSee('data-part=', false)
        ->assertDontSee('<audio', false)
        ->assertDontSee(Storage::disk('public')->url($path));
});

it('plays uploaded MP3 and M4A hymn audio on the public page without notation', function (string $fileName) {
    Storage::fake('public');
    $hymn = practiceHymn(7);
    $audioPath = "audio/hymn-{$hymn->number}/{$fileName}";
    Storage::disk('public')->put($audioPath, 'audio');
    $audioUrl = Storage::disk('public')->url($audioPath);
    $hymn->audio_url = $audioUrl;
    $hymn->save();

    $this->get('/practice/7')->assertOk()
        ->assertSee('No notation has been uploaded for this hymn yet.')
        ->assertSee('<audio class="practice-audio" controls', false)
        ->assertSee('src="'.$audioUrl.'"', false);
})->with([
    'MP3 file' => 'hymn.mp3',
    'M4A file' => 'hymn.m4a',
]);

it('uploads and removes a validated MusicXML score', function () {
    Storage::fake('public');
    $hymn = practiceHymn(8);
    $this->actingAs(User::factory()->create());

    $this->post(route('admin.hymns.musicxml.upload', $hymn), [
        'musicxml_file' => UploadedFile::fake()->createWithContent('hymn.musicxml', practiceMusicXml()),
    ])->assertSessionHasNoErrors();

    $path = $hymn->refresh()->musicxml_path;
    expect($path)->toBeString();
    Storage::disk('public')->assertExists($path);

    $this->get('/practice/8')->assertOk()
        ->assertSee('Music notes')
        ->assertSee('Notation labels')
        ->assertSee('Show sol-fa syllables')
        ->assertSee('Show hymn wordings')
        ->assertSee('data-notation-loop', false)
        ->assertSee('Loop playback')
        ->assertSee('data-notation-show-solfege checked', false)
        ->assertSee('data-notation-show-lyrics checked', false)
        ->assertSee('data-alpha-tab', false)
        ->assertSee('id="projector"', false)
        ->assertDontSee('id="projector-target"', false)
        ->assertSee('aria-label="Notation size"', false)
        ->assertSee('max="350"', false)
        ->assertDontSee('id="lines"', false)
        ->assertDontSee('Parts')
        ->assertSee('Score rendering and playback by')
        ->assertSee('alphaTab</a>', false);

    $this->get(route('admin.hymns.practice', $hymn))->assertOk()->assertSee('max="350"', false);

    $this->delete(route('admin.hymns.musicxml.destroy', $hymn))->assertSessionHasNoErrors();
    expect($hymn->refresh()->musicxml_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('provides voice-selection controls for SATB notation playback', function () {
    Storage::fake('public');
    $hymn = practiceHymn(14);
    $path = "musicxml/hymn-{$hymn->id}/score.musicxml";
    Storage::disk('public')->put($path, practiceSatbMusicXml());
    $hymn->musicxml_path = $path;
    $hymn->save();

    $this->get('/practice/14')->assertOk()
        ->assertSee('data-notation-voice-selection', false)
        ->assertSee('data-notation-voice="s"', false)
        ->assertSee('data-notation-voice="a"', false)
        ->assertSee('data-notation-voice="t"', false)
        ->assertSee('data-notation-voice="b"', false)
        ->assertSee('All voices selected.');
});

it('keeps notation playback on AlphaTab when recordings are available', function () {
    Storage::fake('public');
    $hymn = practiceHymn(12);
    $musicXmlPath = "musicxml/hymn-{$hymn->id}/score.musicxml";
    Storage::disk('public')->put($musicXmlPath, practiceMusicXml());
    $hymn->musicxml_path = $musicXmlPath;
    $hymn->audio_url = 'https://example.test/hymn.mp3';
    $hymn->practice_parts = ['s' => "practice-parts/hymn-{$hymn->id}/soprano.mp3"];
    $hymn->save();

    $this->get('/practice/12')->assertOk()
        ->assertSee('Play notes')
        ->assertSee('The active notes highlight as the score plays.')
        ->assertSee('<audio class="practice-audio" controls', false)
        ->assertSee('src="https://example.test/hymn.mp3"', false)
        ->assertDontSee('data-part=', false)
        ->assertDontSee('data-notation-audio-source')
        ->assertDontSee('Practice-parts mix');
});

it('rejects malformed MusicXML uploads', function () {
    Storage::fake('public');
    $hymn = practiceHymn(9);
    $this->actingAs(User::factory()->create())
        ->post(route('admin.hymns.musicxml.upload', $hymn), [
            'musicxml_file' => UploadedFile::fake()->createWithContent('bad.musicxml', '<not-a-score />'),
        ])
        ->assertSessionHasErrors([
            'musicxml_file' => 'Upload a valid MusicXML score containing at least one part.',
        ]);

    expect($hymn->refresh()->musicxml_path)->toBeNull();
});

it('generates MusicXML from a stored sheet and waits for review before saving', function () {
    Storage::fake('public');
    config(['services.gemini.api_key' => 'test-gemini-key']);
    $hymn = practiceHymn(10);
    $sheetPage = practiceSheetPage($hymn);
    $musicXml = practiceMusicXml();
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => $musicXml]]],
            ]],
        ]),
    ]);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('admin.hymns.musicxml.generate', $hymn), [
        'sheet_page' => $sheetPage->id,
    ])->assertOk()->assertJsonPath('musicxml', $musicXml);

    expect($hymn->refresh()->musicxml_path)->toBeNull();
    Http::assertSentCount(1);

    $this->post(route('admin.hymns.musicxml.save', $hymn), [
        'musicxml' => $musicXml,
    ])->assertSessionHasNoErrors();

    expect($hymn->refresh()->musicxml_path)->toBeString();
});

it('saves ordered line timings without exposing practice controls on the public page', function () {
    $hymn = practiceHymn(11);
    $verses = $hymn->verses;
    $hymn->practice_parts = ['all' => 'practice-parts/hymn-11/all.mp3'];
    $hymn->save();
    $this->actingAs(User::factory()->create());

    $this->post(route('admin.hymns.practice-timings.store', $hymn), [
        'timings' => [
            ['verse_id' => $verses[0]->id, 'line_index' => 0, 'time' => 0],
            ['verse_id' => $verses[0]->id, 'line_index' => 1, 'time' => 2.5],
            ['verse_id' => $verses[1]->id, 'line_index' => 0, 'time' => 5],
        ],
    ])->assertSessionHasNoErrors();

    expect($hymn->refresh()->practice_line_timings)->toBe([
        $verses[0]->id => [0 => 0, 1 => 2.5],
        $verses[1]->id => [0 => 5],
    ]);
    $this->get('/practice/11')->assertOk()
        ->assertSee('No notation has been uploaded for this hymn yet.')
        ->assertDontSee('Lyrics follow the saved line timings.')
        ->assertDontSee('data-part=', false);

    $this->post(route('admin.hymns.practice-timings.store', $hymn), [
        'timings' => [
            ['verse_id' => $verses[0]->id, 'line_index' => 0, 'time' => 2.5],
            ['verse_id' => $verses[0]->id, 'line_index' => 1, 'time' => 1],
            ['verse_id' => $verses[1]->id, 'line_index' => 0, 'time' => 5],
        ],
    ])->assertSessionHasErrors([
        'timings' => 'Line timings must move forward through the recording.',
    ]);
});

it('hides drafts and unknown numbers from the ward practice page', function () {
    practiceHymn(5, Hymn::DRAFT);
    $this->get('/practice/5')->assertNotFound();
    $this->get('/practice/99')->assertNotFound();
    $this->get('/practice')->assertOk()->assertSee('No published hymns yet');
});
