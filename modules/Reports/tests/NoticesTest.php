<?php

use Modules\Reports\Models\Notice;

it('acknowledges a notice', function () {
    $user = tripReady();
    $notice = Notice::query()->create(['user_id' => $user->id, 'body' => 'Be kind at camp.']);
    $other = tripReady();

    $this->withToken(tokenFor($other))->postJson("/api/v1/me/notices/{$notice->id}/ack")->assertNotFound();
    $this->withToken(tokenFor($user))->postJson("/api/v1/me/notices/{$notice->id}/ack")->assertNoContent();

    expect($notice->fresh()->acknowledged_at)->not->toBeNull();
    $this->withToken(tokenFor($user))->getJson('/api/v1/me/notices')->assertOk()->assertExactJson([]);
});
