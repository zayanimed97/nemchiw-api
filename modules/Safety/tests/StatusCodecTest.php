<?php

use Modules\Safety\Support\StatusCodec;

function safetyVectors(): array
{
    return json_decode((string) file_get_contents(base_path('tests/fixtures/safety-vectors.json')), true);
}

it('decodes and re-encodes the shared vectors byte for byte', function () {
    $v = safetyVectors();
    $key = base64_decode($v['key']);

    foreach ($v['entries'] as $entry) {
        $bytes = base64_decode($entry['base64']);
        expect(StatusCodec::decode($bytes, $key, $v['networkId']))->toBe($entry['status'])
            ->and(base64_encode(StatusCodec::encode($entry['status'], $key, $v['networkId'])))->toBe($entry['base64']);
    }
});

it('refuses an entry whose MAC is off by one bit, or of the wrong length', function () {
    $v = safetyVectors();
    $bytes = base64_decode($v['entries'][0]['base64']);
    $bytes[23] = chr(ord($bytes[23]) ^ 1);

    expect(StatusCodec::decode($bytes, base64_decode($v['key']), $v['networkId']))->toBeNull()
        ->and(StatusCodec::decode('short', base64_decode($v['key']), $v['networkId']))->toBeNull()
        ->and(StatusCodec::decode(base64_decode($v['entries'][0]['base64']), base64_decode($v['key']), 'another-network'))->toBeNull();
});

it('derives the network service UUID', function () {
    $v = safetyVectors();

    expect(StatusCodec::serviceUuid(base64_decode($v['key'])))->toBe($v['serviceUuid']);
});
