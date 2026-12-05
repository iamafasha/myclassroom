<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The web-address part people may type for a class, course or module. Whatever they
 * type is tidied into one ("My Class!" → "my-class"); left empty, it comes from the title.
 */
class Slug
{
    public static function normalize(?string $value): string
    {
        return Str::slug((string) $value);
    }

    /**
     * Rules for an already-normalized slug. Empty is allowed (made from the title).
     *
     * @param  array<string, mixed>  $where  extra columns the slug is unique within, e.g. ['course_id' => 3]
     */
    public static function rules(string $table, $ignoreId = null, array $where = []): array
    {
        $unique = Rule::unique($table, 'slug')->ignore($ignoreId);

        foreach ($where as $column => $value) {
            $unique->where($column, $value);
        }

        return ['nullable', 'string', 'max:100', 'not_regex:/^\d+$/', $unique];
    }

    public static function messages(string $field, string $what = 'address'): array
    {
        return [
            "$field.not_regex" => 'The web address needs at least one letter.',
            "$field.unique" => "That web address is already taken. Try another.",
            "$field.max" => 'Keep the web address under 100 characters.',
        ];
    }
}
