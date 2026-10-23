<?php

it('makes SQLite writers wait for each other instead of failing', function () {
    // IMMEDIATE takes the write lock at BEGIN, so a second accept waits, then reads the first
    // one's places and answers no_room rather than "database is locked".
    expect(config('database.connections.sqlite.transaction_mode'))->toBe('IMMEDIATE')
        ->and(config('database.connections.sqlite.busy_timeout'))->toBeGreaterThanOrEqual(5000);
});
