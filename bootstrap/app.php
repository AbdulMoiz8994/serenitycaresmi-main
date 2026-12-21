<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        // The mobile app authorizes private channels with its Sanctum token.
        attributes: ['middleware' => ['auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->redirectUsersTo('/dashboard');
        $middleware->redirectGuestsTo('/signin');
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            '2fa' => \App\Http\Middleware\TwoFactorMiddleware::class,
            'area' => \App\Http\Middleware\AreaAccess::class,
            'settings.guard' => \App\Http\Middleware\SettingsGuard::class,
            'track.device' => \App\Http\Middleware\TrackUserDevice::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'demo.routes' => \App\Http\Middleware\RestrictDemoRoutes::class,
            'esign.api' => \App\Http\Middleware\AuthenticateEsignApiKey::class,
        ]);

        $middleware->web(prepend: [
            \App\Http\Middleware\ApplyGlobalSettings::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\CheckMaintenanceMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A sign-in tab left open past the session timeout: show the form again, not "419 Page Expired".
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $e, \Illuminate\Http\Request $request) {
            if ($response->getStatusCode() !== 419 || ! $request->is('signin')) {
                return $response;
            }

            return redirect()->route('signin')
                ->withInput($request->only('email', 'remember'))
                ->with('error', 'That page had expired. Please sign in again.');
        });

        // Agent API + Slack callbacks: short JSON errors, never stack traces.
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if (! $request->is('api/agent/*') && ! $request->is('api/slack/*') && ! $request->is('api/esign/*')) {
                return null;
            }
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return null;
            }
            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                return response()->json(['ok' => false, 'error' => 'unauthenticated', 'message' => 'Missing or invalid token.'], 401);
            }
            $status = match (true) {
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 404,
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };

            return response()->json([
                'ok' => false,
                'error' => match ($status) { 404 => 'not_found', 403 => 'forbidden', 422 => 'invalid', 429 => 'rate_limited', 500 => 'server_error', default => 'request_failed' },
                'message' => $status === 500 ? 'Something went wrong in Velora. It has been logged.' : ($e->getMessage() ?: 'Request failed.'),
            ], $status);
        });
    })->create();
