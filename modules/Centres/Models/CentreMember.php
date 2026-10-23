<?php

namespace Modules\Centres\Models;

use Illuminate\Database\Eloquent\Model;

/** A person who runs a centre. Only `owner` exists today. */
final class CentreMember extends Model
{
    public const OWNER = 'owner';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['centre_id', 'user_id', 'role'];
}
