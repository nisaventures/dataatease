@php $tone = ['finished' => 'badge-completed', 'running' => 'badge-ongoing', 'failed' => 'badge-requested', 'rolled_back' => ''][$run->status] ?? ''; @endphp
<span class="badge {{ $tone }}">{{ ['finished' => 'Finished', 'running' => 'Running', 'failed' => 'Failed', 'rolled_back' => 'Rolled back'][$run->status] ?? $run->status }}</span>
