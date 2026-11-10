<?php

namespace Modules\Reviews\Services;

use Illuminate\Support\Facades\DB;
use Modules\Reviews\Contracts\Ratings;

final class EloquentRatings implements Ratings
{
    public function for(string $subjectType, array $ids): array
    {
        $rows = DB::table('ratings')->where('subject_type', $subjectType)->whereIn('subject_id', $ids)->get()->keyBy('subject_id');
        $min = (int) config('reviews.min_ratings');
        $place = ! in_array($subjectType, ['organiser', 'series'], true);
        $out = [];
        foreach ($ids as $id) {
            $row = $rows[$id] ?? null;
            $count = (int) ($row->stars_count ?? 0);
            $out[$id] = [
                'average' => $count >= $min ? round((int) $row->stars_sum / $count, 1) : null,
                'ratings' => $count,
                'reviews' => (int) ($row->reviews_listed ?? 0),
                'went' => $place ? (int) ($row->went ?? 0) : null,
            ];
        }

        return $out;
    }
}
