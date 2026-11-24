<?php

namespace Modules\Organisers\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Organisers\Models\OrganiserDocument;
use Modules\Organisers\Support\DHash;

/** Papers in an application that match another person's, as the admin's application page shows them. */
final class DuplicateFinder
{
    public const LOOK_ALIKE_BITS = 10;

    /** @return list<array{type: string, otherUserId: string, otherType: string, otherApplicationId: string, otherStatus: ?string, otherDecidedAt: ?string, how: 'same_file'|'look_alike', distance: int, otherFileExists: bool}> */
    public function forApplication(string $applicationId): array
    {
        $current = OrganiserDocument::query()->where('application_id', $applicationId)->pluck('id')->all();
        $mine = DB::table('organiser_document_prints')->whereIn('document_id', $current)->get();
        if ($mine->isEmpty()) {
            return [];
        }
        $userId = $mine->first()->user_id;
        $others = DB::table('organiser_document_prints')->where('user_id', '!=', $userId)->orderBy('created_at')->get();
        $flags = [];
        foreach ($mine as $print) {
            $best = null;
            foreach ($others as $other) {
                $distance = $print->sha256 === $other->sha256 ? 0 : DHash::distance($print->dhash, $other->dhash);
                if ($distance <= self::LOOK_ALIKE_BITS && ($best === null || $distance < $best[1])) {
                    $best = [$other, $distance];
                }
            }
            if ($best !== null) {
                [$other, $distance] = $best;
                $application = DB::table('organiser_applications')->where('id', $other->application_id)->first();
                $document = $other->document_id === null ? null : OrganiserDocument::query()->find($other->document_id);
                $flags[] = [
                    'type' => $print->type,
                    'otherUserId' => $other->user_id,
                    'otherType' => $other->type,
                    'otherApplicationId' => $other->application_id,
                    'otherStatus' => $application->status ?? null,
                    'otherDecidedAt' => $application->decided_at ?? null,
                    'how' => $print->sha256 === $other->sha256 ? 'same_file' : 'look_alike',
                    'distance' => $distance,
                    'otherFileExists' => $document !== null && Storage::disk(config('organisers.documents_disk'))->exists($document->path),
                ];
            }
        }

        return $flags;
    }
}
