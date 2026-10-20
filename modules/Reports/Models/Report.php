<?php

namespace Modules\Reports\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $reporter_id
 * @property string $target_type
 * @property string $target_id
 * @property string $reason
 * @property ?string $note
 * @property string $status open | closed
 * @property ?string $outcome
 * @property ?string $resolved_by
 */
class Report extends Model
{
    use HasUlids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
