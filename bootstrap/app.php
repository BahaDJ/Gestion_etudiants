<?php

use App\Exceptions\ConflitAcademiqueException;
use App\Exceptions\EtudiantNonSupprimableException;
use App\Exceptions\MatiereNonSupprimableException;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        // Le contrôle de rôle s'exécute avant la résolution des modèles de route :
        // un non-administrateur reçoit 403 (et non 404) même pour un identifiant inexistant.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureUserHasRole::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Réponses d'erreur API homogènes, sans détail d'implémentation (noms de modèles, etc.).
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Authentification requise.'], 401)
            : null);

        // abort(403) (middleware de rôle) lève une HttpException générique et non un
        // AccessDeniedHttpException : on cible donc le statut 403 de toute HttpException.
        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => $request->is('api/*') && $e->getStatusCode() === 403
            ? response()->json(['message' => 'Action non autorisée.'], 403)
            : null);

        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Ressource introuvable.'], 404)
            : null);

        $exceptions->render(fn (EtudiantNonSupprimableException $e) => response()->json(['message' => $e->getMessage()], 409));

        $exceptions->render(fn (MatiereNonSupprimableException $e) => response()->json(['message' => $e->getMessage()], 409));

        $exceptions->render(fn (ConflitAcademiqueException $e) => response()->json(['message' => $e->getMessage()], 409));
    })->create();
