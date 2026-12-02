<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A user's saved filters for a list page (Section 13 "Saved filters and views"). Personal, not audited. */
class SavedView extends Model
{
    /** page key => [user morph alias, list route] */
    public const PAGES = [
        'cases' => ['staff_user', 'ops.cases.index'],
        'activity' => ['staff_user', 'ops.activity.index'],
        'invoices' => ['staff_user', 'ops.billing.invoices'],
        'portal-orders' => ['client_user', 'portal.orders.index'],
    ];

    public const MAX_PER_PAGE = 20;

    /** Query parameters never stored in a view. */
    private const IGNORED = ['page', '_token', 'view'];

    protected $fillable = ['user_type', 'user_id', 'page', 'name', 'query', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function scopeFor(Builder $query, Model $user, string $page): Builder
    {
        return $query->where('user_type', $user->getMorphClass())->where('user_id', $user->getKey())->where('page', $page);
    }

    public function url(): string
    {
        return route(self::PAGES[$this->page][1]).($this->query !== '' ? '?'.$this->query : '');
    }

    /** Normalise a query string: drop paging and empty values, sort keys so equal filters compare equal. */
    public static function normalise(string|array $query): string
    {
        if (is_string($query)) {
            parse_str(ltrim($query, '?'), $query);
        }
        $query = array_diff_key($query, array_flip(self::IGNORED));
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '' && $v !== []);
        ksort($query);

        return http_build_query($query);
    }

    /** Opening a list with no filters goes to the user's default view, if they chose one. */
    public static function defaultRedirect(Request $request, ?Model $user, string $page): ?RedirectResponse
    {
        if (! $user || $request->query() !== []) {
            return null;
        }
        $default = self::query()->for($user, $page)->where('is_default', true)->first();

        return $default && $default->query !== '' ? redirect()->to($default->url()) : null;
    }
}
