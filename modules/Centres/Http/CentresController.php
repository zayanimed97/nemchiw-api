<?php

namespace Modules\Centres\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Centres\Services\ManagedCentrePresenter;
use Modules\Media\Contracts\PlacePhotos;
use Modules\Reviews\Contracts\Ratings;
use Modules\Shared\Places\PlaceKind;
use Modules\Shared\Places\SyncFeed;

final class CentresController
{
    public function __invoke(Request $request, PlacePhotos $photos, Ratings $ratings, CentreListing $listing): JsonResponse
    {
        return SyncFeed::respond($request, Centre::withTrashed(), function (Collection $centres) use ($request, $photos, $ratings, $listing) {
            $ids = $centres->modelKeys();
            $hashes = $photos->hashesFor(PlaceKind::CENTRE, $ids);
            $rated = $ratings->for(PlaceKind::CENTRE, $ids);
            $options = StayOption::query()->whereIn('centre_id', $ids)->orderBy('position')->orderBy('created_at')->get()->groupBy('centre_id');
            $extras = CentreExtra::query()->whereIn('centre_id', $ids)->orderBy('position')->orderBy('created_at')->get()->groupBy('centre_id');

            return $centres->map(fn (Centre $centre) => (new CentreResource($centre, $hashes[$centre->id] ?? [], $rated[$centre->id], [
                'bookable' => $listing->bookable($centre->id),
                'options' => ($options[$centre->id] ?? collect())->map(fn (StayOption $o) => ManagedCentrePresenter::option($o))->values()->all(),
                'extras' => ($extras[$centre->id] ?? collect())->map(fn (CentreExtra $e) => ManagedCentrePresenter::extra($e) + ['limited' => $e->stock !== null])->values()->all(),
            ]))->resolve($request))->all();
        });
    }
}
