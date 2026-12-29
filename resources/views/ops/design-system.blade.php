<x-layouts.ops title="Design System" heading="Liquid Glass Design System">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.dashboard') }}">Dashboard</a> <span>/</span> <span>Design System</span></div>
            <h1>Liquid Glass</h1>
            <p>Reusable components shared by the Operations Console, Client Portal and Applicant form. Glass is for navigation; data sits on solid surfaces.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('ops.design-system.applicant') }}" class="btn"><x-icon name="form" /> Applicant Preview</a>
            <button type="button" class="btn btn-primary" data-modal-open="demo-modal"><x-icon name="plus" /> Open a Modal</button>
        </div>
    </div>

    <div class="tabs" role="tablist" aria-label="Design system sections">
        <button class="tab" role="tab" aria-selected="true" aria-controls="ds-foundations" id="t1">Foundations</button>
        <button class="tab" role="tab" aria-selected="false" aria-controls="ds-components" id="t2">Components</button>
        <button class="tab" role="tab" aria-selected="false" aria-controls="ds-data" id="t3">Data Display</button>
    </div>

    {{-- Foundations --}}
    <div class="tab-panel stack" id="ds-foundations" role="tabpanel" aria-labelledby="t1">
        <section class="card">
            <div class="card-header"><h3>Color</h3></div>
            <div class="card-body grid grid-4">
                @foreach (['grad' => 'Brand gradient (#FF5757 → #D4418E → #9B27B0)', 'accent' => 'Accent magenta #D4418E', 'success' => 'Completed', 'warning' => 'Ongoing', 'danger' => 'Requested / record found', 'info' => 'Information (violet)', 'surface' => 'Solid surface (tables, data)', 'glass' => 'Glass surface (cards, chrome)'] as $key => $label)
                    <div><div class="swatch swatch-bg-{{ $key }}"></div><div class="small mt-1">{{ $label }}</div></div>
                @endforeach
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Typography</h3><span class="muted small">Inter (self-hosted), as on dataatease.com</span></div>
            <div class="card-body stack">
                <h1><span class="gtxt">Hire with certainty.</span> Page title · 30 / Bold</h1>
                <div class="eyebrow mb-0">Eyebrow label · 12 / Semibold / uppercase</div>
                <h2>Section Title · 22 / Bold</h2>
                <h3>Card Title · 17 / Semibold</h3>
                <p class="mb-0">Body text · 15 / Regular. Employment Screenings are processed by Data At Ease staff and reported securely.</p>
                <p class="small muted mb-0">Secondary text · 13 / Regular</p>
                <p class="mb-0"><code>Monospace · Reference numbers, codes</code></p>
            </div>
        </section>
    </div>

    {{-- Components --}}
    <div class="tab-panel stack" id="ds-components" role="tabpanel" aria-labelledby="t2" hidden>
        <section class="card">
            <div class="card-header"><h3>Buttons</h3></div>
            <div class="card-body row">
                <button class="btn btn-primary" type="button">Primary</button>
                <button class="btn" type="button">Secondary</button>
                <button class="btn btn-ghost" type="button">Ghost</button>
                <button class="btn btn-danger" type="button">Danger</button>
                <button class="btn btn-sm" type="button">Small</button>
                <button class="btn btn-lg btn-primary" type="button">Large</button>
                <button class="btn btn-icon" type="button" aria-label="Search"><x-icon name="search" /></button>
                <button class="btn is-loading" type="button">Saving</button>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Status and Badges</h3></div>
            <div class="card-body row">
                <x-status-badge status="invited" />
                <x-status-badge status="requested" />
                <x-status-badge status="ongoing" />
                <x-status-badge status="completed" />
                <span class="badge badge-info">Draft</span>
                <span class="flag"><x-icon name="flag" class="icon" /> Record found</span>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Form Controls</h3></div>
            <div class="card-body grid grid-2">
                <div>
                    <x-field name="ds_name" label="Full Legal Name" required hint="As shown on a government-issued ID." />
                    <x-field name="ds_country" label="Country" type="select">
                        <option>United States</option><option>Canada</option><option>India</option>
                    </x-field>
                    <x-field name="ds_password" label="Password" type="password" />
                </div>
                <div>
                    <x-field name="ds_zip" label="ZIP Code" inputmode="numeric" hint="City and state are filled in automatically." />
                    <x-field name="ds_date" id="ds-date" label="Date" type="date" hint="Type it, or choose it from the calendar." />
                    <x-field name="ds_month" id="ds-month" label="Month" type="month" hint="Month and year only." />
                    <x-field name="ds_notes" label="Instructions for Data At Ease" type="textarea" />
                    <label class="check"><input type="checkbox" checked> Currently working here</label>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Alerts, Menus and Appearance</h3></div>
            <div class="card-body">
                <div class="alert alert-info"><x-icon name="info" /> <span>Information alert for helpful context.</span></div>
                <div class="alert alert-success"><x-icon name="check-circle" /> <span>Search completed and report generated.</span></div>
                <div class="alert alert-warning"><x-icon name="alert" /> <span>The applicant has not finished the form.</span></div>
                <div class="alert alert-danger"><x-icon name="alert" /> <span>A record was found. Review before completing.</span></div>
                <div class="row mt-2">
                    <div class="dropdown">
                        <button type="button" class="btn" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false">Actions <x-icon name="chevron-down" /></button>
                        <div class="menu glass glass-strong" role="menu">
                            <button type="button" class="menu-item" role="menuitem"><x-icon name="download" /> Download Report</button>
                            <button type="button" class="menu-item" role="menuitem"><x-icon name="refresh" /> Reopen Search</button>
                            <div class="menu-sep"></div>
                            <button type="button" class="menu-item" role="menuitem"><x-icon name="upload" /> Upload Replacement PDF</button>
                        </div>
                    </div>
                    <button type="button" class="btn" data-toast-demo>Show a Toast</button>
                    @include('partials.theme-switch')
                </div>
            </div>
        </section>
    </div>

    {{-- Data display --}}
    <div class="tab-panel stack" id="ds-data" role="tabpanel" aria-labelledby="t3" hidden>
        <div class="table-wrap">
            <div class="table-toolbar">
                <strong>Searches on a case (sample data)</strong>
                <div class="segmented" role="group" aria-label="Filter">
                    <button type="button" aria-pressed="true">All</button>
                    <button type="button" aria-pressed="false">Ongoing</button>
                    <button type="button" aria-pressed="false">Completed</button>
                </div>
            </div>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Search</th><th>Status</th><th>Result</th><th>Completed By</th><th class="text-right">Business Days</th></tr></thead>
                    <tbody>
                        <tr><td class="cell-primary">Education verification<span class="cell-sub">State University · B.S.</span></td><td><x-status-badge status="completed" /></td><td>Verified</td><td>Staff A · Dec 3</td><td class="text-right">2</td></tr>
                        <tr><td class="cell-primary">Employment verification<span class="cell-sub">2 employers</span></td><td><x-status-badge status="ongoing" /></td><td class="muted">In progress</td><td class="muted">Staff B</td><td class="text-right">3</td></tr>
                        <tr><td class="cell-primary">County criminal, 7 years<span class="cell-sub">Fulton County, GA</span></td><td><x-status-badge status="completed" /></td><td><span class="flag"><x-icon name="flag" class="icon" /> Record found</span></td><td>Staff C · Dec 4</td><td class="text-right">3</td></tr>
                        <tr><td class="cell-primary">OIG exclusion list</td><td><x-status-badge status="requested" /></td><td class="muted">Not started</td><td class="muted">Unassigned</td><td class="text-right">1</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid grid-2">
            <section class="card">
                <div class="card-header"><h3>Timeline</h3></div>
                <div class="card-body">
                    <ul class="timeline small">
                        <li><strong>Order placed</strong> by Client Manager<div class="muted xsmall">Dec 1 · 9:14 AM</div></li>
                        <li><strong>Applicant submitted the form</strong><div class="muted xsmall">Dec 1 · 4:02 PM</div></li>
                        <li><strong>Moved to Ongoing</strong> by Staff A<div class="muted xsmall">Dec 2 · 8:30 AM</div></li>
                    </ul>
                </div>
            </section>
            <section class="card">
                <div class="card-body empty">
                    <x-icon name="inbox" />
                    <h3>Nothing in This Queue</h3>
                    <p>Empty states explain what will appear here and what to do next.</p>
                </div>
            </section>
        </div>
    </div>

    <dialog class="modal" id="demo-modal" aria-labelledby="demo-modal-title">
        <div class="modal-header"><h3 id="demo-modal-title">Reopen This Search?</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
        <div class="modal-body">
            <p>The search returns to Ongoing and the case follows. A reason is required and is recorded in the audit history.</p>
            <x-field name="ds_reason" label="Reason" type="textarea" required />
        </div>
        <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="button" class="btn btn-primary" data-modal-close>Reopen Search</button></div>
    </dialog>
</x-layouts.ops>
