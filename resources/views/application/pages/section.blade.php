<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}" novalidate>
    @csrf
    @include('application._fields', ['schema' => $page->schema()])
    @include('application._nav')
</form>
