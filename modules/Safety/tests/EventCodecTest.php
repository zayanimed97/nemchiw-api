<?php

use Modules\Safety\Support\EventCodec;

function eventInputs(): array
{
    return [
        'key' => base64_encode(implode('', array_map('chr', range(1, 32)))),
        'secret' => base64_encode(implode('', array_map('chr', range(33, 64)))),
        'networkId' => '01jbx0safetytestnetwork001',
        'events' => [
            'R' => ['id' => '0102030405060708', 'kind' => 1, 'author' => 2, 'target' => 5, 'ref' => '0000000000000000', 'at' => 1793300000, 'text' => null],
            'Q' => ['id' => '1112131415161718', 'kind' => 3, 'author' => 2, 'target' => 5, 'ref' => '0102030405060708', 'at' => 1793300030, 'text' => 'ضمادات وماء'],
            'S' => ['id' => '2122232425262728', 'kind' => 6, 'author' => 0, 'target' => 5, 'ref' => '0102030405060708', 'at' => 1793300900, 'text' => 'She was low on sugar.'],
        ],
    ];
}

function eventVectors(): ?array
{
    $path = base_path('tests/fixtures/safety-event-vectors.json');

    return is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
}

it('encodes the layout: header, text, then two MACs', function () {
    $in = eventInputs();
    $key = base64_decode($in['key']);
    $secret = base64_decode($in['secret']);
    $q = $in['events']['Q'];
    $bytes = EventCodec::encode($q, $key, $secret, $in['networkId']);
    $n = strlen($q['text']);

    expect(strlen($bytes))->toBe(25 + $n + 12)
        ->and(bin2hex(substr($bytes, 0, 8)))->toBe('1112131415161718')
        ->and(ord($bytes[8]))->toBe(3)
        ->and(ord($bytes[9]))->toBe(2)
        ->and(ord($bytes[10]))->toBe(5)
        ->and(bin2hex(substr($bytes, 11, 8)))->toBe('0102030405060708')
        ->and(unpack('N', substr($bytes, 19, 4))[1])->toBe(1793300030)
        ->and(unpack('n', substr($bytes, 23, 2))[1])->toBe($n)
        ->and(substr($bytes, 25, $n))->toBe($q['text'])
        ->and(substr($bytes, 25 + $n, 6))->toBe(substr(hash_hmac('sha256', substr($bytes, 0, 25 + $n).$in['networkId'], $key, true), 0, 6))
        ->and(substr($bytes, 31 + $n, 6))->toBe(substr(hash_hmac('sha256', substr($bytes, 0, 25 + $n), $secret, true), 0, 6));
});

it('decodes what it encodes, and checks the member MAC on request', function () {
    $in = eventInputs();
    $key = base64_decode($in['key']);
    $secret = base64_decode($in['secret']);

    foreach ($in['events'] as $event) {
        $d = EventCodec::decode(EventCodec::encode($event, $key, $secret, $in['networkId']), $key, $in['networkId']);
        expect($d)->not->toBeNull()
            ->and(array_intersect_key($d, $event))->toBe($event)
            ->and(EventCodec::memberMacValid($d, $secret))->toBeTrue()
            ->and(EventCodec::memberMacValid($d, str_repeat("\0", 32)))->toBeFalse();
    }
});

it('refuses a flipped network MAC, keeps a flipped member MAC for the server to catch', function () {
    $in = eventInputs();
    $key = base64_decode($in['key']);
    $secret = base64_decode($in['secret']);
    $bytes = EventCodec::encode($in['events']['R'], $key, $secret, $in['networkId']);

    $badNetwork = $bytes;
    $badNetwork[25] = chr(ord($badNetwork[25]) ^ 1);
    $badMember = $bytes;
    $badMember[31] = chr(ord($badMember[31]) ^ 1);

    expect(EventCodec::decode($badNetwork, $key, $in['networkId']))->toBeNull()
        ->and(EventCodec::decode($bytes, $key, 'another-network'))->toBeNull()
        ->and(EventCodec::decode(substr($bytes, 0, 20), $key, $in['networkId']))->toBeNull();
    $d = EventCodec::decode($badMember, $key, $in['networkId']);
    expect($d)->not->toBeNull()->and(EventCodec::memberMacValid($d, $secret))->toBeFalse();
});

it('takes 450 bytes of text and refuses 451; long Arabic requests and notes fit', function () {
    $in = eventInputs();
    $key = base64_decode($in['key']);
    $secret = base64_decode($in['secret']);
    $event = [...$in['events']['S']];

    expect(strlen(EventCodec::encode([...$event, 'text' => str_repeat('a', 450)], $key, $secret, $in['networkId'])))->toBe(25 + 450 + 12)
        ->and(fn () => EventCodec::encode([...$event, 'text' => str_repeat('a', 451)], $key, $secret, $in['networkId']))->toThrow(InvalidArgumentException::class)
        ->and(EventCodec::encode([...$event, 'kind' => 3, 'text' => str_repeat('ب', 80)], $key, $secret, $in['networkId']))->toBeString()
        ->and(EventCodec::encode([...$event, 'text' => str_repeat('ب', 200)], $key, $secret, $in['networkId']))->toBeString();
});

it('matches the shared vectors byte for byte', function () {
    $v = eventVectors();
    expect($v)->not->toBeNull();
    $key = base64_decode($v['key']);
    $secret = base64_decode($v['secret']);

    foreach ($v['events'] as $name => $e) {
        // A join request (J) is signed with the all-zero secret: the newcomer has no index yet.
        $own = isset($e['secret']) ? base64_decode($e['secret']) : $secret;
        expect(base64_encode(EventCodec::encode($e['event'], $key, $own, $v['networkId'])))->toBe($e['base64'], $name);
    }
});

it('decodes the outing kinds 10 to 13 from the shared vectors', function () {
    $v = eventVectors();
    $key = base64_decode($v['key']);

    foreach (['J' => 10, 'M' => 11, 'C' => 12, 'K' => 13] as $name => $kind) {
        $e = EventCodec::decode(base64_decode($v['events'][$name]['base64']), $key, $v['networkId']);
        expect($e['kind'])->toBe($kind, $name)
            ->and($e['text'])->toBe($v['events'][$name]['event']['text']);
    }
    $join = EventCodec::decode(base64_decode($v['events']['J']['base64']), $key, $v['networkId']);
    expect($join['author'])->toBe(255)
        ->and(EventCodec::memberMacValid($join, str_repeat("\0", 32)))->toBeTrue();
});
