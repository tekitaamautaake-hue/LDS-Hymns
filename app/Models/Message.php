<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A message sent from the app's "Send a message" screen. */
class Message extends Model
{
    protected $fillable = ['name', 'email', 'hymn_number', 'body'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    /** The hymn this message is about, if it still exists. */
    public function hymn(): ?Hymn
    {
        return $this->hymn_number
            ? Hymn::where('number', $this->hymn_number)->first()
            : null;
    }
}
