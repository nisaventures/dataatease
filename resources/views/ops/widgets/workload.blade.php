@forelse ($workload as $row)
    <div class="row-between small mb-2"><span>{{ $row['staff']->name }}</span><span class="num">Open <strong>{{ $row['open'] }}</strong> · Completed this week <strong>{{ $row['completed_week'] }}</strong></span></div>
@empty
    <p class="muted mb-0">No searches assigned yet.</p>
@endforelse
