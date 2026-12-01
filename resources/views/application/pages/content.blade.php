<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    @if ($position === 1)
        <ul class="list small mt-2">
            <li class="list-item"><span class="icon-wrap tone-accent"><x-icon name="clock" /></span><span>About 10 minutes. Your answers are saved after every page, so you can stop and come back with the same link.</span></li>
            <li class="list-item"><span class="icon-wrap tone-accent"><x-icon name="lock" /></span><span>Your information is encrypted and only used for this background check.</span></li>
            <li class="list-item"><span class="icon-wrap tone-accent"><x-icon name="file" /></span><span>Have ready: your Social Security number, your address, and the details the searches need (for example employers or schools).</span></li>
        </ul>
    @endif
    @include('application._nav', ['label' => $position === 1 ? 'Start' : 'Continue'])
</form>
