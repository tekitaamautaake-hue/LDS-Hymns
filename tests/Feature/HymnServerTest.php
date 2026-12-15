<?php

use App\Models\Hymn;
use App\Models\Message;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    Http::fake([
        'cdn.example.com/*' => Http::response('', 200, ['Content-Type' => 'audio/mpeg']),
        'web.example.com/*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
    ]);
    $this->admin = User::factory()->create(['email' => 'admin@example.com']);
});

function pngFile(string $name): UploadedFile
{
    // A real 1x1 PNG, so tests don't need the GD extension.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    return UploadedFile::fake()->createWithContent($name, $png);
}

function pdfFile(string $name): UploadedFile
{
    $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";

    return UploadedFile::fake()->createWithContent($name, $pdf);
}

function hymnPayload(array $overrides = []): array
{
    return array_merge([
        'number' => 4,
        'title' => 'Kiribati title 4',
        'english_title' => 'English title 4',
        'new_topic' => 'Sacrament',
        'audio_url' => 'https://cdn.example.com/hymns/004.mp3',
        'status' => 'published',
        'verses' => [
            ['kind' => 'verse', 'text' => "Line one\nLine two"],
            ['kind' => 'chorus', 'text' => 'Chorus line'],
            ['kind' => 'verse', 'text' => 'Second verse'],
            ['kind' => 'verse', 'text' => '   '],
        ],
        'sheet_pages' => [
            pngFile('p1.png'),
            pngFile('p2.jpg'),
        ],
    ], $overrides);
}

it('sends guests to the sign-in page', function () {
    $this->get('/admin/hymns')->assertRedirect('/login');
    $this->post('/admin/hymns/generate-verses')->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertSee('Admin sign in');
});

it('signs admins in and rejects wrong passwords', function () {
    $this->post('/login', ['email' => 'admin@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');
    $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password'])
        ->assertRedirect(route('admin.hymns.index'));
    $this->assertAuthenticatedAs($this->admin);
});

it('shows every admin page', function () {
    $this->actingAs($this->admin);
    foreach (['/admin/hymns', '/admin/hymns/create', '/admin/messages', '/admin/topics', '/admin/admins'] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get('/admin/hymns/create')
        ->assertSee('Generate title and verses from selected sheet')
        ->assertSee('Detected title:')
        ->assertSee('API usage may incur charges');
    $this->get('/privacy')->assertOk()->assertSee('Privacy policy');
});

it('adds a hymn with words, audio and sheet music, and the app can sync it', function () {
    $this->actingAs($this->admin)
        ->post('/admin/hymns', hymnPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $hymn = Hymn::firstOrFail();
    expect($hymn->number)->toBe(4)
        ->and($hymn->isPublished())->toBeTrue()
        ->and($hymn->published_at)->not->toBeNull()
        ->and($hymn->topic->name)->toBe('Sacrament')
        ->and($hymn->verses)->toHaveCount(3)
        ->and($hymn->sheetPages)->toHaveCount(2);
    Storage::disk('public')->assertExists($hymn->sheetPages[0]->path);

    $this->get('/admin/hymns')->assertSee('Kiribati title 4')->assertSee('2 pages');
    $this->get("/admin/hymns/{$hymn->id}/edit")->assertOk()->assertSee('Second verse', false);

    $json = $this->getJson('/api/v1/catalog')->assertOk()->json();
    expect($json['full'])->toBeTrue()
        ->and($json['hymns'])->toHaveCount(1);
    $item = $json['hymns'][0];
    expect($item['number'])->toBe(4)
        ->and($item['title'])->toBe('Kiribati title 4')
        ->and($item['englishTitle'])->toBe('English title 4')
        ->and($item['topic'])->toBe('Sacrament')
        ->and($item['audioUrl'])->toBe('https://cdn.example.com/hymns/004.mp3')
        ->and($item['sheetMusic'])->toHaveCount(2)
        ->and($item['verses'][0])->toBe(['label' => '1', 'chorus' => false, 'lines' => ['Line one', 'Line two']])
        ->and($item['verses'][1]['label'])->toBe('Chorus')
        ->and($item['verses'][2]['label'])->toBe('2');
});

it('clears line timings when hymn words are edited', function () {
    $this->actingAs($this->admin)
        ->post('/admin/hymns', hymnPayload(['sheet_pages' => []]))
        ->assertSessionHasNoErrors();

    $hymn = Hymn::firstOrFail();
    $hymn->practice_line_timings = [1 => [0 => 0.5]];
    $hymn->save();

    $this->put("/admin/hymns/{$hymn->id}", hymnPayload([
        'sheet_pages' => [],
        'verses' => [['kind' => 'verse', 'text' => 'Updated line']],
    ]))->assertSessionHasNoErrors();

    expect($hymn->refresh()->practice_line_timings)->toBeNull();
});

it('keeps drafts out of the app and reports deletions on sync', function () {
    $this->actingAs($this->admin);
    $this->post('/admin/hymns', hymnPayload(['status' => 'draft', 'sheet_pages' => []]));
    expect($this->getJson('/api/v1/catalog')->json('hymns'))->toHaveCount(0);

    $hymn = Hymn::firstOrFail();
    $this->put("/admin/hymns/{$hymn->id}", hymnPayload(['status' => 'published', 'sheet_pages' => []]))
        ->assertSessionHasNoErrors();
    expect($this->getJson('/api/v1/catalog')->json('hymns'))->toHaveCount(1);

    // A phone that synced after the change gets nothing new next time.
    $this->travel(5)->seconds();
    $since = $this->getJson('/api/v1/catalog')->json('serverTime');
    $this->travel(5)->seconds();
    expect($this->getJson('/api/v1/catalog?since='.urlencode($since))->json('hymns'))->toHaveCount(0);

    $this->delete("/admin/hymns/{$hymn->id}")->assertRedirect(route('admin.hymns.index'));
    $after = $this->getJson('/api/v1/catalog?since='.urlencode($since))->json();
    expect($after['hymns'])->toHaveCount(0)
        ->and($after['removed'])->toBe([['id' => $hymn->id, 'number' => 4]]);

    // The number is free again after deleting.
    $this->post('/admin/hymns', hymnPayload(['sheet_pages' => []]))->assertSessionHasNoErrors();
});

it('rejects a duplicate hymn number and a bad audio link', function () {
    $this->actingAs($this->admin);
    $this->post('/admin/hymns', hymnPayload(['sheet_pages' => []]));
    $this->post('/admin/hymns', hymnPayload(['sheet_pages' => []]))->assertSessionHasErrors('number');
    $this->post('/admin/hymns', hymnPayload(['number' => 5, 'audio_url' => 'not a link', 'sheet_pages' => []]))
        ->assertSessionHasErrors('audio_url');
});

it('uploads mp3 audio when no link is available', function () {
    $this->actingAs($this->admin)
        ->post('/admin/hymns', hymnPayload([
            'audio_url' => null,
            'audio_file' => UploadedFile::fake()->create('hymn-004.mp3', 100, 'audio/mpeg'),
            'sheet_pages' => [],
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $hymn = Hymn::firstOrFail();
    expect($hymn->audio_url)->toContain('/storage/audio/hymn-4/');
    Storage::disk('public')->assertExists(substr($hymn->audio_url, strpos($hymn->audio_url, '/storage/') + 9));
});

it('rejects audio files larger than 6 MB with a clear message', function () {
    $this->actingAs($this->admin)
        ->post('/admin/hymns', hymnPayload([
            'audio_file' => UploadedFile::fake()->create('large-hymn.mp3', 6145, 'audio/mpeg'),
            'sheet_pages' => [],
        ]))
        ->assertSessionHasErrors([
            'audio_file' => 'The audio file must be 6 MB or smaller.',
        ]);
});

it('allows pdf sheet music uploads', function () {
    $this->actingAs($this->admin)
        ->post('/admin/hymns', hymnPayload([
            'audio_url' => null,
            'sheet_pages' => [pdfFile('hymn-004.pdf')],
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $hymn = Hymn::firstOrFail();
    expect($hymn->sheetPages)->toHaveCount(1);
    Storage::disk('public')->assertExists($hymn->sheetPages->first()->path);
});

it('generates editable verses from an uploaded sheet without saving them', function () {
    config(['services.gemini.api_key' => 'test-gemini-key']);

    $generatedTitle = 'Te Atua e';
    $generatedVerses = [
        ['kind' => 'verse', 'text' => "Te Atua e\nKo koe tei ..."],
        ['kind' => 'chorus', 'text' => 'Te Atua e'],
    ];
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode(['title' => $generatedTitle, 'verses' => $generatedVerses]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pdfFile('sheet.pdf')])
        ->assertOk()
        ->assertExactJson(['title' => $generatedTitle, 'verses' => $generatedVerses]);

    expect(Hymn::count())->toBe(0);
    Http::assertSent(fn (ClientRequest $request) => $request->hasHeader('x-goog-api-key', 'test-gemini-key')
        && ($request->data()['contents'][0]['parts'][1]['inlineData']['mimeType'] ?? null) === 'application/pdf'
        && ($request->data()['contents'][0]['parts'][1]['inlineData']['data'] ?? null)
            === base64_encode("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"));
});

it('reports when Gemini is not configured', function () {
    config(['services.gemini.api_key' => null]);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pdfFile('sheet.pdf')])
        ->assertStatus(503)
        ->assertJsonPath('message', 'AI verse generation is not configured. Set GEMINI_API_KEY on the server.');
});

it('rejects unsupported sheet files before contacting Gemini', function () {
    config(['services.gemini.api_key' => 'test-gemini-key']);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pngFile('sheet.txt')])
        ->assertInvalid(['sheet']);

    Http::assertNothingSent();
});

it('rejects unusable verse responses from Gemini', function () {
    config(['services.gemini.api_key' => 'test-gemini-key']);
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => '{"title":"","verses":[]}']]],
            ]],
        ]),
    ]);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pdfFile('sheet.pdf')])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Gemini did not return usable verses. Try a clearer or smaller sheet image.');
});

it('explains when Gemini is rate limiting verse generation', function () {
    config(['services.gemini.api_key' => 'test-gemini-key']);
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([], 429),
    ]);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pdfFile('sheet.pdf')])
        ->assertStatus(429)
        ->assertJsonPath('message', 'Gemini is rate-limiting requests. Wait a moment and try again.');
});

it('explains when Gemini rejects the API key or project', function () {
    config(['services.gemini.api_key' => 'test-gemini-key']);
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'status' => 'API_KEY_INVALID',
                'message' => 'API key not valid. Please pass a valid API key.',
            ],
        ], 400),
    ]);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pdfFile('sheet.pdf')])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Google rejected the API key or project. Verify the key and Gemini API access in Google AI Studio.');
});

it('reports when Gemini cannot be reached', function () {
    config(['services.gemini.api_key' => 'test-gemini-key']);
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::failedConnection(),
    ]);

    $this->actingAs($this->admin)
        ->withHeader('Accept', 'application/json')
        ->post('/admin/hymns/generate-verses', ['sheet' => pdfFile('sheet.pdf')])
        ->assertStatus(502)
        ->assertJsonPath('message', 'Gemini could not be reached. Check the server connection and try again.');
});

it('reorders and removes sheet-music pages', function () {
    $this->actingAs($this->admin)->post('/admin/hymns', hymnPayload([
        'sheet_pages' => [
            pngFile('a.png'),
            pngFile('b.png'),
            pngFile('c.png'),
        ],
    ]));
    $hymn = Hymn::firstOrFail();
    [$a, $b, $c] = $hymn->sheetPages->all();

    $this->put("/admin/hymns/{$hymn->id}", hymnPayload([
        'sheet_pages' => [],
        'remove_pages' => [$b->id],
        'page_order' => [$a->id => 3, $c->id => 1],
    ]))->assertSessionHasNoErrors();

    $pages = $hymn->fresh()->sheetPages;
    expect($pages->pluck('id')->all())->toBe([$c->id, $a->id])
        ->and($pages->pluck('page')->all())->toBe([1, 2]);
    Storage::disk('public')->assertMissing($b->path);
});

it('warns when the audio link is not audio', function () {
    $this->actingAs($this->admin)
        ->post('/admin/hymns', hymnPayload(['audio_url' => 'https://web.example.com/hymn-page', 'sheet_pages' => []]))
        ->assertSessionHas('warning');
});

it('renames and deletes topics, and phones get the change', function () {
    $this->actingAs($this->admin);
    $this->post('/admin/topics', ['name' => 'Prayer'])->assertSessionHasNoErrors();
    $topic = Topic::where('name', 'Prayer')->firstOrFail();
    $this->post('/admin/hymns', hymnPayload(['new_topic' => null, 'topic_id' => $topic->id, 'sheet_pages' => []]));

    $this->patch("/admin/topics/{$topic->id}", ['name' => 'Prayer and Faith'])->assertSessionHasNoErrors();
    expect($this->getJson('/api/v1/catalog')->json('hymns.0.topic'))->toBe('Prayer and Faith');

    $this->delete("/admin/topics/{$topic->id}");
    expect($this->getJson('/api/v1/catalog')->json('hymns.0.topic'))->toBe('Other');
});

it('receives messages from the app and shows them to admins', function () {
    $this->postJson('/api/v1/messages', ['email' => 'x@example.com'])
        ->assertStatus(422)->assertJsonValidationErrors('message');
    $this->postJson('/api/v1/messages', ['email' => 'not-an-email', 'message' => 'Hi'])
        ->assertStatus(422)->assertJsonValidationErrors('email');

    $this->postJson('/api/v1/messages', [
        'name' => 'Teata', 'email' => 'teata@example.com', 'hymn_number' => 4, 'message' => 'Typo in verse 2',
    ])->assertCreated();
    expect(Message::count())->toBe(1);

    $this->actingAs($this->admin)->get('/admin/messages')
        ->assertOk()->assertSee('Teata')->assertSee('Typo in verse 2')
        ->assertSee('mailto:teata@example.com', false)
        ->assertSee('<span class="badge"', false);

    $message = Message::firstOrFail();
    $this->patch("/admin/messages/{$message->id}/read");
    expect($message->fresh()->isRead())->toBeTrue();
    $this->get('/admin/messages?filter=unread')->assertSee('No unread messages');

    $this->delete("/admin/messages/{$message->id}");
    expect(Message::count())->toBe(0);
});

it('quietly ignores honeypot spam', function () {
    $this->postJson('/api/v1/messages', ['message' => 'spam', 'website' => 'http://spam'])->assertCreated();
    expect(Message::count())->toBe(0);
});

it('rate-limits messages from the same address', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/v1/messages', ['message' => "Hello {$i}"])->assertCreated();
    }
    $this->postJson('/api/v1/messages', ['message' => 'One too many'])->assertStatus(429);
});

it('manages admin accounts', function () {
    $this->actingAs($this->admin);
    $this->post('/admin/admins', [
        'name' => 'Second Admin', 'email' => 'second@example.com',
        'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
    ])->assertSessionHasNoErrors();
    $second = User::where('email', 'second@example.com')->firstOrFail();

    $this->delete("/admin/admins/{$this->admin->id}")->assertSessionHas('warning');
    $this->delete("/admin/admins/{$second->id}");
    expect(User::count())->toBe(1);
});

it('imports hymns from the app\'s hymns.json', function () {
    $path = tempnam(sys_get_temp_dir(), 'hymns');
    file_put_contents($path, json_encode(['hymns' => [
        ['number' => 1, 'title' => 'One', 'topic' => 'Praise', 'audioUrl' => null,
            'verses' => [['label' => '1', 'lines' => ['a', 'b']], ['label' => 'Chorus', 'chorus' => true, 'lines' => ['c']]]],
        ['number' => 2, 'title' => 'Two', 'topic' => 'Prayer', 'verses' => []],
    ]]));

    $this->artisan('hymns:import', ['path' => $path])->assertSuccessful();
    expect(Hymn::count())->toBe(2)
        ->and(Hymn::published()->count())->toBe(0)
        ->and(Hymn::where('number', 1)->first()->verses)->toHaveCount(2);

    $this->artisan('hymns:import', ['path' => $path, '--publish' => true])->assertSuccessful();
    expect(Hymn::count())->toBe(2)
        ->and(Hymn::published()->count())->toBe(2);
});
