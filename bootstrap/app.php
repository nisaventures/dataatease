<?php

use App\Http\Middleware\ApplicantSession;
use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsureDatabaseIsCurrent;
use App\Http\Middleware\GuardImpersonation;
use App\Http\Middleware\LookupAccess;
use App\Http\Middleware\OnBehalfApplication;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StaffApplication;
use App\Http\Middleware\SyncPublicAssets;
use App\Support\PermissionDenied;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        // New code with an old database: show "update needed" instead of a 500 error.
        $middleware->web(append: [SyncPublicAssets::class, EnsureDatabaseIsCurrent::class, GuardImpersonation::class]);

        $middleware->alias([
            'account.usable' => EnsureAccountIsUsable::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'applicant.session' => ApplicantSession::class,
            'application.on-behalf' => OnBehalfApplication::class,
            'lookup.access' => LookupAccess::class,
            'application.staff' => StaffApplication::class,
        ]);

        // Send signed-out users to the sign-in page of the area they tried to open.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('ops', 'ops/*')
            ? route('ops.login')
            : route('portal.login'));

        $middleware->redirectUsersTo(fn (Request $request) => $request->is('ops', 'ops/*')
            ? route('ops.dashboard')
            : route('portal.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Round 27: a signed-in user who opens something their role does not allow stays on the page
        // they came from, which shows a "You Do Not Have Permission" popup (partials/flash). With no
        // page to return to, the branded errors/403 page shows.
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => PermissionDenied::respond($e, $request));
    })->create();
