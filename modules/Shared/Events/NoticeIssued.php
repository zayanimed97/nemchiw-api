<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** The team sent a person a written warning (a notice on their Profile). */
final class NoticeIssued implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $userId, public readonly string $noticeId) {}
}
