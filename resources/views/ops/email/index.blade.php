<x-layouts.ops title="Email">
    <div class="page-header">
        <div>
            <h1>Email</h1>
            <p>How the platform sends invitations, password links and notifications. Settings live in the server's <code>.env</code> file.</p>
        </div>
        <div class="page-actions">
            <form method="POST" action="{{ route('ops.email.test') }}">@csrf<button type="submit" class="btn btn-primary"><x-icon name="mail" /> Send a test email to me</button></form>
        </div>
    </div>

    @if ($problem)
        <div class="alert alert-warning"><x-icon name="alert" /><span>{{ $problem }}</span></div>
    @else
        <div class="alert alert-success"><x-icon name="check-circle" /><span>Email sending is switched on. Use the test button to confirm delivery.</span></div>
    @endif

    <div class="grid grid-2">
        <section class="card">
            <div class="card-header"><h3>Current settings</h3></div>
            <div class="card-body">
                <table class="table">
                    <tbody>
                        <tr><td class="cell-primary">Sending method</td><td>{{ $mailer }}</td></tr>
                        @if ($mailer === 'smtp')
                            <tr><td class="cell-primary">Server</td><td>{{ $smtp['host'] }}:{{ $smtp['port'] }}</td></tr>
                            <tr><td class="cell-primary">Encryption</td><td>{{ $smtp['scheme'] ?: ((int) $smtp['port'] === 465 ? 'smtps (SSL)' : 'STARTTLS if offered') }}</td></tr>
                            <tr><td class="cell-primary">Username</td><td>{{ $smtp['username'] ?: '—' }}</td></tr>
                            <tr><td class="cell-primary">Password</td><td>{{ $smtp['password'] ? 'Set (hidden)' : 'Not set' }}</td></tr>
                        @endif
                        <tr><td class="cell-primary">From</td><td>{{ $from['name'] }} &lt;{{ $from['address'] }}&gt;</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Set up with a cPanel mailbox</h3></div>
            <div class="card-body small">
                <ol class="mt-0">
                    <li>cPanel → Email Accounts: create a mailbox, for example, <code>noreply@</code> on your domain.</li>
                    <li>Open <code>dataatease-app/.env</code> and set:
<pre class="consent-text mt-1">MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.yourdomain.com
MAIL_PORT=465
MAIL_USERNAME=noreply@yourdomain.com
MAIL_PASSWORD="the mailbox password"
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME="Data At Ease"</pre></li>
                    <li>The From address must be on the same domain as the mailbox, or emails land in spam.</li>
                    <li>Save the file, reload this page and send a test email.</li>
                </ol>
            </div>
        </section>
    </div>
</x-layouts.ops>
