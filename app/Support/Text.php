<?php

namespace App\Support;

/** Small text helpers for wording shown to people. */
class Text
{
    /**
     * Replace {placeholders} in a text. A value that already ends with a
     * period ("Sample Client Inc.") does not get a second one when the
     * placeholder ends a sentence ("... for {company}.").
     *
     * @param  array<string, mixed>  $values  '{key}' => value
     */
    public static function fill(?string $text, array $values): string
    {
        $values = array_map(fn ($v) => (string) $v, $values);
        $first = [];
        foreach ($values as $key => $value) {
            if (str_ends_with($value, '.')) {
                $first[$key.'.'] = $value;
            }
        }

        return strtr(strtr((string) $text, $first), $values);
    }

    /** A name at the end of a sentence: "Sample Client Inc." stays as is, "Acme" becomes "Acme.". */
    public static function sentenceEnd(?string $name): string
    {
        $name = (string) $name;

        return str_ends_with($name, '.') ? $name : $name.'.';
    }

    /** US state codes as names in a list: ['CA', 'MN', 'OK'] → "California, Minnesota and Oklahoma". */
    public static function stateList(array $codes): string
    {
        $names = array_map(fn ($c) => config("screening.us_states.{$c}", $c), array_values($codes));
        $last = array_pop($names);

        return $names ? implode(', ', $names).' and '.$last : (string) $last;
    }
}
