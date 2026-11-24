<?php

use Modules\Weather\Support\Verdict;

$cases = json_decode((string) file_get_contents(__DIR__.'/../../../tests/fixtures/verdict-cases.json'), true);

it('matches the app on every shared case', function (array $case) {
    expect(Verdict::compute($case['day'], $case['profile']))->toBe(['level' => $case['level'], 'reasons' => $case['reasons']]);
})->with(array_combine(array_column($cases, 'name'), array_map(fn ($c) => [$c], $cases)));
