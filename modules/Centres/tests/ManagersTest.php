<?php

use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Models\Centre;
use Modules\Organisers\Models\Organiser;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Shared\Errors\ApiException;

function linkError(Closure $link): ?string
{
    try {
        $link();
    } catch (ApiException $e) {
        return $e->error->value;
    }

    return null;
}

it('links one owner', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();

    app(LinkManager::class)->link($centre->id, $hedi->id);

    $managers = app(CentreManagers::class);
    expect($managers->ownerOf($centre->id))->toBe($hedi->id)
        ->and($managers->centreOf($hedi->id))->toBe($centre->id)
        ->and($managers->isManager($hedi->id))->toBeTrue();
});

it('refuses a certified organiser', function () {
    $centre = Centre::factory()->create();
    $momen = tripReady();
    Organiser::query()->create(['user_id' => $momen->id, 'certified_at' => now()]);

    expect(linkError(fn () => app(LinkManager::class)->link($centre->id, $momen->id)))->toBe('organiser_account');
});

it('refuses someone with an organiser application under way', function () {
    $centre = Centre::factory()->create();
    $sarra = tripReady();
    OrganiserApplication::query()->forceCreate(['user_id' => $sarra->id, 'status' => 'submitted', 'name' => 'Sarra', 'regions' => ['tunis'], 'experience_years' => 2]);

    expect(linkError(fn () => app(LinkManager::class)->link($centre->id, $sarra->id)))->toBe('organiser_account');
});

it('refuses a second centre for the same person', function () {
    [$first, $second] = Centre::factory()->count(2)->create();
    $hedi = tripReady();
    app(LinkManager::class)->link($first->id, $hedi->id);

    expect(linkError(fn () => app(LinkManager::class)->link($second->id, $hedi->id)))->toBe('already_managing');
});

it('refuses a second owner for the same centre', function () {
    $centre = Centre::factory()->create();
    [$first, $second] = [tripReady(), tripReady()];
    app(LinkManager::class)->link($centre->id, $first->id);

    expect(linkError(fn () => app(LinkManager::class)->link($centre->id, $second->id)))->toBe('centre_has_manager');
});

it('refuses an organiser application from a manager', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();
    app(LinkManager::class)->link($centre->id, $hedi->id);

    $this->withToken(tokenFor($hedi))->postJson('/api/v1/me/organiser-application', [
        'name' => 'Hedi', 'regions' => ['jendouba'], 'experienceYears' => 3, 'publicPhone' => '+21671000000',
    ])->assertStatus(409)->assertJsonPath('code', 'centre_manager');
});

it('unlinks', function () {
    $centre = Centre::factory()->create();
    $hedi = tripReady();
    app(LinkManager::class)->link($centre->id, $hedi->id);

    app(LinkManager::class)->unlink($centre->id);

    expect(app(CentreManagers::class)->ownerOf($centre->id))->toBeNull();
});

it('lists the new amenities and activities', function () {
    expect(Centre::AMENITIES)->toHaveCount(21)
        ->toContain('campfireWood', 'prayerSpace', 'beachAccess')
        ->and(Centre::ACTIVITIES)->toContain('hiking', 'gamesArea');
});
