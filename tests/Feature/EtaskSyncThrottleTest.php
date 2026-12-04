<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class EtaskSyncThrottleTest extends TestCase
{
    private function syncRequest(int $userId): Request
    {
        $request = Request::create('/api/employee/etask/syncUser', 'POST');
        $request->setUserResolver(fn () => new GenericUser(['id' => $userId]));
        return $request;
    }

    public function test_sync_route_uses_dedicated_limiter(): void
    {
        $route = app('router')->getRoutes()->getByName('employee.api.syncUser');
        $this->assertContains('throttle:etask-sync', $route->gatherMiddleware());
        $this->assertNotContains('throttle:2,1', $route->gatherMiddleware());
    }

    public function test_sync_limit_is_thirty_per_minute_and_isolated_by_account_and_tenant(): void
    {
        $limiter = RateLimiter::limiter('etask-sync');
        $this->assertNotNull($limiter);
        config(['tenant.id' => 1]);
        $first = $limiter($this->syncRequest(10));
        $second = $limiter($this->syncRequest(11));
        config(['tenant.id' => 2]);
        $otherTenant = $limiter($this->syncRequest(10));
        $this->assertSame(30, $first->maxAttempts);
        $this->assertSame(1, $first->decayMinutes);
        $this->assertNotSame($first->key, $second->key);
        $this->assertNotSame($first->key, $otherTenant->key);
    }

    public function test_normal_api_requests_do_not_consume_the_sync_allowance(): void
    {
        $this->assertNotNull(RateLimiter::limiter('etask-sync'));
        $middleware = app(ThrottleRequests::class);
        $request = $this->syncRequest(98231);
        $next = fn () => response()->json(['success' => true]);
        for ($i = 0; $i < 40; $i++) {
            $middleware->handle($request, $next, 600, 1);
        }
        for ($i = 0; $i < 30; $i++) {
            $this->assertSame(200, $middleware->handle($request, $next, 'etask-sync')->getStatusCode());
        }
        $this->expectException(ThrottleRequestsException::class);
        $middleware->handle($request, $next, 'etask-sync');
    }
}
