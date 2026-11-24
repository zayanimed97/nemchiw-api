<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Organisers\Actions\PurgeDecidedDocuments;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Organisers\Services\DuplicateFinder;
use Modules\Organisers\Support\DHash;

beforeEach(fn () => Storage::fake('local'));

/** A JPEG of a "document": coloured blocks placed by $seed, re-encoded at $quality and scaled by $scale. */
function paper(int $seed, int $quality = 85, float $scale = 1.0): string
{
    mt_srand($seed);
    $img = imagecreatetruecolor(600, 400);
    imagefill($img, 0, 0, imagecolorallocate($img, 240, 236, 225));
    for ($i = 0; $i < 14; $i++) {
        $c = imagecolorallocate($img, mt_rand(0, 200), mt_rand(0, 200), mt_rand(0, 200));
        $x = mt_rand(0, 520);
        $y = mt_rand(0, 340);
        imagefilledrectangle($img, $x, $y, $x + mt_rand(40, 200), $y + mt_rand(20, 120), $c);
    }
    if ($scale !== 1.0) {
        $img = imagescale($img, (int) (600 * $scale), (int) (400 * $scale));
    }
    ob_start();
    imagejpeg($img, null, $quality);

    return (string) ob_get_clean();
}

function sendPaper($test, $user, string $type, string $bytes): void
{
    $path = tempnam(sys_get_temp_dir(), 'paper').'.jpg';
    file_put_contents($path, $bytes);
    $test->withToken(tokenFor($user))->post("/api/v1/me/organiser-application/documents/{$type}", ['file' => new UploadedFile($path, "{$type}.jpg", 'image/jpeg', null, true)])->assertOk();
}

function applicationOf($user): OrganiserApplication
{
    return OrganiserApplication::query()->where('user_id', $user->id)->sole();
}

it('hashes a re-encoded, slightly smaller copy close to the original', function () {
    $a = tempnam(sys_get_temp_dir(), 'a');
    $b = tempnam(sys_get_temp_dir(), 'b');
    $c = tempnam(sys_get_temp_dir(), 'c');
    file_put_contents($a, paper(1));
    file_put_contents($b, paper(1, 60, 0.95));
    file_put_contents($c, paper(2));

    expect(DHash::distance(DHash::fromFile($a, 'image/jpeg'), DHash::fromFile($b, 'image/jpeg')))->toBeLessThanOrEqual(10)
        ->and(DHash::distance(DHash::fromFile($a, 'image/jpeg'), DHash::fromFile($c, 'image/jpeg')))->toBeGreaterThan(10);
});

it('flags the same file, and a look-alike copy, from another person', function () {
    $fathi = tripReady(['first_name' => 'Fathi']);
    $rania = tripReady(['first_name' => 'Rania']);
    sendPaper($this, $fathi, 'licence', paper(1));
    sendPaper($this, $rania, 'licence', paper(1));
    sendPaper($this, $rania, 'insurance', paper(1, 60, 0.95));
    sendPaper($this, $rania, 'id_front', paper(3));

    $flags = collect(app(DuplicateFinder::class)->forApplication(applicationOf($rania)->id));

    expect($flags->pluck('type')->sort()->values()->all())->toBe(['insurance', 'licence'])
        ->and($flags->firstWhere('type', 'licence'))->toMatchArray(['how' => 'same_file', 'distance' => 0, 'otherType' => 'licence', 'otherUserId' => $fathi->id, 'otherFileExists' => true])
        ->and($flags->firstWhere('type', 'insurance')['how'])->toBe('look_alike');
});

it('never matches a person against their own documents', function () {
    $rania = tripReady();
    sendPaper($this, $rania, 'licence', paper(1));
    sendPaper($this, $rania, 'insurance', paper(1));

    expect(app(DuplicateFinder::class)->forApplication(applicationOf($rania)->id))->toBe([]);
});

it('still matches after the other application\'s files were deleted', function () {
    $fathi = tripReady();
    sendPaper($this, $fathi, 'licence', paper(1));
    applicationOf($fathi)->forceFill(['status' => 'rejected', 'decided_at' => now()->subDays(31)])->save();
    app(PurgeDecidedDocuments::class)();
    $rania = tripReady();
    sendPaper($this, $rania, 'licence', paper(1));

    $flag = app(DuplicateFinder::class)->forApplication(applicationOf($rania)->id)[0];
    expect($flag['how'])->toBe('same_file')->and($flag['otherFileExists'])->toBeFalse()->and($flag['otherStatus'])->toBe('rejected');
});
