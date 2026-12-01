@if (session('status'))
    <div class="toasts" role="status" aria-live="polite">
        <div class="toast glass">
            <x-icon name="check-circle" class="icon" />
            <span>{{ session('status') }}</span>
        </div>
    </div>
@endif
