<p class="small muted mt-0">{{ ['week' => 'Last 8 weeks', 'month' => 'Last 12 months', 'ytd' => 'This year, by month', 'year' => 'Last 5 years'][$periods['orders']] }} · {{ number_format($ordersOverTime->sum('placed')) }} {{ str('order')->plural($ordersOverTime->sum('placed')) }}</p>
<x-chart :rows="$ordersOverTime" :bars="['placed' => 'Orders Placed']" summary="Orders placed per period." />
