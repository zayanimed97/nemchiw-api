<?php

namespace Modules\Centres\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Centres\Http\Localized;
use Modules\Centres\Models\AllocationRule;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Media\Contracts\PlacePhotos;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Places\PlaceKind;

/**
 * The manager's edits go live at once. Each changed field is logged in centre_edits for the
 * team, and the centre is touched so the feed sends it again.
 */
final class EditListing
{
    private const LISTING = [
        'description' => 'description', 'houseRules' => 'rules', 'checkinFrom' => 'checkin_from', 'checkoutBy' => 'checkout_by', 'entryFeeTnd' => 'entry_fee_tnd',
        'amenities' => 'amenities', 'activities' => 'activities', 'ownActivities' => 'own_activities',
    ];

    public function __construct(private readonly PlacePhotos $photos) {}

    public function listing(Centre $centre, string $userId, array $input): void
    {
        DB::transaction(function () use ($centre, $userId, $input) {
            foreach (self::LISTING as $key => $column) {
                if (! array_key_exists($key, $input)) {
                    continue;
                }
                $after = match ($key) {
                    'description', 'houseRules' => Localized::clean($input[$key]),
                    'amenities', 'activities', 'ownActivities' => array_values(array_unique($input[$key])),
                    'entryFeeTnd' => (int) $input[$key],
                    default => $input[$key],
                };
                if ($key === 'description' && $after === null) {
                    continue; // a centre always keeps a description
                }
                $this->log($centre, $userId, $key, $centre->{$column}, $after);
                $centre->{$column} = $after;
            }
            if (array_key_exists('photos', $input)) {
                $current = $this->photos->hashesFor(PlaceKind::CENTRE, [$centre->id])[$centre->id] ?? [];
                $wanted = array_values($input['photos']);
                foreach (array_diff($current, $wanted) as $hash) {
                    $this->photos->remove(PlaceKind::CENTRE, $centre->id, $hash);
                }
                $this->photos->reorder(PlaceKind::CENTRE, $centre->id, array_values(array_intersect($wanted, $current)));
                $this->log($centre, $userId, 'photos', $current, $wanted);
            }
            $centre->updated_at = now();
            $centre->save();
        });
    }

    public function option(Centre $centre, string $userId, array $input, ?string $id): void
    {
        $values = [
            'name' => Localized::clean($input['name']), 'included' => Localized::clean($input['included'] ?? null) ?? [],
            'unit' => $input['unit'], 'capacity' => $input['unit'] === StayOption::UNIT ? $input['capacity'] : null,
            'price_tnd' => $input['priceTnd'], 'default_allocation' => $input['defaultAllocation'],
            'breakfast_included' => (bool) ($input['breakfastIncluded'] ?? false),
        ];
        $this->save($centre, $userId, 'option', StayOption::class, $values + (isset($input['position']) ? ['position' => $input['position']] : []), $id);
    }

    public function extra(Centre $centre, string $userId, array $input, ?string $id): void
    {
        $values = ['name' => Localized::clean($input['name']), 'price_tnd' => $input['priceTnd'], 'per' => $input['per'], 'stock' => $input['stock']];
        $this->save($centre, $userId, 'extra', CentreExtra::class, $values + (isset($input['position']) ? ['position' => $input['position']] : []), $id);
    }

    public function rule(Centre $centre, string $userId, array $input, ?string $id): void
    {
        $ids = StayOption::query()->where('centre_id', $centre->id)->pluck('id')->all();
        if ($input['optionIds'] !== null && array_diff($input['optionIds'], $ids) !== []) {
            throw new ApiException(ApiErrorCode::Validation, 'Unknown option');
        }
        $values = [
            'starts_on' => $input['startsOn'], 'ends_on' => $input['endsOn'], 'weekdays' => $input['weekdays'] === null ? null : array_values(array_unique($input['weekdays'])),
            'option_ids' => $input['optionIds'], 'places' => $input['places'], 'note' => $input['note'] ?? null,
        ];
        $this->save($centre, $userId, 'rule', AllocationRule::class, $values, $id);
    }

    /** @param class-string<StayOption|CentreExtra|AllocationRule> $model */
    public function remove(Centre $centre, string $userId, string $kind, string $model, string $id): void
    {
        DB::transaction(function () use ($centre, $userId, $kind, $model, $id) {
            $row = $model::query()->where('centre_id', $centre->id)->findOrFail($id);
            $this->log($centre, $userId, "{$kind}:{$id}", $row->attributesToArray(), null);
            $row->delete();
            $centre->touch();
        });
    }

    /** @param class-string<StayOption|CentreExtra|AllocationRule> $model */
    private function save(Centre $centre, string $userId, string $kind, string $model, array $values, ?string $id): void
    {
        DB::transaction(function () use ($centre, $userId, $kind, $model, $values, $id) {
            $row = $id === null ? new $model(['centre_id' => $centre->id]) : $model::query()->where('centre_id', $centre->id)->findOrFail($id);
            $before = $row->exists ? $row->only(array_keys($values)) : null;
            $row->fill($values)->save();
            $this->log($centre, $userId, "{$kind}:{$row->id}", $before, $row->only(array_keys($values)));
            $centre->touch();
        });
    }

    private function log(Centre $centre, string $userId, string $field, mixed $before, mixed $after): void
    {
        if ($before === $after) {
            return;
        }
        DB::table('centre_edits')->insert([
            'centre_id' => $centre->id, 'user_id' => $userId, 'field' => $field,
            'before' => $before === null ? null : json_encode($before), 'after' => $after === null ? null : json_encode($after),
            'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
    }
}
