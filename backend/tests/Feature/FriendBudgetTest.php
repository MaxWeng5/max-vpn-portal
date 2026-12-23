<?php

namespace Tests\Feature;

use App\Drivers\Contracts\PanelDriverInterface;
use App\Drivers\NodeDriverFactory;
use App\Models\Node;
use App\Models\Plan;
use App\Models\User;
use App\Models\Admin;
use App\Services\BanService;
use App\Services\FriendBudgetService;
use App\Services\SubscriptionException;
use App\Services\SubscriptionService;
use App\Services\TrafficSyncService;
use App\Services\UserAdminService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;

class FriendBudgetTest extends TestCase
{
    private array $writes = [];
    private bool $nodeFails = false;
    private bool $nodeRejects = false;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-09-29 12:00:00', 'UTC'));
        config(['friend_budget.limit_bytes' => 1000, 'friend_budget.timezone' => 'UTC', 'friend_budget.cycle_day' => 1]);
        // Real migrations for the feature's dependencies; unrelated upstream
        // MySQL-only order migrations are deliberately outside this SQLite suite.
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2024_01_01_000010_create_admins_table.php',
            '2024_01_01_000020_create_access_tokens_table.php',
            '2024_01_01_000030_create_nodes_table.php',
            '2024_01_01_000040_create_node_inbounds_table.php',
            '2024_01_01_000050_create_traffic_snapshots_table.php',
            '2024_01_01_000070_create_plans_table.php',
            '2024_01_01_000080_add_plan_id_to_users_table.php',
            '2024_01_01_000100_add_password_to_users_table.php',
            '2024_01_01_000110_add_price_to_plans_table.php',
            '2024_01_01_000140_add_google2fa_to_admins_table.php',
            '2024_01_01_000150_add_monthly_traffic_limit_to_users_table.php',
            '2024_01_01_000160_create_site_configs_table.php',
            '2024_01_01_000180_add_reset_price_to_plans_table.php',
            '2026_07_01_145505_add_next_traffic_reset_at_to_users_table.php',
            '2026_09_15_000200_add_is_active_to_plans_table.php',
            '2026_09_18_000001_create_operation_logs_table.php',
            '2026_09_23_000001_add_traffic_disabled_at_to_users_table.php',
            '2026_09_29_000001_add_approval_status_to_users_table.php',
            '2026_09_29_000002_create_friend_budget_periods.php',
            '2026_09_30_000001_add_provisioned_at_to_users_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::table('traffic_snapshots', fn (Blueprint $table) => $table->unique(['user_id', 'node_id']));

        $driver = Mockery::mock(PanelDriverInterface::class);
        $driver->shouldReceive('getClient')->andReturnUsing(function ($email) {
            return ['uuid' => 'fake-node-uuid', 'email' => $email];
        });
        $driver->shouldReceive('updateClient')->andReturnUsing(function ($email, $data, $inbound = null) {
            $this->writes[] = ['email' => $email, 'enable' => $data['enable']];
            if ($this->nodeFails) {
                throw new \RuntimeException('Simulated node unavailable');
            }
            return !$this->nodeRejects;
        });
        $driver->shouldReceive('resetClientTraffic')->andReturn(true);
        $driver->shouldReceive('getInbound')->andReturn(['port' => 443]);
        $driver->shouldReceive('getClientLinks')->andReturn(['vless://test-uuid@node.invalid:443#Test']);
        $factory = Mockery::mock(NodeDriverFactory::class);
        $factory->shouldReceive('make')->andReturn($driver);
        $this->app->instance(NodeDriverFactory::class, $factory);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function friend(array $overrides = []): User
    {
        $plan = Plan::create(['name' => 'Test', 'type' => 'total', 'total_traffic' => 10000]);
        return User::create($overrides + [
            'email' => Str::uuid().'@example.test', 'token' => Str::random(32),
            'uuid' => Str::uuid()->toString(), 'protocol' => 'vless', 'enabled' => true,
            'approval_status' => 'approved', 'plan_id' => $plan->id, 'traffic_limit' => 10000,
            'provisioned_at' => now(),
        ]);
    }

    private function node(): Node
    {
        $node = Node::create(['name' => 'Mock friends only', 'host' => 'node.invalid', 'enabled' => true, 'status' => 'online']);
        $node->inbounds()->create(['protocol' => 'vless', 'inbound_id' => 1]);
        return $node;
    }

    private function spend(int $bytes): void
    {
        DB::transaction(fn () => app(FriendBudgetService::class)->recordDelta($bytes));
    }

    public function test_single_and_batch_polls_do_not_double_count_and_ignore_unowned_clients(): void
    {
        $a = $this->friend();
        $b = $this->friend(['plan_id' => null]);
        $node = $this->node();
        $sync = app(TrafficSyncService::class);
        $sync->syncUserNode($a, $node, ['up' => 10, 'down' => 90]);
        $stats = [$a->clientEmail() => ['up' => 10, 'down' => 90], $b->clientEmail() => ['up' => 0, 'down' => 50], 'personal-client' => ['up' => 9999, 'down' => 9999]];
        $sync->syncNodeFromSource($node, fn () => $stats);
        $sync->syncNodeFromSource($node, fn () => $stats);
        $this->assertSame(150, app(FriendBudgetService::class)->status()['used_bytes']);
        $this->assertSame(100, $a->fresh()->traffic_used);
        $this->assertSame(50, $b->fresh()->traffic_used);
        $this->assertSame([], $this->writes);
    }

    public function test_counter_reset_deletion_and_user_quota_reset_cannot_erase_global_usage(): void
    {
        $user = $this->friend();
        $node = $this->node();
        $sync = app(TrafficSyncService::class);
        $sync->syncUserNode($user, $node, ['up' => 80, 'down' => 120]);
        $sync->syncUserNode($user, $node, ['up' => 5, 'down' => 15]);
        $user->forceFill(['traffic_used' => 0])->save();
        $user->delete();
        $this->assertSame(220, app(FriendBudgetService::class)->status()['used_bytes']);
    }

    public function test_multiple_nodes_share_one_pool_and_repeated_poll_cannot_reopen_it(): void
    {
        $user = $this->friend();
        $first = $this->node();
        $second = $this->node();
        $sync = app(TrafficSyncService::class);
        $stats = [$user->clientEmail() => ['up' => 200, 'down' => 300]];
        $sync->syncNodeFromSource($first, fn () => $stats);
        $sync->syncNodeFromSource($second, fn () => $stats);
        $sync->syncNodeFromSource($first, fn () => $stats);
        $this->assertSame(1000, app(FriendBudgetService::class)->status()['used_bytes']);
        $this->assertNotNull($user->fresh()->budget_hold_at);
        $this->assertNotContains(true, array_column($this->writes, 'enable'));
    }

    public function test_admin_budget_status_requires_admin_session(): void
    {
        $this->getJson('/admin-api/friend-budget')->assertJsonPath('code', 401);
    }

    public function test_browser_can_initialize_csrf_cookie(): void
    {
        $this->get('/api/csrf')->assertOk()->assertCookie('XSRF-TOKEN');
    }

    public function test_registration_stays_pending_without_issuing_login_or_provisioning(): void
    {
        Queue::fake();
        $this->node();
        $this->withSession(['captcha' => 'ABCD'])->postJson('/api/register', [
            'email' => 'friend@example.test', 'password' => 'test-only-password', 'captcha' => 'ABCD',
        ])->assertJsonPath('code', 0)->assertJsonPath('data.pending', true)
            ->assertJsonMissingPath('data.access_token')->assertJsonMissingPath('data.token');
        $user = User::where('email', 'friend@example.test')->firstOrFail();
        $this->assertFalse($user->isApproved());
        $this->assertFalse($user->enabled);
        $this->assertSame(0, DB::table('access_tokens')->count());
        $this->assertSame([], $this->writes);
        Queue::assertNothingPushed();
    }

    public function test_disposable_registration_review_login_and_subscription_flow(): void
    {
        $this->node();
        Admin::create(['username' => 'local-test-admin', 'password' => Hash::make('synthetic-password')]);

        $this->withSession(['captcha' => 'ABCD'])->postJson('/api/register', [
            'email' => 'new-friend@example.test', 'password' => 'synthetic-password', 'captcha' => 'ABCD',
        ])->assertJsonPath('data.pending', true);
        $user = User::where('email', 'new-friend@example.test')->firstOrFail();
        $this->postJson('/api/login-email', [
            'email' => $user->email, 'password' => 'synthetic-password',
        ])->assertJsonPath('code', 403);

        $this->postJson('/admin-api/login', [
            'username' => 'local-test-admin', 'password' => 'synthetic-password',
        ])->assertJsonPath('code', 0);
        $plan = $this->postJson('/admin-api/plans', [
            'name' => 'Local mock plan', 'type' => 'total', 'total_traffic' => 50_000_000_000,
        ])->assertJsonPath('code', 0)->json('data');
        $this->postJson('/admin-api/users/'.$user->id.'/approve', [
            'plan_id' => $plan['id'],
        ])->assertJsonPath('code', 0)->assertJsonPath('data.provisioned', true);

        $login = $this->postJson('/api/login-email', [
            'email' => $user->email, 'password' => 'synthetic-password',
        ])->assertJsonPath('code', 0)->json('data');
        $this->withHeader('Authorization', 'Bearer '.$login['access_token'])
            ->getJson('/api/me')->assertJsonPath('data.provisioned', true);
        $subscription = $this->get('/api/sub/'.$user->fresh()->token)
            ->assertOk()->assertHeader('X-CH-Code', '0');
        $this->assertStringContainsString('vless://', base64_decode($subscription->getContent(), true));
        $this->assertNotEmpty($this->writes);
    }

    public function test_snapshot_and_budget_roll_back_together(): void
    {
        $user = $this->friend();
        $node = $this->node();
        DB::beginTransaction();
        app(TrafficSyncService::class)->syncUserNode($user, $node, ['up' => 10, 'down' => 90]);
        DB::rollBack();
        $this->assertSame(0, app(FriendBudgetService::class)->status()['used_bytes']);
        $this->assertSame(0, DB::table('traffic_snapshots')->count());
        $this->assertSame(0, $user->fresh()->traffic_used);
    }

    public function test_cap_pauses_idle_friends_as_well_as_active_friend_and_prevents_reenable(): void
    {
        $active = $this->friend();
        $idle = $this->friend();
        $pending = $this->friend(['approval_status' => 'pending', 'enabled' => false]);
        $node = $this->node();
        app(TrafficSyncService::class)->syncUserNode($active, $node, ['up' => 400, 'down' => 600]);
        $this->assertTrue(app(FriendBudgetService::class)->isExhausted());
        $this->assertNotNull($active->fresh()->traffic_disabled_at);
        $this->assertNotNull($idle->fresh()->traffic_disabled_at);
        $this->assertNull($pending->fresh()->budget_hold_at);
        $this->assertEqualsCanonicalizing([$active->clientEmail(), $idle->clientEmail()], array_values(array_unique(array_column($this->writes, 'email'))));
        $this->assertNotContains(true, array_column($this->writes, 'enable'));
        $this->assertFalse(app(BanService::class)->toggleClient($active->fresh(), true));
        $this->assertFalse(app(UserAdminService::class)->prepareClientData($active->fresh())['enable']);
        $this->assertTrue($active->fresh()->enabled); // Website account remains usable.
    }

    public function test_new_client_defaults_to_two_concurrent_source_ips(): void
    {
        $data = app(UserAdminService::class)->prepareClientData($this->friend());
        $this->assertSame(2, $data['limitIp']);
        config(['friend_budget.source_ip_limit' => 0]);
        $this->expectException(\InvalidArgumentException::class);
        app(UserAdminService::class)->prepareClientData($this->friend());
    }

    public function test_preparing_client_does_not_claim_node_success_before_write(): void
    {
        $user = $this->friend(['traffic_disabled_at' => now()]);
        $node = $this->node();
        $service = app(UserAdminService::class);
        $data = $service->prepareClientData($user);
        $this->assertNotNull($user->fresh()->traffic_disabled_at);
        $service->provisionClientOnNode($user, $node, $data);
        $this->assertNull($user->fresh()->traffic_disabled_at);
    }

    public function test_unconfirmed_node_opening_blocks_subscription_until_retry_succeeds(): void
    {
        $user = $this->friend(['provisioned_at' => null]);
        $this->node();
        $this->nodeRejects = true;
        $this->assertFalse(app(UserAdminService::class)->provisionClient($user));
        $this->assertNull($user->fresh()->provisioned_at);
        try {
            app(SubscriptionService::class)->ensureUsable($user->fresh());
            $this->fail('Unconfirmed client must not receive a subscription');
        } catch (SubscriptionException $exception) {
            $this->assertSame('节点配置尚未确认，请联系管理员', $exception->getMessage());
        }
        $this->nodeRejects = false;
        $this->assertTrue(app(UserAdminService::class)->provisionClient($user));
        $this->assertNotNull($user->fresh()->provisioned_at);
    }

    public function test_node_failure_is_unconfirmed_and_retried(): void
    {
        $user = $this->friend();
        $this->node();
        $this->spend(1000);
        $this->nodeFails = true;
        $this->assertSame(1, app(FriendBudgetService::class)->reconcile()['failed']);
        $this->assertNull($user->fresh()->traffic_disabled_at);
        $this->assertNotNull($user->fresh()->budget_hold_at);
        $this->nodeFails = false;
        $this->assertSame(1, app(FriendBudgetService::class)->reconcile()['paused']);
        $this->assertNotNull($user->fresh()->traffic_disabled_at);
    }

    public function test_new_cycle_resumes_only_eligible_held_accounts(): void
    {
        $active = $this->friend();
        $disabled = $this->friend(['enabled' => false]);
        $expired = $this->friend(['expired_at' => now()->subDay()]);
        $overQuota = $this->friend(['traffic_used' => 10000]);
        $this->node();
        $this->spend(1000);
        app(FriendBudgetService::class)->reconcile();
        $this->writes = [];
        Carbon::setTestNow(Carbon::parse('2026-10-01 00:01:00', 'UTC'));
        $this->assertSame(1, app(FriendBudgetService::class)->reconcile()['resumed']);
        $this->assertNull($active->fresh()->budget_hold_at);
        $this->assertNotNull($disabled->fresh()->budget_hold_at);
        $this->assertNotNull($expired->fresh()->budget_hold_at);
        $this->assertNotNull($overQuota->fresh()->budget_hold_at);
        $this->assertSame([$active->clientEmail()], array_values(array_unique(array_column($this->writes, 'email'))));
        $this->assertSame(1000, (int) DB::table('friend_budget_periods')->where('period_start', '2026-09-01')->value('used_bytes'));
    }

    public function test_false_node_response_does_not_mark_pause_confirmed(): void
    {
        $user = $this->friend();
        $this->node();
        $this->spend(1000);
        $this->nodeRejects = true;
        $this->assertSame(1, app(FriendBudgetService::class)->reconcile()['failed']);
        $this->assertNull($user->fresh()->traffic_disabled_at);
    }

    public function test_pending_queued_provisioning_cannot_touch_any_node(): void
    {
        $user = $this->friend(['approval_status' => 'pending', 'enabled' => true]);
        $node = $this->node();
        $factory = Mockery::mock(NodeDriverFactory::class);
        $factory->shouldNotReceive('make');
        $service = new UserAdminService($factory);
        $data = ['email' => $user->clientEmail(), 'enable' => true];
        $service->provisionClientOnNode($user, $node, $data);
        $this->assertSame(0, $service->dispatchProvisionClient($user));
    }

    public function test_subscription_is_blocked_when_pool_is_exhausted(): void
    {
        $user = $this->friend();
        $this->spend(1000);
        $this->expectException(SubscriptionException::class);
        $this->expectExceptionMessage('朋友服务本期总流量已用完');
        app(SubscriptionService::class)->ensureUsable($user);
    }

    public function test_configurable_billing_cycle_and_invalid_config_fail_closed(): void
    {
        config(['friend_budget.cycle_day' => 15]);
        Carbon::setTestNow(Carbon::parse('2026-10-14 23:59:59', 'UTC'));
        $this->assertSame('2026-09-15', app(FriendBudgetService::class)->periodStart());
        Carbon::setTestNow(Carbon::parse('2026-10-15 00:00:00', 'UTC'));
        $this->assertSame('2026-10-15', app(FriendBudgetService::class)->periodStart());
        config(['friend_budget.limit_bytes' => 0]);
        $this->expectException(\InvalidArgumentException::class);
        app(FriendBudgetService::class)->status();
    }

    public function test_retired_domain_task_cannot_be_retried(): void
    {
        $task = new \App\Models\AsyncTask();
        $task->forceFill(['type' => 'domain_action']);
        $this->expectException(\InvalidArgumentException::class);
        app(\App\Services\AsyncTaskService::class)->retry($task);
    }

    public function test_retired_domain_helper_cannot_execute(): void
    {
        $this->expectException(\LogicException::class);
        app(\App\Services\DomainService::class)->apply(new \App\Models\Domain());
    }
}
