{{--
    Dashboard widgets (round 25). Expects $widgets (DashboardLayout), $widgetDir ("ops.widgets" or "portal.widgets"),
    $layoutUrl (null = read-only, e.g. the "View as client" preview) and the data the widget views use.
    Each widget: drag the grip to move it, drag the right edge, bottom edge or corner to resize, and collapse it with the arrow.
--}}
<div class="dash-grid dashboard-titles" @if ($layoutUrl) data-dashboard="{{ $layoutUrl }}" @endif>
    @foreach ($widgets as $w)
        @continue($w['hidden'])
        @php $movable = $layoutUrl && ! ($w['locked'] ?? false); @endphp
        <section class="card widget span-c{{ $w['cols'] }} {{ $w['key'] === 'status' ? 'widget-plain' : '' }} {{ $w['collapsed'] ? 'is-collapsed' : '' }} {{ ($w['locked'] ?? false) ? 'is-locked' : '' }}"
                 id="{{ $w['key'] }}-widget" data-widget="{{ $w['key'] }}" @if ($w['locked'] ?? false) data-widget-locked @endif data-cols="{{ $w['cols'] }}" @if ($w['height']) data-height="{{ $w['height'] }}" @endif aria-labelledby="{{ $w['key'] }}-title">
            <div class="card-header widget-head">
                @if ($movable)<button type="button" class="widget-grip" data-widget-grip draggable="true" aria-label="Move {{ $w['title'] }} (or use the arrow keys)" title="Drag to move"><x-icon name="menu" /></button>@endif
                @if ($movable)<button type="button" class="widget-collapse" data-widget-collapse aria-expanded="{{ $w['collapsed'] ? 'false' : 'true' }}" aria-controls="{{ $w['key'] }}-body" aria-label="{{ $w['collapsed'] ? 'Expand' : 'Collapse' }} {{ $w['title'] }}"><x-icon name="chevron-down" /></button>@endif
                <h3 id="{{ $w['key'] }}-title">@if (view()->exists($widgetDir.'.'.$w['key'].'-title'))@include($widgetDir.'.'.$w['key'].'-title')@else{{ $w['title'] }}@endif</h3>
                @if (view()->exists($widgetDir.'.'.$w['key'].'-tools'))<div class="widget-head-tools">@include($widgetDir.'.'.$w['key'].'-tools')</div>@endif
            </div>
            <div class="widget-body {{ $w['key'] === 'status' ? '' : 'card-body' }}" id="{{ $w['key'] }}-body" @if ($w['collapsed']) hidden @endif>
                @include($widgetDir.'.'.$w['key'])
            </div>
            @if ($movable)
                <span class="widget-resize widget-resize-x" data-widget-resize="x" title="Drag to make it wider or narrower" aria-hidden="true"></span>
                <span class="widget-resize widget-resize-y" data-widget-resize="y" title="Drag to make it taller or shorter; double-click for automatic height" aria-hidden="true"></span>
                <span class="widget-resize widget-resize-xy" data-widget-resize="xy" title="Drag to resize" aria-hidden="true"></span>
            @endif
        </section>
    @endforeach
    @if (collect($widgets)->every(fn ($w) => $w['hidden']))
        <section class="card span-c12"><div class="card-body empty"><x-icon name="dashboard" /><p>All widgets are hidden. Use Customize View to show some.</p></div></section>
    @endif
</div>

@if ($layoutUrl)
    <dialog class="modal" id="customize-dashboard" aria-labelledby="customize-title" @if (request()->boolean('customize')) data-open-on-load @endif>
        <form method="POST" action="{{ $layoutUrl }}">
            @csrf @method('PUT')
            <input type="hidden" name="customize" value="1">
            @foreach ($widgets as $w)@if ($w['locked'] ?? false)<input type="hidden" name="shown[]" value="{{ $w['key'] }}">@endif @endforeach
            <div class="modal-header"><h3 id="customize-title">Customize View</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body stack">
                <p class="small muted mt-0">Choose the widgets to show, their order (Up and Down) and how wide each one is. On the dashboard you can also drag a widget by its grip to move it, drag its edges to resize it, and collapse it with the arrow. Order Status always stays at the top.</p>
                <div class="customize-list" data-customize-list>
                    @foreach ($widgets as $w)
                        @continue($w['locked'] ?? false)
                        <div class="customize-row" data-customize-row>
                            <input type="hidden" name="order[]" value="{{ $w['key'] }}">
                            <span class="customize-move">
                                <button type="button" class="btn btn-ghost btn-icon btn-sm" data-customize-up aria-label="Move {{ $w['title'] }} up" title="Move up"><x-icon name="arrow-up" /></button>
                                <button type="button" class="btn btn-ghost btn-icon btn-sm" data-customize-down aria-label="Move {{ $w['title'] }} down" title="Move down"><x-icon name="arrow-down" /></button>
                            </span>
                            <label class="check customize-name"><input type="checkbox" name="shown[]" value="{{ $w['key'] }}" @checked(! $w['hidden'])> {{ $w['title'] }}</label>
                            <label class="sr-only" for="cols-{{ $w['key'] }}">Width of {{ $w['title'] }}</label>
                            <select id="cols-{{ $w['key'] }}" name="cols[{{ $w['key'] }}]" class="select select-sm">
                                @foreach ([3 => 'Quarter Width', 4 => 'One Third', 6 => 'Half Width', 8 => 'Two Thirds', 9 => 'Three Quarters', 12 => 'Full Width'] as $n => $label)
                                    <option value="{{ $n }}" @selected($w['cols'] === $n)>{{ $label }}</option>
                                @endforeach
                                @if (! in_array($w['cols'], [3, 4, 6, 8, 9, 12], true))<option value="{{ $w['cols'] }}" selected>Custom ({{ $w['cols'] }} of 12)</option>@endif
                            </select>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer row-between">
                <button type="submit" class="btn btn-ghost" form="reset-dashboard">Reset to Standard Layout</button>
                <div class="row"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
            </div>
        </form>
    </dialog>
    <form method="POST" action="{{ $layoutUrl }}/reset" id="reset-dashboard" data-confirm="Reset your dashboard to the standard layout?">@csrf</form>
@endif
