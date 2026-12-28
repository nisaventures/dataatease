@foreach ($rightsPages as $page)
    <div class="page-break notice"><img src="{{ $page }}" alt="A Summary of Your Rights Under the Fair Credit Reporting Act, page {{ $loop->iteration }}"></div>
@endforeach
