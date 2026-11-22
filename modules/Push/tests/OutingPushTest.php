<?php

use Illuminate\Support\Facades\Http;
use Modules\Shared\Events\OutingStarted;

beforeEach(function () {
    $this->withoutDefer();
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
});

it('tells the party to scan the leader\'s code when they meet', function () {
    $khalil = friendPerson('Khalil');

    event(new OutingStarted('01hzx8k2m3n4p5q6r7s8t9v0wx', 'Anas', '2026-11-28T07:00:00+00:00', [$khalil->id]));

    expect(friendPushes($khalil))->toHaveCount(1)
        ->and(friendPushes($khalil)[0])->toMatchArray([
            'title' => 'Anas started an outing for 28 November',
            'body' => 'Scan their code when you meet.',
            'data' => ['type' => 'outing_started', 'outingId' => '01hzx8k2m3n4p5q6r7s8t9v0wx'],
        ]);
});
