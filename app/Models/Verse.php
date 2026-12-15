<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Verse extends Model
{
    protected $fillable = ['position', 'kind', 'text'];

    public function hymn(): BelongsTo
    {
        return $this->belongsTo(Hymn::class);
    }

    public function isChorus(): bool
    {
        return $this->kind === 'chorus';
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return array_values(array_filter(
            preg_split('/\r\n|\r|\n/', trim($this->text)) ?: [],
            fn (string $line): bool => trim($line) !== ''
        ));
    }
}
