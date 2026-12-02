<?php

namespace App\Services;

use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Staff quality and productivity (OP-23c), from the per-search attribution
 * log (search_activity):
 *
 *  - Completed: searches the person completed in the period, by search type.
 *  - Reopened later: of those, how many were reopened after they completed them.
 *  - Corrected later: of those, how many had findings edited or deleted after
 *    they completed them.
 *  - Corrections made: edits the person made to findings that were already
 *    completed (theirs or someone else's).
 *  - Average business days: from the applicant's submission to their completion.
 *
 * Super Admin only; never shown to clients.
 */
class StaffQuality
{
    /** One row per completion in the period, with what happened afterwards. */
    public function completions(CarbonImmutable $from, CarbonImmutable $until, ?int $staffId = null): Collection
    {
        $rows = DB::table('search_activity as a')
            ->join('order_searches as s', 's.id', '=', 'a.order_search_id')
            ->join('orders as o', 'o.id', '=', 's.order_id')
            ->where('a.action', 'completed')->whereNotNull('a.staff_user_id')
            ->whereBetween('a.created_at', [$from, $until])
            ->when($staffId, fn ($q) => $q->where('a.staff_user_id', $staffId))
            ->orderBy('a.created_at')
            ->get(['a.id', 'a.order_search_id', 'a.staff_user_id', 'a.created_at', 's.product_id', 'o.requested_at', 'o.reference', 'o.uuid']);

        $later = DB::table('search_activity')->whereIn('order_search_id', $rows->pluck('order_search_id')->unique())
            ->whereIn('action', ['reopened', 'edited', 'deleted'])->orderBy('created_at')
            ->get(['order_search_id', 'action', 'note', 'staff_user_id', 'created_at'])->groupBy('order_search_id');

        return $rows->map(function ($r) use ($later) {
            $r->created_at = CarbonImmutable::parse($r->created_at);
            $after = ($later[$r->order_search_id] ?? collect())->filter(fn ($a) => CarbonImmutable::parse($a->created_at)->gt($r->created_at));
            $r->reopen = $after->firstWhere('action', 'reopened');
            $r->correction = $after->first(fn ($a) => in_array($a->action, ['edited', 'deleted'], true));
            $r->days = $r->requested_at ? BusinessDays::between(CarbonImmutable::parse($r->requested_at), $r->created_at) : null;

            return $r;
        });
    }

    /** Edits to already-completed findings, per staff member, in the period. */
    public function correctionsMade(CarbonImmutable $from, CarbonImmutable $until, ?int $staffId = null): Collection
    {
        $edits = DB::table('search_activity')->whereIn('action', ['edited', 'deleted'])->whereNotNull('staff_user_id')
            ->whereBetween('created_at', [$from, $until])
            ->when($staffId, fn ($q) => $q->where('staff_user_id', $staffId))
            ->get(['id', 'order_search_id', 'staff_user_id', 'created_at']);

        $completed = DB::table('search_activity')->where('action', 'completed')->whereIn('order_search_id', $edits->pluck('order_search_id')->unique())
            ->get(['order_search_id', 'created_at'])->groupBy('order_search_id');

        // Only edits made after the search had been completed at least once.
        return $edits->filter(fn ($e) => ($completed[$e->order_search_id] ?? collect())->contains(fn ($c) => $c->created_at < $e->created_at))
            ->countBy('staff_user_id');
    }

    /** The table on the Staff quality page. */
    public function summary(CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        $completions = $this->completions($from, $until)->groupBy('staff_user_id');
        $made = $this->correctionsMade($from, $until);
        $staff = DB::table('staff_users')->whereIn('id', $completions->keys()->merge($made->keys())->unique())->orderBy('name')->get(['id', 'name', 'email', 'is_active']);
        $products = DB::table('products')->pluck('name', 'id');

        return $staff->map(function ($s) use ($completions, $made, $products) {
            $rows = $completions[$s->id] ?? collect();

            return [
                'staff' => $s,
                'completed' => $rows->count(),
                'by_type' => $rows->countBy('product_id')->sortDesc()->mapWithKeys(fn ($n, $id) => [$products[$id] ?? 'Search #'.$id => $n]),
                'reopened' => $rows->filter(fn ($r) => $r->reopen)->count(),
                'corrected' => $rows->filter(fn ($r) => $r->correction)->count(),
                'reopen_rate' => Insights::rate($rows->filter(fn ($r) => $r->reopen || $r->correction)->count(), $rows->count()),
                'corrections_made' => $made[$s->id] ?? 0,
                'avg_days' => Insights::avg($rows->pluck('days')),
            ];
        })->sortByDesc('completed')->values();
    }

    /** One staff member: figures by search type and the searches reopened or corrected afterwards. */
    public function detail(int $staffId, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $rows = $this->completions($from, $until, $staffId);
        $products = DB::table('products')->pluck('name', 'id');

        return [
            'completed' => $rows->count(),
            'reopened' => $rows->filter(fn ($r) => $r->reopen)->count(),
            'corrected' => $rows->filter(fn ($r) => $r->correction)->count(),
            'corrections_made' => $this->correctionsMade($from, $until, $staffId)[$staffId] ?? 0,
            'avg_days' => Insights::avg($rows->pluck('days')),
            'by_type' => $rows->groupBy('product_id')->map(fn (Collection $r, $id) => [
                'name' => $products[$id] ?? 'Search #'.$id,
                'completed' => $r->count(),
                'reopened' => $r->filter(fn ($x) => $x->reopen)->count(),
                'corrected' => $r->filter(fn ($x) => $x->correction)->count(),
                'avg_days' => Insights::avg($r->pluck('days')),
            ])->sortByDesc('completed')->values(),
            'issues' => $rows->filter(fn ($r) => $r->reopen || $r->correction)->map(fn ($r) => [
                'reference' => $r->reference, 'uuid' => $r->uuid, 'search' => $products[$r->product_id] ?? '',
                'completed_at' => $r->created_at,
                'what' => $r->reopen ? 'Reopened' : 'Findings corrected',
                'when' => CarbonImmutable::parse(($r->reopen ?? $r->correction)->created_at),
                'reason' => ($r->reopen ?? $r->correction)->note,
            ])->sortByDesc('when')->values(),
            'daily' => $rows->countBy(fn ($r) => $r->created_at->format('Y-m-d')),
        ];
    }
}
