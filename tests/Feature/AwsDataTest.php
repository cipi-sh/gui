<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\AppDetail;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen as Testable;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * App → AWS: the app's database on RDS, its cache on ElastiCache and its
 * jobs on SQS — on, off, the form checked as the server would check it, and
 * nothing that deletes. Server → AWS: the instances and the fourth policy.
 */
class AwsDataTest extends TestCase
{
    private CipiServer $server;

    /** @var array<string, mixed> GET /api/apps/shop */
    private array $appInfo = [];

    /** @var array<string, mixed> GET /api/apps/shop/aws */
    private array $aws = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->appInfo = [
            'app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => [],
            'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main',
        ];
        $this->aws = $this->appAws();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $job = Http::response(['job_id' => 'job-1', 'status' => 'pending'], 202);

            return match (true) {
                $path === '/api/apps/shop' => Http::response(['data' => $this->appInfo]),
                $path === '/api/apps/shop/aws' && $request->method() === 'GET' => Http::response(['data' => $this->aws]),
                in_array($path, ['/api/apps/shop/aws/database', '/api/apps/shop/aws/cache', '/api/apps/shop/aws/queues'], true) => $job,
                $path === '/api/aws' => Http::response(['data' => $this->serverAws()]),
                $path === '/api/aws/policy' => Http::response(['data' => [
                    'boundary_name' => 'cipi-app-boundary', 'role_name' => 'cipi-server',
                    'boundary_policy' => ['Version' => '2012-10-17'], 'server_policy' => ['Version' => '2012-10-17'],
                    'server_lambda_policy_name' => 'cipi-server-lambda', 'server_lambda_policy' => ['Version' => '2012-10-17'],
                    'server_data_policy_name' => 'cipi-server-data', 'server_data_policy' => ['Version' => '2012-10-17', 'Statement' => [['Sid' => 'RdsInstances']]],
                ]]),
                str_starts_with($path, '/api/jobs/') => Http::response(['data' => ['id' => 'job-1', 'status' => 'running', 'type' => 'aws-database-on']]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** @return array<string, mixed> a Laravel app: the database on a shared instance, the cache waiting for its own, two queues */
    private function appAws(array $overrides = []): array
    {
        return $overrides + [
            'app' => 'shop', 'target' => 'laravel', 'region' => 'eu-south-1', 'user' => 'cipi-shop', 'key_id' => 'AKIAEXAMPLE',
            'mail' => null, 'storage' => null,
            'database' => [
                'instance' => 'cipi-0abc12345def67890-db', 'engine' => 'mariadb', 'name' => 'shop', 'user' => 'shop', 'attached' => true,
                'pending' => false, 'since' => '2026-12-10T10:00:00Z', 'copied' => true, 'shared' => true, 'class' => 'db.t4g.micro',
                'version' => '11.4.5', 'status' => 'available', 'endpoint' => 'cipi-0abc12345def67890-db.abc.eu-south-1.rds.amazonaws.com', 'port' => 3306,
            ],
            'cache' => [
                'instance' => 'cipi-shop-1a2b', 'user' => 'cipi-0abc1234-shop', 'prefix' => 'cipi_shop:', 'sessions' => false,
                'attached' => false, 'pending' => true, 'since' => null, 'shared' => false, 'class' => 'cache.t4g.micro',
                'version' => null, 'status' => 'creating', 'endpoint' => null, 'port' => null,
            ],
            'queues' => [
                'names' => ['default', 'pdf'], 'attached' => true, 'since' => '2026-12-10T10:00:00Z',
                'queues' => [
                    ['queue' => 'default', 'name' => 'default-cipi-shop', 'dlq' => 'default-cipi-shop-dlq', 'waiting' => 12, 'in_flight' => 3],
                    ['queue' => 'pdf', 'name' => 'pdf-cipi-shop', 'dlq' => 'pdf-cipi-shop-dlq', 'waiting' => 0, 'in_flight' => null],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function serverAws(): array
    {
        return [
            'installed' => true, 'ec2' => true, 'account' => '123456789012', 'region' => 'eu-south-1', 'role' => 'cipi-server',
            'installed_at' => '2026-12-01T10:00:00Z', 'guard' => true, 'boundary_policy' => 'cipi-app-boundary', 'suggested_role' => 'cipi-server',
            'apps' => [[
                'app' => 'shop', 'mail' => null, 'mail_attached' => false, 'bucket' => null, 'storage_attached' => false,
                'database' => 'cipi-0abc12345def67890-db', 'database_attached' => true, 'cache' => 'cipi-shop-1a2b', 'cache_attached' => false,
                'queues' => ['default', 'pdf'], 'queues_attached' => true,
            ]],
            'instances' => [
                ['id' => 'cipi-0abc12345def67890-db', 'kind' => 'database', 'engine' => 'mariadb', 'version' => '11.4.5', 'class' => 'db.t4g.micro', 'shared' => true, 'app' => null,
                    'endpoint' => 'x', 'port' => 3306, 'status' => 'available', 'created_at' => '2026-12-10T09:40:00Z', 'apps' => ['shop', 'blog']],
                ['id' => 'cipi-shop-1a2b', 'kind' => 'cache', 'engine' => 'valkey', 'version' => null, 'class' => 'cache.t4g.micro', 'shared' => false, 'app' => 'shop',
                    'endpoint' => null, 'port' => null, 'status' => 'creating', 'created_at' => '2026-12-10T10:05:00Z', 'apps' => []],
            ],
            'network' => ['vpc' => 'vpc-0abc', 'subnets' => ['subnet-1', 'subnet-2'], 'cidrs' => ['172.31.200.0/27', '172.31.200.32/27'], 'sg' => 'sg-0data'],
        ];
    }

    private function awsTab(): Testable
    {
        return TestableScreen::open(AppDetail::class, ['name' => 'shop'])->call('setTab', 'aws');
    }

    /** @return array<string, mixed>|null what was sent to the path, with the method */
    private function sent(string $method, string $path): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path);

        return $sent->isEmpty() ? null : $sent->first()[0]->data();
    }

    #[Test]
    public function the_tab_shows_the_database_the_cache_and_the_queues_of_the_app(): void
    {
        $this->awsTab()
            ->assertSet('activeTab', 'aws')
            ->assertPageSays('Database on RDS')
            ->assertSee('cipi-0abc12345def67890-db')
            ->assertSee('MariaDB 11.4.5')
            ->assertPageSays('shared by the server')
            ->assertPageSays('Cache on ElastiCache')
            ->assertPageSays('Waiting for the instance')
            ->assertPageSays('Jobs on SQS')
            ->assertSee('default-cipi-shop')
            ->assertSee('pdf-cipi-shop')
            ->assertPageSays(['<code>sudo cipi aws database {app} destroy --confirm={app}</code>', 'sudo cipi aws queues {app} destroy --confirm={app}'])
            ->assertSet('awsQueueNames', 'default, pdf')
            ->assertSet('awsCacheDedicated', true);
    }

    #[Test]
    public function moving_the_database_sends_the_form_and_starts_a_job(): void
    {
        $this->aws = $this->appAws(['database' => null]);

        $this->awsTab()
            ->assertPageSays('Move to RDS')
            ->set('awsDbDedicated', true)
            ->set('awsDbClass', 'db.t4g.small')
            ->set('awsDbStorage', '50')
            ->call('awsDatabaseOn')
            ->assertHasNoErrors()
            ->assertSet('jobRunning', true);

        $this->assertSame(['dedicated' => true, 'class' => 'db.t4g.small', 'storage' => 50, 'copy' => true], $this->sent('POST', '/api/apps/shop/aws/database'));
    }

    #[Test]
    public function an_app_that_has_an_instance_keeps_it_and_may_copy_over_what_rds_holds(): void
    {
        $this->aws = $this->appAws(['database' => array_merge($this->appAws()['database'], ['attached' => false])]);

        $this->awsTab()
            ->assertPageSays('Turn on again')
            ->set('awsDbCopy', 'replace')
            ->call('awsDatabaseOn');

        $this->assertSame(['copy' => true, 'replace' => true], $this->sent('POST', '/api/apps/shop/aws/database'));
    }

    #[Test]
    public function what_the_server_would_refuse_is_said_under_the_field_and_not_sent(): void
    {
        $this->aws = $this->appAws(['database' => null]);

        $this->awsTab()
            ->set('awsDbClass', 'm5.large')
            ->set('awsDbStorage', '5')
            ->call('awsDatabaseOn')
            ->assertHasErrors(['awsDbClass', 'awsDbStorage'])
            ->set('awsQueueNames', 'Bad Name!')
            ->call('awsQueuesOn')
            ->assertHasErrors(['awsQueueNames']);

        $this->assertNull($this->sent('POST', '/api/apps/shop/aws/database'));
        $this->assertNull($this->sent('POST', '/api/apps/shop/aws/queues'));
    }

    #[Test]
    public function turning_the_database_off_says_yes_as_the_api_asks(): void
    {
        $this->awsTab()->call('awsDatabaseOff')->assertSet('jobRunning', true);

        $this->assertSame(['yes' => true], $this->sent('DELETE', '/api/apps/shop/aws/database'));
    }

    #[Test]
    public function the_queues_and_the_cache_are_sent_as_the_form_says(): void
    {
        $this->awsTab()
            ->set('awsQueueNames', 'default, PDF, default')
            ->call('awsQueuesOn')
            ->call('awsCacheOff');

        $this->assertSame(['names' => ['default', 'pdf']], $this->sent('POST', '/api/apps/shop/aws/queues'));
        $this->assertNotNull($this->sent('DELETE', '/api/apps/shop/aws/cache'));
    }

    #[Test]
    public function a_wordpress_app_has_its_database_on_rds_and_no_cache_or_queues(): void
    {
        $this->appInfo['framework'] = 'wordpress';
        $this->aws = $this->appAws(['target' => 'wp-config', 'database' => null, 'cache' => null, 'queues' => null]);

        $this->awsTab()
            ->assertPageSays('Database on RDS')
            ->assertPageSays('Copy without a maintenance mode')
            ->assertDontSee('Cache on ElastiCache')
            ->assertDontSee('Jobs on SQS');
    }

    #[Test]
    public function an_older_server_says_what_to_run_and_shows_no_form(): void
    {
        $this->aws = array_diff_key($this->appAws(), array_flip(['database', 'cache', 'queues']));

        $this->awsTab()
            ->assertPageSays('need an up-to-date Cipi on this server')
            ->assertDontSee('Database on RDS')
            ->assertDontSee('Jobs on SQS');
    }

    #[Test]
    public function the_server_page_lists_the_instances_and_gives_the_fourth_policy(): void
    {
        TestableScreen::query(['tab' => 'aws'])->test(ServerManage::class, ['serverId' => $this->server->id])
            ->call('init')
            ->assertPageSays('RDS and ElastiCache')
            ->assertSee('cipi-0abc12345def67890-db')
            ->assertListed('tab.aws.instances', ['id' => 'cipi-0abc12345def67890-db', 'shared' => true, 'apps' => ['shop', 'blog']])
            ->assertListed('tab.aws.instances', ['id' => 'cipi-shop-1a2b', 'shared' => false, 'app' => 'shop'])
            ->assertPageSays(["instance.apps.join(', ')", "t('of :app', { app: instance.app"])
            ->assertSee('172.31.200.0/27')
            ->assertDontSee('cipi-server-data')
            ->call('loadAwsPolicy')
            ->assertSee('cipi-server-data')
            ->assertSee('RdsInstances');
    }
}
