@props(['status'])
<span class="badge {{ ['active' => 'badge-completed', 'draft' => 'badge-info', 'retired' => ''][$status] ?? '' }}">{{ ['active' => 'Active', 'draft' => 'Draft', 'retired' => 'Retired'][$status] ?? ucfirst($status) }}</span>
