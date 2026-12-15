<?php

namespace App\Http\Controllers;

use App\Models\Hymn;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PracticeController extends Controller
{
    public function show(?int $number = null): View
    {
        $hymns = Hymn::published()->orderBy('number')->get(['id', 'number', 'title']);

        $hymn = $number === null
            ? Hymn::published()->orderBy('number')->first()
            : Hymn::published()->where('number', $number)->firstOrFail();

        $musicXmlUrl = $hymn?->musicxml_path
            ? Storage::disk('public')->url($hymn->musicxml_path)
            : null;

        $audioUrlPath = $hymn?->audio_url
            ? parse_url($hymn->audio_url, PHP_URL_PATH)
            : null;
        $audioFileUrl = is_string($audioUrlPath)
            && in_array(strtolower(pathinfo($audioUrlPath, PATHINFO_EXTENSION)), ['mp3', 'm4a'], true)
                ? $hymn->audio_url
                : null;

        return view('practice', compact('hymns', 'hymn', 'musicXmlUrl', 'audioFileUrl'));
    }
}
