<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hymn;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TopicController extends Controller
{
    public function index(): View
    {
        return view('admin.topics.index', [
            'topics' => Topic::withCount('hymns')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:topics,name'],
        ]);
        Topic::create(['name' => trim($data['name'])]);

        return back()->with('status', 'Topic added.');
    }

    public function update(Request $request, Topic $topic): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('topics', 'name')->ignore($topic->id)],
        ]);
        $topic->update(['name' => trim($data['name'])]);
        // Phones get the new topic name on their next sync.
        Hymn::where('topic_id', $topic->id)->update(['updated_at' => now()]);

        return back()->with('status', 'Topic renamed.');
    }

    public function destroy(Topic $topic): RedirectResponse
    {
        Hymn::where('topic_id', $topic->id)->update(['topic_id' => null, 'updated_at' => now()]);
        $topic->delete();

        return back()->with('status', 'Topic deleted. Its hymns are now under "Other".');
    }
}
