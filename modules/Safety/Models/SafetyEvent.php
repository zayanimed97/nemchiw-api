<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An alarm event as a phone made it. `id` is the event's own 8 bytes in hex.
 *
 * @property string $id
 * @property string $network_id
 * @property int $kind 1 raised, 2 confirmed, 3 request, 4 take, 5 untake, 6 solved
 * @property int $author_index
 * @property int $target_index
 * @property string $ref
 * @property Carbon $at
 * @property ?string $text
 * @property string $bytes
 * @property string $uploaded_by
 * @property Carbon $received_at
 */
class SafetyEvent extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => 'integer', 'author_index' => 'integer', 'target_index' => 'integer', 'at' => 'datetime', 'received_at' => 'datetime'];
    }

    /** @return array{id: string, kind: int, author: int, target: int, ref: string, at: int, text: ?string} */
    public function decoded(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'author' => $this->author_index, 'target' => $this->target_index, 'ref' => $this->ref, 'at' => $this->at->getTimestamp(), 'text' => $this->text];
    }
}
