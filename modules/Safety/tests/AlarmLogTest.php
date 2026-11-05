<?php

use Modules\Safety\Actions\StoreEvents;

beforeEach(fn () => $this->travelTo('2026-10-10 10:00:00'));

it('gives the organiser the alarm log and refuses campers', function () {
    [$network, $organiser, [$amira, $yasmine]] = safetyTrip($this, 2);
    $at = now()->getTimestamp();
    app(StoreEvents::class)($network, $yasmine->id, [
        safetyEvent($network, 2, ['id' => '0102030405060708', 'kind' => 1, 'target' => 1, 'at' => $at]),
        safetyEvent($network, 0, ['id' => 'aaaaaaaaaaaaaaaa', 'kind' => 2, 'target' => 1, 'ref' => '0102030405060708', 'at' => $at + 60]),
        safetyEvent($network, 2, ['id' => 'bbbbbbbbbbbbbbbb', 'kind' => 3, 'target' => 1, 'ref' => '0102030405060708', 'at' => $at + 120, 'text' => 'I need bandages']),
        safetyEvent($network, 0, ['id' => 'cccccccccccccccc', 'kind' => 6, 'target' => 1, 'ref' => '0102030405060708', 'at' => $at + 240, 'text' => 'Fine now']),
    ]);

    $log = $this->withToken(tokenFor($organiser))->getJson("/api/v1/safety/{$network->id}/alarms")->assertOk()->json('data');

    expect($log)->toHaveCount(1)
        ->and($log[0])->toMatchArray(['id' => '0102030405060708', 'target' => 1, 'raisedBy' => 2, 'confirmedBy' => 0, 'solvedBy' => 0, 'note' => 'Fine now', 'firstUploadedBy' => ['index' => 2]])
        ->and($log[0]['requests'][0]['text'])->toBe('I need bandages')
        ->and($log[0]['raisedAt'])->toBe(now()->toIso8601String())
        ->and($log[0])->toHaveKeys(['contactsToldAt', 'solvedToldAt']);
    $this->withToken(tokenFor($amira))->getJson("/api/v1/safety/{$network->id}/alarms")->assertForbidden();
});
