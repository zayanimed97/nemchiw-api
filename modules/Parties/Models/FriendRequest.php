<?php

namespace Modules\Parties\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $from_id
 * @property string|null $to_id
 * @property string|null $contact_hash
 * @property string|null $contact_masked
 * @property string $state
 * @property Carbon|null $created_at
 * @property Carbon|null $answered_at
 * @property Carbon|null $withdrawn_at
 */
class FriendRequest extends Model
{
    use HasUlids;

    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['from_id', 'to_id', 'contact_hash', 'contact_masked', 'state', 'created_at', 'answered_at', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'answered_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /** Requests that still count: waiting (a decline is silent, so it looks waiting to the sender), not withdrawn, under 30 days old. */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->recent()->whereNull('withdrawn_at');
    }

    /** Live requests plus the ones the sender withdrew: until they expire they still block a fresh request (and its push). */
    #[Scope]
    protected function recent(Builder $query): void
    {
        $query->whereIn('state', [self::PENDING, self::DECLINED])->where('created_at', '>=', now()->subDays(30));
    }
}
