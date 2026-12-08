<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    @if ($position === 1)
        <ul class="list small mt-2">
            <li class="list-item"><span class="icon-wrap tone-accent"><x-icon name="clock" /></span><span>This form takes about 10 minutes to complete. Your answers are saved after each page, so you can stop and return later using the same link.</span></li>
            <li class="list-item"><span class="icon-wrap tone-accent"><x-icon name="lock" /></span><span>Your information is encrypted and used only for this Employment Screening.</span></li>
            <li class="list-item"><span class="icon-wrap tone-accent"><x-icon name="file" /></span><span>Please have the following ready: your Social Security number, your address, and the details required for the searches (for example, employers or schools).</span></li>
        </ul>
    @endif
    @include('application._nav', ['label' => $position === 1 ? 'Start' : 'Continue'])
</form>
