<?php

namespace Modules\Reviews\Contracts;

/** Approved ratings of organisers and places, as other modules (feeds, cards) show them. */
interface Ratings
{
    public const SUBJECTS = ['organiser', 'spot', 'trail', 'centre'];

    /**
     * `average` is null until the subject has `reviews.min_ratings` ratings. `went` is null for
     * organisers (their card already carries campersJoined). Every id is a key.
     *
     * @param  list<string>  $ids
     * @return array<string, array{average: ?float, ratings: int, reviews: int, went: ?int}>
     */
    public function for(string $subjectType, array $ids): array;
}
