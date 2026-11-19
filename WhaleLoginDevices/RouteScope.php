<?php

declare(strict_types=1);

namespace Plugin\WhaleLoginDevices;

use App\Http\Controllers\V1\Passport\AuthController;
use App\Http\Controllers\V1\User\UserController;
use App\Http\Middleware\User as UserMiddleware;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;

/** Attach only to the built-in routes we recognize, never replace routes or auth aliases. */
final class RouteScope
{
    public function handle(RouteMatched $event): void
    {
        $route = $event->route;
        if (self::operation($route, $event->request->method()) === null) {
            return;
        }
        if (!in_array(SessionMiddleware::class, $route->gatherMiddleware(), true)) {
            $route->middleware(SessionMiddleware::class);
            $route->computedMiddleware = null;
        }
    }

    public static function operation(Route $route, string $method): ?string
    {
        $action = ltrim($route->getActionName(), '\\');
        $uri = $route->uri();
        if (preg_match('~\Aapi/v[12]/passport/auth/(login|register|token2Login|getQuickLoginUrl)\z~', $uri, $match)
            && $action === AuthController::class . '@' . $match[1]
            && $method === ($match[1] === 'token2Login' ? 'GET' : 'POST')) {
            return $match[1] === 'getQuickLoginUrl' ? 'quick-login' : 'issue';
        }

        $operation = match ([$method, $uri, $action]) {
            ['GET', 'api/v1/user/getActiveSession', UserController::class . '@getActiveSession'] => 'list',
            ['POST', 'api/v1/user/removeActiveSession', UserController::class . '@removeActiveSession'] => 'remove',
            default => null,
        };
        return $operation !== null && array_intersect(['user', UserMiddleware::class], $route->gatherMiddleware())
            ? $operation : null;
    }
}
