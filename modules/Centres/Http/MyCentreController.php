<?php

namespace Modules\Centres\Http;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Centres\Actions\EditListing;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Models\AllocationRule;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Centres\Services\Availability;
use Modules\Centres\Services\ManagedCentrePresenter;
use Modules\Media\Contracts\PlacePhotos;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Places\PlaceKind;
use Modules\Shared\Support\Iso;

/** The centre a manager runs: read it, and edit everything campers read. */
final class MyCentreController
{
    private const REMOVABLE = ['options' => ['option', StayOption::class], 'extras' => ['extra', CentreExtra::class], 'rules' => ['rule', AllocationRule::class]];

    public function __construct(
        private readonly CentreManagers $managers,
        private readonly ManagedCentrePresenter $presenter,
        private readonly EditListing $edit,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $centreId = $this->managers->centreOf($this->userId($request));
        $centre = $centreId === null ? null : Centre::query()->find($centreId);

        return new JsonResponse(['centre' => $centre === null ? null : $this->presenter->present($centre), 'serverTime' => Iso::format(now())]);
    }

    public function nights(Request $request, Availability $availability): JsonResponse
    {
        $centre = $this->centre($request);
        $input = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'days' => ['required', 'integer', 'between:1,62']]);

        return new JsonResponse([
            'from' => $input['from'],
            'days' => $availability->nights($centre->id, CarbonImmutable::parse($input['from']), (int) $input['days']),
        ]);
    }

    public function listing(ListingRequest $request): JsonResponse
    {
        $centre = $this->centre($request);
        $this->edit->listing($centre, $this->userId($request), $request->validated());

        return $this->answer($centre);
    }

    public function option(OptionRequest $request, ?string $id = null): JsonResponse
    {
        $centre = $this->centre($request);
        $this->edit->option($centre, $this->userId($request), $request->validated(), $id);

        return $this->answer($centre);
    }

    public function extra(ExtraRequest $request, ?string $id = null): JsonResponse
    {
        $centre = $this->centre($request);
        $this->edit->extra($centre, $this->userId($request), $request->validated(), $id);

        return $this->answer($centre);
    }

    public function rule(RuleRequest $request, ?string $id = null): JsonResponse
    {
        $centre = $this->centre($request);
        $this->edit->rule($centre, $this->userId($request), $request->validated(), $id);

        return $this->answer($centre);
    }

    public function remove(Request $request, string $what, string $id): JsonResponse
    {
        $centre = $this->centre($request);
        [$kind, $model] = self::REMOVABLE[$what];
        $this->edit->remove($centre, $this->userId($request), $kind, $model, $id);

        return $this->answer($centre);
    }

    public function photo(Request $request, PlacePhotos $photos): JsonResponse
    {
        $centre = $this->centre($request);
        $request->validate(['photo' => ['required', 'file', 'max:5120']]);
        $photos->add(PlaceKind::CENTRE, $centre->id, (string) file_get_contents($request->file('photo')->getRealPath()));

        return $this->answer($centre);
    }

    private function centre(Request $request): Centre
    {
        $centreId = $this->managers->centreOf($this->userId($request));
        if ($centreId === null) {
            throw new ApiException(ApiErrorCode::NotCentreManager, 'Only the centre\'s manager can do this');
        }

        return Centre::query()->findOrFail($centreId);
    }

    private function answer(Centre $centre): JsonResponse
    {
        return new JsonResponse(['centre' => $this->presenter->present($centre->fresh()), 'serverTime' => Iso::format(now())]);
    }

    private function userId(Request $request): string
    {
        return (string) $request->user()->getAuthIdentifier();
    }
}
