<?php

use App\Models\Hymn;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * php artisan hymns:make-admin
 * Creates an admin account (use this for the very first one).
 */
Artisan::command('hymns:make-admin', function () {
    $name = $this->ask('Name');
    $email = $this->ask('Email');
    $password = $this->secret('Password (at least 8 characters)');

    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 8) {
        $this->error('Enter a valid email and a password of at least 8 characters.');

        return 1;
    }
    if (User::where('email', $email)->exists()) {
        $this->error('An account with that email already exists.');

        return 1;
    }

    User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
    $this->info("{$name} can now sign in at ".url('/login'));

    return 0;
})->purpose('Create an admin account for the hymns website');

/*
 * php artisan hymns:import path/to/hymns.json [--publish]
 * Imports hymns from the app's assets/hymns.json format. Hymns with the same
 * number are updated. Sheet-music links are not imported: upload pages in
 * the admin website instead.
 */
Artisan::command('hymns:import {path} {--publish : Publish the imported hymns}', function (string $path) {
    if (! is_file($path)) {
        $this->error("File not found: {$path}");

        return 1;
    }
    $data = json_decode(file_get_contents($path), true);
    $items = $data['hymns'] ?? null;
    if (! is_array($items)) {
        $this->error('The file has no "hymns" list.');

        return 1;
    }

    $count = 0;
    DB::transaction(function () use ($items, &$count) {
        foreach ($items as $item) {
            if (! isset($item['number'], $item['title'])) {
                continue;
            }
            $topic = filled($item['topic'] ?? null)
                ? Topic::firstOrCreate(['name' => $item['topic']])
                : null;

            $hymn = Hymn::firstOrNew(['number' => (int) $item['number']]);
            $hymn->fill([
                'title' => $item['title'],
                'english_title' => $item['englishTitle'] ?? null,
                'topic_id' => $topic?->id,
                'audio_url' => $item['audioUrl'] ?? null,
                'status' => $hymn->status ?: Hymn::DRAFT,
            ]);
            if ($this->option('publish')) {
                $hymn->status = Hymn::PUBLISHED;
                $hymn->published_at ??= now();
            }
            $hymn->save();

            $hymn->verses()->delete();
            foreach (array_values($item['verses'] ?? []) as $i => $verse) {
                $hymn->verses()->create([
                    'position' => $i + 1,
                    'kind' => ! empty($verse['chorus']) ? 'chorus' : 'verse',
                    'text' => implode("\n", $verse['lines'] ?? []),
                ]);
            }
            $hymn->touch();
            $count++;
        }
    });

    $this->info("Imported {$count} hymns".($this->option('publish') ? ' (published).' : ' as drafts.'));

    return 0;
})->purpose('Import hymns from the app\'s hymns.json file');
