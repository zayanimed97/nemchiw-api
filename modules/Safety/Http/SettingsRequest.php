<?php

namespace Modules\Safety\Http;

use Illuminate\Foundation\Http\FormRequest;

final class SettingsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'sharing' => ['sometimes', 'boolean'],
            'messageContact' => ['sometimes', 'boolean'],
            'familiesCanCall' => ['sometimes', 'boolean'],
            'contactLocale' => ['sometimes', 'in:ar,fr,en'],
        ];
    }

    /** @return array<string, bool|string> */
    public function columns(): array
    {
        $map = ['sharing' => 'sharing', 'messageContact' => 'message_contact', 'familiesCanCall' => 'families_can_call', 'contactLocale' => 'contact_locale'];
        $columns = [];
        foreach ($map as $field => $column) {
            if ($this->has($field)) {
                $columns[$column] = $field === 'contactLocale' ? (string) $this->input($field) : $this->boolean($field);
            }
        }

        return $columns;
    }
}
