@include('errors.page', ['code' => 403, 'icon' => 'lock', 'title' => 'You Do Not Have Permission',
    'message' => 'Contact '.(request()->is('ops', 'ops/*') ? 'management' : 'your company administrator').' if you need access.'])
