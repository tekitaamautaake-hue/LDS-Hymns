<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SheetPage extends Model
{
    protected $fillable = ['page', 'path'];

    public function hymn(): BelongsTo
    {
        return $this->belongsTo(Hymn::class);
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public function isPdf(): bool
    {
        return str_ends_with(strtolower($this->path), '.pdf');
    }
}
