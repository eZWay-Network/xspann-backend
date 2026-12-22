<?php

namespace App\Http\Middlewares;

use App\Services\Staff\{Sessions, StaffException};
use Spark\Foundation\Application;
use Spark\Foundation\Exceptions\{InvalidCsrfTokenException, ValidationException};
use Spark\Foundation\Http\Middlewares\CsrfProtection;
use Spark\Http\Request;

// Customer API routes skip CSRF. Staff JSON actions use the browser session.
final class StaffApi extends CsrfProtection
{
    public function handle(Request $request, \Closure $next): mixed
    {
        Application::$app->forgetInstance('auth.staff_web');
        $context = Sessions::resolve($request, false);
        if (!$context) {
            return json(['message' => 'Sign in to the staff workspace again.'], 401);
        }
        $request->attributes['staff_context'] = $context;

        try {
            return parent::handle($request, $next);
        } catch (InvalidCsrfTokenException) {
            return json(['message' => 'Session token expired. Refresh the page.'], 419);
        } catch (ValidationException $exception) {
            return json(['message' => 'Check the submitted fields.', 'errors' => $exception->getErrors()], 422);
        } catch (StaffException $exception) {
            return json([
                'message' => $exception->getMessage(),
                'errors' => [$exception->field => [$exception->getMessage()]],
            ], $exception->status);
        }
    }
}
