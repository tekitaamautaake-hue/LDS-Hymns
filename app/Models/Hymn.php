<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Hymn extends Model
{
    use SoftDeletes;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    protected $fillable = [
        'number', 'title', 'english_title', 'topic_id', 'audio_url', 'status',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'practice_parts' => 'array',
            'practice_line_timings' => 'array',
        ];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function verses(): HasMany
    {
        return $this->hasMany(Verse::class)->orderBy('position');
    }

    public function sheetPages(): HasMany
    {
        return $this->hasMany(SheetPage::class)->orderBy('page');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /**
     * The hymn in the same shape as the app's assets/hymns.json,
     * so the app can read server data and bundled data the same way.
     */
    public function toAppArray(): array
    {
        $verseNo = 0;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'title' => $this->title,
            'englishTitle' => $this->english_title,
            'topic' => $this->topic?->name ?? 'Other',
            'audioUrl' => $this->audio_url,
            'sheetMusic' => $this->sheetPages->map(fn (SheetPage $p) => $p->url())->values()->all(),
            'verses' => $this->verses->map(function (Verse $v) use (&$verseNo) {
                $chorus = $v->isChorus();
                if (! $chorus) {
                    $verseNo++;
                }

                return [
                    'label' => $chorus ? 'Chorus' : (string) $verseNo,
                    'chorus' => $chorus,
                    'lines' => preg_split('/\r\n|\r|\n/', trim($v->text)),
                ];
            })->values()->all(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
