<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Models\CipiServer;
use CipiGui\Screens\ServerManage;
use CipiGui\Screens\Testing\TestableScreen;
use CipiGui\Services\Access;
use CipiGui\Services\CipiApiException;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;

/**
 * A server can keep for its own shell the commands that give access to it
 * (`cipi api access-commands` off, #50): the page shows the command to run
 * there where the form was. The lock is the server's; a server that does not
 * say has its forms as before.
 */
class AccessCommandsTest extends TestCase
{
    private const KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAINu+yA0T1qlR7jIZ6xsIgkPSF3mfcP1NwHsNGgyUUI4G me@laptop';

    private const REFUSAL = 'This gives access to the server, and the panel may not do it here. On the server, run: sudo cipi ssh add — or let the panel do it: sudo cipi api access-commands on';

    /** What `GET /api/access-commands` answers, by host: [body, status]. */
    private array $access = [];

    private CipiServer $server;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            [$body, $status] = $this->access[$host] ?? [['message' => 'The route api/access-commands could not be found.'], 404];
            $off = $status === 200 && ($body['data']['enabled'] ?? true) === false;

            return match (true) {
                $path === '/api/access-commands' => Http::response($body, $status),
                $off && $request->method() === 'POST' && in_array($path, ['/api/ssh/keys', '/api/sync/trust'], true) => Http::response(['message' => self::REFUSAL, 'error' => self::REFUSAL, 'code' => 'access_commands_off', 'command' => 'sudo cipi ssh add'], 403),
                $path === '/api/apps' => Http::response(['data' => [['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'node' => false]]]),
                $path === '/api/sync/key' => Http::response(['data' => ['key' => self::KEY, 'fingerprint' => 'SHA256:0+Op161dtkuC']]),
                $path === '/api/sync/check' => Http::response(['data' => ['ok' => false, 'reason' => 'not-trusted', 'message' => '', 'host' => $request['host'], 'port' => $request['port'], 'user' => 'cipi']]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function says(CipiServer $server, bool $enabled, bool $chosen = true): void
    {
        $this->access[(string) parse_url((string) $server->url, PHP_URL_HOST)] = [['data' => ['supported' => true, 'enabled' => $enabled, 'chosen' => $chosen, 'change' => 'sudo cipi api access-commands on|off']], 200];
    }

    private function tab(string $tab)
    {
        return TestableScreen::query(['tab' => $tab])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init');
    }

    private function asked(): int
    {
        return Http::recorded(fn (Request $r) => str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), '/api/access-commands'))->count();
    }

    #[Test]
    public function the_sections_it_is_about_know_whether_the_server_keeps_them_for_its_shell(): void
    {
        $this->says($this->server, false);

        foreach (['ssh', 'zt', 'ip', 'backups', 'sync', 'updates'] as $tab) {
            $this->tab($tab)->assertSet('accessCommands', ['supported' => true, 'enabled' => false, 'chosen' => true]);
        }
    }

    #[Test]
    public function it_is_asked_once_for_the_page_and_again_by_refresh(): void
    {
        $this->says($this->server, false);

        $page = $this->tab('ssh')->call('setTab', 'updates')->call('setTab', 'ssh');
        $this->assertSame(1, $this->asked());

        $this->says($this->server, true);
        $page->call('refresh')->assertSet('accessCommands', ['supported' => true, 'enabled' => true, 'chosen' => true]);
        $this->assertSame(2, $this->asked());

        // A section it is not about asks nothing.
        $this->tab('php');
        $this->assertSame(2, $this->asked());
    }

    #[Test]
    public function a_server_that_does_not_say_has_its_forms_as_before(): void
    {
        $asBefore = ['supported' => false, 'enabled' => true, 'chosen' => true];

        // An older API; a token without the ability; an answer that says nothing.
        $this->tab('ssh')->assertSet('accessCommands', $asBefore)->assertSet('error', null)
            ->set('sshKey', self::KEY)->call('addSshKey')->assertSet('error', null)->assertSet('sshKey', '');
        foreach ([[['message' => 'Invalid ability provided.'], 403], [['data' => []], 200], [['data' => ['supported' => true]], 200], [['error' => 'Server Error'], 500]] as $answer) {
            $this->access[(string) parse_url((string) $this->server->url, PHP_URL_HOST)] = $answer;
            $this->tab('ssh')->assertSet('accessCommands', $asBefore)->assertSet('error', null);
        }
    }

    #[Test]
    public function what_the_server_refuses_all_the_same_is_said_with_its_words(): void
    {
        $page = $this->tab('ssh');
        $this->says($this->server, false);

        $page->set('sshKey', self::KEY)->call('addSshKey')->assertSet('error', self::REFUSAL)->assertSet('sshKey', self::KEY);
        $this->assertSame('connected', $this->server->fresh()->status ?? 'connected');

        $this->assertTrue(CipiApiException::fromResponse(403, ['error' => 'x', 'code' => 'access_commands_off'])->accessOff());
        $this->assertFalse(CipiApiException::fromResponse(403, ['message' => 'Invalid ability provided.'])->accessOff());
        $this->assertFalse(CipiApiException::fromResponse(422, ['error' => 'x', 'code' => 'access_commands_off'])->accessOff());
    }

    #[Test]
    public function a_target_that_takes_keys_at_its_shell_only_is_trusted_by_hand(): void
    {
        $target = $this->server(['name' => 'clients', 'url' => 'https://clients.example.com', 'ip' => '198.51.100.42', 'token' => 'demo-token-clients-12345']);
        $this->says($target, false);

        $page = $this->tab('sync')->call('chooseSyncPeer', $target->publicId());
        $this->assertFalse($page->viewData('tab')['sync']['byHand']);

        $page->call('checkSync')->assertSet('syncTrustByHand', true)->assertSet('syncNote', null)->assertSet('syncTrustedPeerId', 0);
        $sync = $page->viewData('tab')['sync'];
        $this->assertTrue($sync['byHand']);
        $this->assertSame('trust', $sync['state']);
        $this->assertStringContainsString('add the key below on it', $sync['verdict']);

        // Another target starts again.
        $page->call('chooseSyncPeer', '0')->assertSet('syncTrustByHand', false);
    }

    #[Test]
    public function someone_who_only_views_the_server_is_told_too(): void
    {
        $this->says($this->server, true, false);
        $viewer = $this->member();
        Access::replaceGrants($viewer->id, [$this->server->id => Access::VIEW], []);
        $this->actingAs($viewer);

        $this->tab('overview')->assertSet('accessCommands', ['supported' => true, 'enabled' => true, 'chosen' => false]);
    }
}
