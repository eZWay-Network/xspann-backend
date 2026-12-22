<?php

namespace Tests\Feature;

use Spark\Http\Routing\Router;
use Tests\TestCase;

class StaffRouteContractTest extends TestCase
{
    public function testVersionedRoutesPreserveCustomerApiAndRequireStaffSessionForAdminDeletion(): void
    {
        $fixture = json_decode(file_get_contents(dirname(__DIR__) . '/Fixtures/staff/api-route-baseline.json'), true, flags: JSON_THROW_ON_ERROR);
        $expected = $fixture['customer_routes'];
        $actual = [];

        $routes = app(Router::class)->getRoutes();
        $deletion = $routes['api.v1.staff.users.deletion'];
        $this->assertSame(['staff.api', 'staff.can:users.delete', 'throttle:5'], array_slice($deletion['middleware'], 0, 3));
        $cancel = $routes['api.v1.staff.privacy.cancel'];
        $this->assertSame(['staff.api', 'staff.can:users.delete', 'throttle:5'], array_slice($cancel['middleware'], 0, 3));
        foreach ($routes as $route) {
            if (str_starts_with($route['path'], '/api/v1/')) {
                $actual[] = $route['method'] . ' ' . $route['path'];
            }
        }
        $expected[] = 'POST /api/v1/me/uploads/resolve';
        $expected[] = 'GET /api/v1/me/communication-summary';
        $expected[] = 'PATCH /api/v1/conversations/{conversation}/messages/{message}';
        $expected[] = 'DELETE /api/v1/conversations/{conversation}/messages/{message}';
        $expected[] = 'GET /api/v1/artist-highlights';
        $expected[] = 'POST /api/v1/me/artist';
        $expected[] = 'POST /api/v1/billing/subscription/change-plan';
        $expected[] = 'POST /api/v1/billing/subscription/cancel-plan-change';
        $expected[] = 'POST /api/v1/account/deletion-status';
        $expected[] = 'POST /api/v1/account/deletion-cancellations';
        $expected[] = 'POST /api/v1/staff/privacy/{privacyRequest}/cancellations';
        $expected[] = 'POST /api/v1/staff/users/{user}/deletion-requests';
        sort($actual);
        sort($expected);
        $this->assertSame(157, count($fixture['customer_routes']));
        $this->assertSame(15, count($fixture['step_2_migration']));
        $this->assertSame($expected, $actual);
        $this->assertFalse(is_file(dirname(__DIR__, 2) . '/routes/staff.php'));
        $this->assertSame('/', parse_url((string) route('staff.dashboard'), PHP_URL_PATH) ?: '/');
        $this->assertSame('/login', parse_url((string) route('staff.login'), PHP_URL_PATH));
    }

    public function testPanelRoutesUseOrderedGuardAndPermissionMiddlewareWithoutMfa(): void
    {
        $names = [];

        foreach (app(Router::class)->getRoutes() as $name => $route) {
            if (!is_string($name) || !str_starts_with($name, 'staff.')) {
                continue;
            }
            $this->assertTrue(str_starts_with($name, 'staff.'));
            $this->assertFalse(in_array($name, $names, true));
            $names[] = $name;
            $this->assertFalse(str_contains($route['path'], 'xpn-admin'));

            if ($name === 'staff.dashboard' || $name === 'staff.attention' || str_starts_with($name, 'staff.team')) {
                $middleware = $route['middleware'];
                $this->assertSame('staff.web', $middleware[0]);
                $this->assertTrue(str_starts_with($middleware[1], 'staff.can:'));
                $this->assertSame('staff.inertia', $middleware[2]);
            }
        }
        $this->assertTrue(count($names) >= 113);
        foreach (app(Router::class)->getRoutes() as $route) {
            $this->assertFalse(in_array('staff.mfa', (array) $route['middleware'], true));
        }
    }
}
