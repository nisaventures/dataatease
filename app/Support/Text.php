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

    /** Words kept in lower case inside a title (unless first or last). "as" and "by" are capitalized by house style. */
    private const MINOR = ['a', 'an', 'the', 'and', 'or', 'nor', 'but', 'of', 'to', 'in', 'on', 'at', 'for', 'per', 'via', 'vs', 'vs.', 'x', 'with', 'from', 'into', 'than'];

    /** Verb + particle pairs where the particle is capitalized: Sign In, Set Up, Roll Back. */
    private const PHRASAL = ['sign in', 'sign out', 'sign up', 'log in', 'log out', 'set up', 'check in', 'check out', 'roll back', 'turn on', 'turn off', 'back up', 'opt in', 'opt out', 'fill in', 'fill out', 'follow up', 'look up', 'top up', 'clean up', 'start over'];

    /**
     * House Title Case for headings, tabs, labels, buttons and names:
     * "School, college or university" → "School, College or University",
     * "ZIP / postal code" → "ZIP / Postal Code". Acronyms, numbers and words
     * with capitals inside (cPanel, Medi-Cal) are kept as written.
     */
    public static function title(?string $text): string
    {
        $text = (string) $text;
        // A question or a full sentence ("How long have you known the applicant?") keeps sentence case.
        if (preg_match('/\?\s*$/u', $text) || (preg_match('/\.\s*$/u', $text) && str_word_count($text) >= 4)) {
            return $text;
        }
        $tokens = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $words = array_keys(array_filter($tokens, fn ($t) => trim($t) !== ''));
        $count = count($words);
        foreach ($words as $n => $i) {
            $token = $tokens[$i];
            if (str_starts_with($token, '{') || str_starts_with($token, '&') || str_starts_with($token, '<')) {
                continue;
            }
            $prev = $n > 0 ? $tokens[$words[$n - 1]] : '';
            $first = $n === 0 || preg_match('/[:·–—(]$/u', $prev) || in_array($prev, ['·', '–', '—', '/'], true)
                || in_array(mb_strtolower(trim($prev, ',')).' '.mb_strtolower(trim($token, ',.?')), self::PHRASAL, true);
            $tokens[$i] = self::titleWord($token, (bool) $first, $n === $count - 1);
        }

        return str_replace('Data at Ease', 'Data At Ease', implode('', $tokens));
    }

    private static function titleWord(string $word, bool $first, bool $last): string
    {
        if (! preg_match('/^([^\pL]*)(.*?)([^\pL.]*)$/u', $word, $m) || $m[2] === '' || in_array(mb_strtolower($m[2]), ['e.g.', 'i.e.', 'etc.'], true)) {
            return $word;
        }
        $parts = preg_split('/([\/-])/u', $m[2], -1, PREG_SPLIT_DELIM_CAPTURE);
        $last_i = count($parts) - 1;
        foreach ($parts as $i => $part) {
            if ($part === '' || $part === '/' || $part === '-') {
                continue;
            }
            $parts[$i] = self::capitalize($part, $first && $i === 0, $last && $i === $last_i);
        }

        return $m[1].implode('', $parts).$m[3];
    }

    private static function capitalize(string $part, bool $first, bool $last): string
    {
        $rest = mb_substr($part, 1);
        if (preg_match('/\d/u', $part) || $rest !== mb_strtolower($rest) || str_contains($part, '@') || str_starts_with($part, 'http') || str_starts_with($part, '$')) {
            return $part; // acronyms, numbers, cPanel, Medi-Cal
        }
        $lower = mb_strtolower($part);
        if (in_array($lower, self::MINOR, true) && ! $first && ! $last) {
            return $lower;
        }

        return mb_strtoupper(mb_substr($part, 0, 1)).$rest;
    }

    /** " x2", " x3"… after the second and later time something happened; nothing the first time. */
    public static function times(int $count): string
    {
        return $count > 1 ? ' x'.$count : '';
    }

    /**
     * How many times each record's event had happened by then, oldest first:
     * [id => 1, 2, 3…] for records sharing the same key (for Text::times()).
     *
     * @param  iterable<object>  $records
     * @return array<int|string, int>
     */
    public static function occurrences(iterable $records, callable $key): array
    {
        $seen = [];
        $counts = [];
        foreach (collect($records)->sortBy('id') as $record) {
            $k = (string) $key($record);
            $counts[$record->id] = $seen[$k] = ($seen[$k] ?? 0) + 1;
        }

        return $counts;
    }
}
