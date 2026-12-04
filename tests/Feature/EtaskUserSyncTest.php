<?php

namespace Tests\Feature;

use App\MainApp\Modules\employee\Controllers\EmployeeController;
use hpsynapse\moduser\Facades\UserAuth;
use hpsynapse\moduser\Facades\UserRepo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EtaskUserSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.perTenant' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'AppConfig.system.multitenant.data_mode' => 1,
            'services.etask.base_url' => 'https://etask.example.test/api',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->integer('api_id')->nullable();
            $table->integer('user_id')->nullable();
            $table->string('name')->default('Employee');
            $table->string('position')->default('Programmer');
            $table->string('division')->default('Project');
            $table->timestamps();
        });
        Schema::create('moduser_users', function (Blueprint $table) {
            $table->id();
            $table->boolean('system_user')->default(false);
        });
        foreach (['moduser_user_profiles', 'moduser_user_roles', 'moduser_api_tokens'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->integer('user_id');
            });
        }
        UserAuth::shouldReceive('hasAccess')->with('employee.manage', 'u')->andReturn(true);
        Cache::put('external_api_token', 'Bearer test-token', 3600);
    }

    private function seedEmployee(int $id, ?int $apiId, bool $system = false): void
    {
        DB::table('employees')->insert(['id' => $id, 'api_id' => $apiId, 'user_id' => $id]);
        DB::table('moduser_users')->insert(['id' => $id, 'system_user' => $system]);
        foreach (['moduser_user_profiles', 'moduser_user_roles', 'moduser_api_tokens'] as $name) {
            DB::table($name)->insert(['user_id' => $id]);
        }
    }

    private function externalUser(int $id, array $overrides = []): array
    {
        return array_replace([
            'id' => $id, 'email' => 'employee'.$id.'@example.test',
            'username' => 'Employee '.$id, 'divisi_id' => 2, 'jabatan_id' => 2,
            'divisi' => ['nama' => 'Project'], 'jabatan' => ['nama' => 'Programmer'],
            'deleted_at' => null,
        ], $overrides);
    }

    private function sync($body, int $status = 200)
    {
        Http::fake(['https://etask.example.test/api/getAllUser' => Http::response($body, $status)]);
        return app(EmployeeController::class)->syncUser();
    }

    public function test_sync_removes_missing_inactive_and_ineligible_users_but_preserves_active_and_local_accounts(): void
    {
        foreach ([1 => 101, 2 => 102, 3 => 103, 4 => 104, 5 => null, 6 => 106] as $id => $apiId) {
            $this->seedEmployee($id, $apiId, $id === 6);
        }
        UserRepo::partialMock()->shouldReceive('getUser')->with(1)->andReturn(['id' => 1]);
        UserRepo::shouldReceive('updateUser')->with(1, \Mockery::type('array'))->andReturn(true);

        $response = $this->sync([
            $this->externalUser(101),
            $this->externalUser(103, ['deleted_at' => '2026-12-01 00:00:00']),
            $this->externalUser(104, ['divisi_id' => 0]),
        ]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->getData(true)['synced']);
        $this->assertSame(3, $response->getData(true)['deleted']);
        $this->assertSame([1, 5, 6], DB::table('employees')->orderBy('id')->pluck('id')->all());
        $this->assertSame([1, 5, 6], DB::table('moduser_users')->orderBy('id')->pluck('id')->all());
        foreach (['moduser_user_profiles', 'moduser_user_roles', 'moduser_api_tokens'] as $name) {
            $this->assertSame([1, 5, 6], DB::table($name)->orderBy('user_id')->pluck('user_id')->all());
        }
    }

    public function test_super_admin_with_zero_position_can_exchange_etask_token(): void
    {
        $this->seedEmployee(1, 101);
        $profile = $this->externalUser(101, [
            'jabatan_id' => 0, 'divisi_id' => 0, 'jabatan' => null, 'divisi' => null,
        ]);
        $roles = ['superadmin' => ['is_main_role' => true, 'level' => 2]];
        UserRepo::partialMock()->shouldReceive('getUser')->with(1)->andReturn(['id' => 1]);
        UserRepo::shouldReceive('updateUser')->with(1, \Mockery::type('array'))->andReturn(true);
        UserRepo::shouldReceive('listUserRole')->with(1, ['filterByClient' => false])->andReturn($roles);
        UserRepo::shouldReceive('listUserRole')->with(1)->andReturn($roles);
        UserRepo::shouldReceive('getRoleLevelGroup')->with(['level' => 2])->andReturn([]);
        UserRepo::shouldReceive('generateToken')->with(1, 'superadmin')->andReturn([
            'api_token' => 'local-test-token', 'id' => 1,
        ]);
        UserRepo::shouldReceive('setApiSessionData')->with('local-test-token', \Mockery::type('array'))->andReturn(true);
        UserAuth::shouldReceive('getCurTimeStamp')->andReturn([]);
        Http::fake(['https://etask.example.test/api/user' => Http::response($profile)]);
        $request = \Illuminate\Http\Request::create('/api/employee/etask/exchange', 'POST');
        $request->headers->set('Authorization', 'Bearer upstream-test-token');

        $response = app(EmployeeController::class)->exchangeEtaskToken($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['success']);
        $this->assertSame('Super Admin', DB::table('employees')->where('id', 1)->value('position'));
        $this->assertNotEmpty(DB::table('employees')->where('id', 1)->value('division'));
    }

    public function test_sync_keeps_super_admin_and_updates_existing_role(): void
    {
        $this->seedEmployee(1, 101);
        UserRepo::partialMock()->shouldReceive('getUser')->with(1)->andReturn(['id' => 1]);
        UserRepo::shouldReceive('updateUser')->with(1, \Mockery::type('array'))->andReturn(true);
        UserRepo::shouldReceive('listUserRole')->with(1, ['filterByClient' => false])
            ->andReturn(
                ['employee' => ['is_main_role' => true]],
                ['superadmin' => ['is_main_role' => true], 'employee' => ['is_main_role' => false]]
            );
        UserRepo::shouldReceive('updateUserRole')->once()
            ->with(1, ['employee', 'superadmin'], 'superadmin')->andReturn(true);

        $response = $this->sync([$this->externalUser(101, [
            'jabatan_id' => 0, 'divisi_id' => 0, 'jabatan' => null, 'divisi' => null,
        ])]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->getData(true)['synced']);
        $this->assertSame(0, $response->getData(true)['deleted']);
        $this->assertSame([1], DB::table('employees')->pluck('id')->all());
        $this->assertSame([1], DB::table('moduser_api_tokens')->pluck('user_id')->all());
    }

    public function test_new_super_admin_gets_superadmin_role_and_valid_employee_fields(): void
    {
        UserRepo::shouldReceive('getUser')->with(['email', 'employee101@example.test'])->andReturn(false);
        UserRepo::shouldReceive('register')->once()->with(\Mockery::on(function ($payload) {
            return $payload['role_code'] === 'superadmin' && !empty($payload['password']);
        }), false)->andReturn(['id' => 1]);
        $response = $this->sync([$this->externalUser(101, [
            'jabatan_id' => 0, 'divisi_id' => 0, 'jabatan' => null, 'divisi' => null,
        ])]);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->getData(true)['synced']);
        $employee = DB::table('employees')->first();
        $this->assertSame(101, $employee->api_id);
        $this->assertSame('Super Admin', $employee->position);
        $this->assertSame('System', $employee->division);
    }

    public function test_only_explicit_zero_position_gets_super_admin_role(): void
    {
        $controller = app(EmployeeController::class);
        $payload = new \ReflectionMethod($controller, 'buildUserPayload');
        $valid = new \ReflectionMethod($controller, 'isValidExternalUser');
        foreach ([0, '0'] as $position) {
            $user = $this->externalUser(101, ['jabatan_id' => $position, 'divisi_id' => 0]);
            $this->assertSame('superadmin', $payload->invoke($controller, $user)['role_code']);
            $this->assertTrue($valid->invoke($controller, $user));
        }
        foreach ([null, '', 'invalid'] as $position) {
            $user = $this->externalUser(101, ['jabatan_id' => $position]);
            $this->assertNotSame('superadmin', $payload->invoke($controller, $user)['role_code']);
            $this->assertFalse($valid->invoke($controller, $user));
        }
        $this->assertFalse($valid->invoke($controller, $this->externalUser(101, [
            'jabatan_id' => 0, 'deleted_at' => '2026-12-01 00:00:00',
        ])));
        $this->assertFalse($valid->invoke($controller, $this->externalUser(101, [
            'jabatan_id' => 0, 'status' => 0,
        ])));
        $this->assertSame('webdev', $payload->invoke($controller, $this->externalUser(101, [
            'jabatan_id' => 1,
        ]))['role_code']);
    }

    public function test_valid_empty_list_removes_only_synced_accounts(): void
    {
        $this->seedEmployee(1, 101);
        $this->seedEmployee(2, null);
        $response = $this->sync([]);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([2], DB::table('employees')->pluck('id')->all());
        $this->assertSame([2], DB::table('moduser_users')->pluck('id')->all());
    }

    public function test_upstream_errors_and_malformed_lists_do_not_delete_anything(): void
    {
        $this->seedEmployee(1, 101);
        foreach ([
            [[], 500],
            ['{}', 200],
            ['null', 200],
            [['message' => 'Unauthorized'], 200],
            [['data' => []], 200],
            [[['id' => 101]], 200],
            [[$this->externalUser(101), 'bad row'], 200],
            [[$this->externalUser(101, ['jabatan_id' => 'invalid'])], 200],
            [[$this->externalUser(101), $this->externalUser(101)], 200],
        ] as [$body, $status]) {
            $response = $this->sync($body, $status);
            $this->assertSame(500, $response->getStatusCode());
            $this->assertSame(1, DB::table('employees')->count());
            $this->assertSame(1, DB::table('moduser_users')->count());
            $this->assertSame(1, DB::table('moduser_api_tokens')->count());
        }
    }

    public function test_deletion_failure_rolls_back_employee_and_token_removal(): void
    {
        $this->seedEmployee(1, 101);
        UserRepo::shouldReceive('deleteUser')->with(1)->andReturn(false);
        $response = $this->sync([]);
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(1, DB::table('employees')->count());
        $this->assertSame(1, DB::table('moduser_users')->count());
        $this->assertSame(1, DB::table('moduser_api_tokens')->count());
    }

    public function test_shared_user_account_survives_when_another_mapping_is_local(): void
    {
        $this->seedEmployee(1, 101);
        DB::table('employees')->insert(['id' => 2, 'api_id' => null, 'user_id' => 1]);
        $response = $this->sync([]);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([2], DB::table('employees')->pluck('id')->all());
        $this->assertSame([1], DB::table('moduser_users')->pluck('id')->all());
        $this->assertSame([1], DB::table('moduser_api_tokens')->pluck('user_id')->all());
    }

    public function test_failure_rolls_back_prior_deletions_on_a_separate_user_connection(): void
    {
        config(['database.connections.sync_users' => config('database.connections.sqlite')]);
        foreach (['moduser_users', 'moduser_user_profiles', 'moduser_user_roles', 'moduser_api_tokens'] as $name) {
            Schema::connection('sync_users')->create($name, function (Blueprint $table) use ($name) {
                $table->id();
                if ($name === 'moduser_users') {
                    $table->boolean('system_user')->default(false);
                } else {
                    $table->integer('user_id');
                }
            });
        }
        config(['database.perTenant' => 'sync_users']);
        foreach ([1, 2] as $id) {
            DB::table('employees')->insert(['id' => $id, 'api_id' => 100 + $id, 'user_id' => $id]);
            DB::connection('sync_users')->table('moduser_users')->insert(['id' => $id]);
            DB::connection('sync_users')->table('moduser_api_tokens')->insert(['user_id' => $id]);
        }
        UserRepo::partialMock()->shouldReceive('deleteUser')->with(2)->andReturn(false);

        $response = $this->sync([]);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(2, DB::table('employees')->count());
        $this->assertSame(2, DB::connection('sync_users')->table('moduser_users')->count());
        $this->assertSame(2, DB::connection('sync_users')->table('moduser_api_tokens')->count());
    }
}
