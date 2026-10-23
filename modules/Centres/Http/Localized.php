<?php

namespace Modules\Centres\Http;

/** Validation for a {ar?, fr?, en?} text the manager writes in any of the three languages. */
final class Localized
{
    /** @return array<string, list<string>> */
    public static function rules(string $field, int $max, bool $required): array
    {
        return [
            $field => [$required ? 'required' : 'nullable', 'array:ar,fr,en', $required ? 'min:1' : 'nullable'],
            "{$field}.*" => ['nullable', 'string', "max:{$max}"],
        ];
    }

    /** Drops empty languages; null when nothing is left. @return array<string, string>|null */
    public static function clean(?array $value): ?array
    {
        $kept = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $value ?? []), fn ($v) => $v !== '');

        return $kept === [] ? null : $kept;
    }
}
