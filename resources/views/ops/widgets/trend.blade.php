<p class="small muted mt-0">{{ $trendClient?->name ?? 'All clients' }} · {{ ['week' => 'Last 8 weeks', 'month' => 'Last 12 months', 'year' => 'Last 5 years'][$periods['trend']] }} · {{ number_format($trend->sum('placed')) }} {{ str('report')->plural($trend->sum('placed')) }}</p>
<x-chart :rows="$trend" :bars="['placed' => 'Reports Ordered']" summary="Reports ordered per period." />
