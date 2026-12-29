<?php

namespace App\Support;

use App\Models\Applicant;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/** Sorting for order lists (round 24): Client Portal Orders and the Work Queues. */
final class OrderSort
{
    public const PORTAL = ['newest' => 'Newest First', 'oldest' => 'Oldest First', 'status' => 'Status', 'applicant' => 'Applicant (A–Z)'];

    public const OPS = ['queue' => 'Queue Default', 'newest' => 'Newest First', 'oldest' => 'Oldest First', 'status' => 'Status', 'applicant' => 'Applicant (A–Z)', 'client' => 'Client (A–Z)'];

    /** Status in the order the work moves: waiting on the applicant first, completed last. */
    private const STATUS_ORDER = ['invited', 'requested', 'ongoing', 'completed', 'cancelled'];

    public static function apply(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            'oldest' => $query->orderBy('orders.id'),
            'status' => $query->orderByRaw('CASE orders.status '.collect(self::STATUS_ORDER)->map(fn ($s, $i) => "WHEN '{$s}' THEN {$i}")->implode(' ').' ELSE 9 END')->orderByDesc('orders.id'),
            'applicant' => $query->orderBy(Applicant::select('last_name')->whereColumn('applicants.id', 'orders.applicant_id'))
                ->orderBy(Applicant::select('first_name')->whereColumn('applicants.id', 'orders.applicant_id'))->orderByDesc('orders.id'),
            'client' => $query->orderBy(Company::select('name')->whereColumn('companies.id', 'orders.company_id'))->orderByDesc('orders.id'),
            default => $query->orderByDesc('orders.id'),
        };
    }
}
