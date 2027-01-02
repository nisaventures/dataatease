{{-- Round 27: shown on the page the user came from when they opened something their role does not allow. --}}
@if ($deniedArea = session(\App\Support\PermissionDenied::SESSION_KEY))
    <dialog class="modal modal-notice" id="permission-denied" data-open-on-load aria-labelledby="permission-denied-title" aria-describedby="permission-denied-text">
        <div class="modal-body notice-body">
            <span class="notice-icon" aria-hidden="true"><x-icon name="lock" /></span>
            <h3 id="permission-denied-title">You Do Not Have Permission</h3>
            <p id="permission-denied-text">Contact {{ $deniedArea === 'ops' ? 'management' : 'your company administrator' }} if you need access.</p>
        </div>
        <div class="modal-footer notice-footer"><button type="button" class="btn btn-primary" data-modal-close autofocus>OK</button></div>
    </dialog>
@endif
