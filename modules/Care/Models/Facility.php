<?php

namespace Modules\Care\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A place that can stabilise someone. Seeded from OpenStreetMap (ODbL), checked and completed by
 * the team in the admin. Never Google data.
 *
 * @property string $id
 * @property ?string $osm_ref
 * @property ?string $name_ar
 * @property ?string $name_fr
 * @property ?string $name_en
 * @property string $kind
 * @property float $latitude
 * @property float $longitude
 * @property ?string $phone
 * @property ?string $governorate
 * @property string $source
 * @property string $status
 * @property ?Carbon $checked_at
 * @property ?string $checked_by
 */
final class Facility extends Model
{
    use HasUlids, SoftDeletes;

    public const KINDS = ['emergency_24h', 'hospital', 'health_centre', 'clinic', 'civil_protection'];

    public const SOURCES = ['osm', 'team', 'ministry'];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'checked_at' => 'datetime'];
    }

    /** @return array{id: string, name: array{ar: ?string, fr: ?string, en: ?string}, kind: string, latitude: float, longitude: float, phone: ?string, governorate: ?string, checked: bool} */
    public function toFeed(): array
    {
        return [
            'id' => $this->id,
            'name' => ['ar' => $this->name_ar, 'fr' => $this->name_fr, 'en' => $this->name_en],
            'kind' => $this->kind,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'phone' => $this->phone,
            'governorate' => $this->governorate,
            'checked' => $this->checked_at !== null,
        ];
    }
}
