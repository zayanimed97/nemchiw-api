<?php

use Modules\Safety\Support\AlarmProjection;

it('follows every shared alarm case', function () {
    $cases = json_decode((string) file_get_contents(base_path('tests/fixtures/alarm-cases.json')), true)['cases'];

    foreach ($cases as $case) {
        expect(AlarmProjection::project($case['events']))->toBe($case['expected'], $case['name']);
    }
});
