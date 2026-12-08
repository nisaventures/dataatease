<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Built-in reference list of high schools, colleges and universities used to
 * suggest school names on the applicant form. Applicants may still type a
 * school that is not listed.
 */
class School extends Model
{
    public $timestamps = false;

    protected $fillable = ['kind', 'name', 'city', 'state', 'country_code', 'search'];

    public static function searchText(?string $name, ?string $city, ?string $state): string
    {
        // Punctuation is ignored so "St. Pius" finds "St Pius" and "Jr./Sr." finds "Jr Sr".
        $text = preg_replace(['/[.,\'’()&]/u', '/[-\/]/'], ['', ' '], "{$name} {$city} {$state}");
        $text = mb_strtolower(trim(preg_replace('/\s+/', ' ', $text)));

        return mb_substr($text, 0, 500);
    }

    /**
     * Schools whose name (or city and state) contain every word typed.
     * Names that start with the text come first, then the chosen country.
     *
     * @return Collection<int, School>
     */
    public static function suggest(string $query, ?string $country = null, int $limit = 8): Collection
    {
        // Wildcard characters are dropped rather than escaped (SQLite and MySQL escape differently).
        $words = array_slice(array_filter(explode(' ', str_replace(['%', '_', '\\'], '', self::searchText($query, null, null)))), 0, 6);
        if (! $words) {
            return new Collection;
        }

        $q = static::query();
        foreach ($words as $word) {
            $q->where('search', 'like', '%'.$word.'%');
        }
        $q->orderByRaw('CASE WHEN search LIKE ? THEN 0 WHEN search LIKE ? THEN 1 ELSE 2 END', [implode(' ', $words).'%', $words[0].' %']);
        if ($country) {
            $q->orderByRaw('CASE WHEN country_code = ? THEN 0 ELSE 1 END', [strtoupper($country)]);
        }

        return $q->orderBy('name')->limit($limit)->get();
    }

    /** "Lincoln High School · Omaha, NE" or "University of Toronto · Ontario, Canada". */
    public function label(): string
    {
        $place = collect([$this->city, $this->state, $this->country_code !== 'US' ? (Country::find($this->country_code)?->name ?? $this->country_code) : null])
            ->filter()->implode(', ');

        return $place ? "{$this->name} · {$place}" : $this->name;
    }
}
