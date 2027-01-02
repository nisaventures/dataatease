@if (session('status') || session('warning'))
    <div class="toasts" role="status" aria-live="polite">
        @if (session('status'))
            <div class="toast glass">
                <x-icon name="check-circle" class="icon" />
                <span>{{ session('status') }}</span>
            </div>
        @endif
    </div>
@endif
@include('partials.permission-denied')
