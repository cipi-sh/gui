<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Firewall;
use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Services\Access;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Firewall tab (4.6.0, API 1.44 / Cipi 5.14.0): UFW, fail2ban, CrowdSec.
 */
class FirewallTest extends TestCase
{
    private CipiServer $server;

    /** @var array<string, array{0: array<string, mixed>, 1: int}> "METHOD path" => [body, status] */
    private array $answers = [];

    private function rule(array $r): array
    {
        return $r + ['action' => 'allow', 'proto' => 'tcp', 'from' => 'any', 'to' => 'any', 'direction' => 'in', 'interface' => '', 'app' => '', 'comment' => '',
            'family' => 'both', 'log' => false, 'kind' => 'port', 'managed_by' => '', 'protected' => false, 'removable' => true];
    }

    private function firewall(array $crowdsec = []): array
    {
        return [
            'ufw' => ['installed' => true, 'active' => true, 'default_incoming' => 'deny', 'default_outgoing' => 'allow', 'rules' => [
                $this->rule(['action' => 'deny', 'port' => 'any', 'proto' => 'any', 'from' => '192.0.2.66', 'family' => 'v4', 'kind' => 'block']),
                $this->rule(['port' => '22', 'protected' => true, 'removable' => false]),
                $this->rule(['port' => '443', 'protected' => true, 'removable' => false]),
                $this->rule(['port' => '9100', 'from' => '203.0.113.5', 'family' => 'v4', 'comment' => 'cipi metrics', 'managed_by' => 'metrics', 'removable' => false]),
                $this->rule(['port' => '5432', 'from' => '10.0.0.0/8', 'family' => 'v4']),
            ]],
            'protected_ports' => [22, 80, 443],
            'zero_trust' => ['lock_http' => false, 'lock_ssh' => false],
            'fail2ban' => ['installed' => true, 'running' => true, 'attempts' => 3, 'attempts_default' => 3, 'attempts_custom' => null, 'attempts_pending' => false,
                'findtime' => 3600, 'bantime' => 86400, 'jails' => [['jail' => 'sshd', 'banned' => ['198.51.100.20'], 'count' => 1, 'total' => 9, 'failed' => 2]]],
            'crowdsec' => $crowdsec + ['installed' => false, 'running' => false, 'bouncer' => 'not installed', 'mode' => '', 'rescue' => 'stopped', 'rescue_port' => null,
                'allowlist' => [], 'decisions' => [], 'ram_available_mb' => 2048, 'ram_required_mb' => 512, 'enable_blockers' => []],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $fw = $this->firewall();
        $changed = ['data' => $fw, 'message' => 'done'];
        $this->answers = [
            'GET /api/firewall' => [['data' => $fw], 200],
            'POST /api/firewall/rules' => [$changed, 200],
            'DELETE /api/firewall/rules' => [$changed, 200],
            'POST /api/firewall/blocks' => [$changed, 200],
            'DELETE /api/firewall/blocks' => [$changed, 200],
            'PUT /api/firewall/attempts' => [$changed, 200],
            'DELETE /api/firewall/bans' => [$changed, 200],
            'POST /api/firewall/crowdsec/enable' => [['job_id' => '11111111-2222-4333-8444-555555555555', 'status' => 'pending'], 202],
        ];

        Http::fake(function (Request $request) {
            $key = $request->method().' '.parse_url($request->url(), PHP_URL_PATH);
            [$body, $status] = $this->answers[$key] ?? [['data' => []], 200];

            return Http::response($body, $status);
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function sent(string $method, string $path): ?Request
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path);

        return $sent->isEmpty() ? null : $sent->last()[0];
    }

    private function tab()
    {
        return TestableScreen::open(Firewall::class, ['serverId' => $this->server->id])->call('init');
    }

    #[Test]
    public function the_server_page_has_a_firewall_tab(): void
    {
        $this->assertSame('firewall', $this->screenOf($this->get('/server/'.$this->server->publicId().'?tab=firewall'), 'server-manage')['state']['activeTab']);
        TestableScreen::open(ServerManage::class, ['serverId' => $this->server->id])
            ->call('setTab', 'firewall')
            ->assertSet('activeTab', 'firewall')
            ->assertData('tabs.firewall', 'Firewall');
    }

    #[Test]
    public function the_tab_shows_ufw_fail2ban_and_crowdsec(): void
    {
        $this->tab()
            ->assertSet('loaded', true)
            ->assertSet('unsupported', false)
            ->assertPageSays('Kept open')
            ->assertSee('Metrics')
            ->assertSee('10.0.0.0/8')
            ->assertSee('192.0.2.66')
            ->assertSee('198.51.100.20')
            ->assertSee('sshd · failed SSH logins')
            ->assertData('protected', ['22', '80', '443'])
            ->assertPageSays('Enable CrowdSec')
            ->assertSet('attempts', '3');
    }

    #[Test]
    public function a_port_is_opened_with_what_the_form_says_and_a_bad_one_is_refused_here(): void
    {
        $this->tab()
            ->set('rulePort', '8080')->set('ruleFrom', '203.0.113.0/24')->set('ruleProto', 'udp')
            ->call('addRule')
            ->assertHasNoErrors()
            ->assertSet('rulePort', '');

        $sent = $this->sent('POST', '/api/firewall/rules');
        $this->assertSame(['port' => '8080', 'from' => '203.0.113.0/24', 'proto' => 'udp'], $sent?->data());

        $this->tab()->set('rulePort', '70000')->call('addRule')->assertHasErrors('rulePort');
        $this->tab()->set('rulePort', '22')->set('ruleFrom', 'example.com')->call('addRule')->assertHasErrors('ruleFrom');
        $this->assertCount(1, Http::recorded(fn (Request $r) => $r->method() === 'POST'), 'a value the form refuses never reaches the server');
    }

    #[Test]
    public function only_a_rule_the_server_marks_removable_is_removed(): void
    {
        $tab = $this->tab();

        $tab->call('removeRule', 1); // 22, protected
        $tab->call('removeRule', 3); // 9100, Metrics'
        $tab->call('removeRule', 99);
        $this->assertNull($this->sent('DELETE', '/api/firewall/rules'));

        $tab->call('removeRule', 4)->assertDispatched('notify');
        $this->assertSame(['port' => '5432', 'from' => '10.0.0.0/8', 'proto' => 'tcp', 'action' => 'allow'], $this->sent('DELETE', '/api/firewall/rules')?->data());
    }

    #[Test]
    public function block_unblock_and_unban_take_only_what_the_page_lists(): void
    {
        $tab = $this->tab();

        $tab->set('blockAddress', '0.0.0.0/0')->call('blockAddress')->assertHasErrors('blockAddress');
        $tab->set('blockAddress', '198.51.100.23')->call('blockAddress')->assertHasNoErrors();
        $this->assertSame(['address' => '198.51.100.23'], $this->sent('POST', '/api/firewall/blocks')?->data());

        $tab->call('unblock', '203.0.113.200');
        $this->assertNull($this->sent('DELETE', '/api/firewall/blocks'));
        $tab->call('unblock', '192.0.2.66');
        $this->assertSame(['address' => '192.0.2.66'], $this->sent('DELETE', '/api/firewall/blocks')?->data());

        $tab->call('unban', '1.2.3.4');
        $this->assertNull($this->sent('DELETE', '/api/firewall/bans'));
        $tab->call('unban', '198.51.100.20');
        $this->assertSame(['ip' => '198.51.100.20'], $this->sent('DELETE', '/api/firewall/bans')?->data());
    }

    #[Test]
    public function one_ban_of_an_address_is_lifted_and_its_other_bans_stay(): void
    {
        $fw = $this->firewall();
        $fw['fail2ban']['jails'] = [
            ['jail' => 'sshd', 'banned' => ['198.51.100.20'], 'count' => 1, 'total' => 9, 'failed' => 2, 'repeat_offenders' => false,
                'bans' => [['ip' => '198.51.100.20', 'since' => '2026-12-10 10:00:00', 'until' => '2026-12-11 10:00:00', 'bantime' => 86400, 'left' => 82800, 'permanent' => false]]],
            ['jail' => 'recidive', 'banned' => ['198.51.100.20'], 'count' => 1, 'total' => 1, 'failed' => 0, 'repeat_offenders' => true,
                'bans' => [['ip' => '198.51.100.20', 'since' => '2026-12-10 10:00:00', 'until' => '2026-12-17 10:00:00', 'bantime' => 604800, 'left' => 601200, 'permanent' => false]]],
        ];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];

        $tab = $this->tab()
            ->assertSee('recidive · repeat offenders')
            ->assertSee('6d 23h left')
            ->assertPageSays('Lift all')
            ->assertData('bans.0.sources', fn (array $from) => array_column($from, 'liftable', 'from') === ['sshd' => true, 'recidive' => true])
            ->assertPageSays("t('Lift this ban only')");

        $tab->call('unban', '198.51.100.20', 'crowdsec');           // not a source of this address
        $tab->call('unban', '198.51.100.20', 'postfix');            // not a jail of the server
        $this->assertNull($this->sent('DELETE', '/api/firewall/bans'));

        $tab->call('unban', '198.51.100.20', 'recidive');
        $this->assertSame(['ip' => '198.51.100.20', 'from' => 'recidive'], $this->sent('DELETE', '/api/firewall/bans')?->data());

        $tab->call('unban', '198.51.100.20');
        $this->assertSame(['ip' => '198.51.100.20'], $this->sent('DELETE', '/api/firewall/bans')?->data());
    }

    #[Test]
    public function an_older_api_lifts_every_ban_and_offers_no_single_lift(): void
    {
        $fw = $this->firewall();
        $fw['fail2ban']['jails'][] = ['jail' => 'recidive', 'banned' => ['198.51.100.20'], 'count' => 1, 'total' => 1, 'failed' => 0];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];

        $tab = $this->tab()->assertPageSays('Lift all')->assertDontSee('title="Lift this ban only"');
        $tab->call('unban', '198.51.100.20', 'recidive');
        $this->assertNull($this->sent('DELETE', '/api/firewall/bans'));
    }

    #[Test]
    public function the_fail2ban_threshold_is_saved_or_set_back_to_the_default(): void
    {
        $tab = $this->tab();
        $tab->set('attempts', '0')->call('saveAttempts')->assertHasErrors('attempts');
        $tab->set('attempts', '5')->call('saveAttempts')->assertHasNoErrors();
        $this->assertSame(['attempts' => 5], $this->sent('PUT', '/api/firewall/attempts')?->data());

        $tab->call('defaultAttempts');
        $this->assertSame(['attempts' => null], $this->sent('PUT', '/api/firewall/attempts')?->data());
    }

    #[Test]
    public function enabling_crowdsec_is_a_job_and_what_stops_it_is_said_before(): void
    {
        $this->tab()->call('enableCrowdsec')->assertSet('jobRunning', true)->assertSet('jobLabel', 'Enable CrowdSec');
        $this->assertNotNull($this->sent('POST', '/api/firewall/crowdsec/enable'));

        $this->answers['GET /api/firewall'] = [['data' => $this->firewall(['enable_blockers' => ['Only 300 MB of RAM free: CrowdSec wants 512 MB']])], 200];
        $this->tab()->assertPageSays('This server cannot take CrowdSec now')->assertSee('Only 300 MB of RAM free');
    }

    #[Test]
    public function a_view_only_user_reads_it_and_changes_nothing(): void
    {
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [$this->server->id => Access::VIEW], []);
        $this->actingAs($member);

        $tab = $this->tab()->assertSee('198.51.100.20')->assertDontSee('Open port')->assertPageSays('Changing the firewall needs Manage access');
        $tab->set('rulePort', '8080')->call('addRule');
        $tab->call('unban', '198.51.100.20');
        $this->assertNull($this->sent('POST', '/api/firewall/rules'));
        $this->assertNull($this->sent('DELETE', '/api/firewall/bans'));
    }

    #[Test]
    public function an_older_server_says_what_to_update(): void
    {
        $this->answers['GET /api/firewall'] = [['message' => 'Not Found'], 404];
        $this->tab()->assertSet('unsupported', true)->assertPageSays('an up-to-date Cipi')->assertPageSays('firewall-manage')->assertDontSee('5.14.0');

        $this->answers['GET /api/firewall'] = [['error' => 'The firewall from the panel needs Cipi 5.14.0+ — this server runs Cipi 5.13.1. Run: cipi self-update'], 503];
        $this->tab()->assertSet('unsupported', true)->assertSee('needs an update of Cipi on this server')->assertDontSee('5.13.1');
    }

    #[Test]
    public function a_zero_trust_lock_is_named_by_who_holds_it(): void
    {
        $fw = $this->firewall();
        // A server that does not say who holds a lock: Cloudflare, as it always was.
        $fw['zero_trust'] = ['lock_http' => true, 'lock_ssh' => false];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];
        $this->tab()->assertData('ztLocks.mesh', false)->assertSee('Zero Trust keeps 80/443 to Cloudflare')->assertData('ztLocks.commands', ['sudo cipi zt unlock http']);

        // SSH locked to the mesh network: its name and its own command.
        $fw['zero_trust'] = ['lock_http' => false, 'lock_ssh' => true, 'by' => ['http' => [], 'ssh' => ['tailscale']]];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];
        $this->tab()->assertSee('Zero Trust keeps SSH to the Tailscale network')->assertSee('cipi zt tailscale unlock ssh')->assertDontSee('cipi zt ssh unlock');

        $fw['zero_trust'] = ['lock_http' => false, 'lock_ssh' => false, 'by' => ['http' => [], 'ssh' => []]];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];
        $this->tab()->assertData('ztLocks', null);
    }

    /** HTTP/2 and HTTP/3 as a server reports them: both off, on a patched nginx, three apps on HTTPS. */
    private function protocols(array $http2 = [], array $http3 = [], array $nginx = []): array
    {
        return [
            'nginx' => $nginx + ['version' => '1.31.9', 'security' => 'patched', 'floor' => '1.31.9'],
            'http2' => $http2 + ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => []],
            'http3' => $http3 + ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => [], 'https_vhosts' => 3, 'vhosts' => 0, 'without' => [], 'udp' => 'closed', 'held_by' => []],
        ];
    }

    /** The server reports them, and answers each change with the firewall as it is. */
    private function withProtocols(array $protocols): void
    {
        $fw = $this->firewall() + ['protocols' => $protocols];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];
        foreach (['PUT', 'DELETE'] as $method) {
            foreach (['http2', 'http3'] as $protocol) {
                $this->answers[$method.' /api/firewall/'.$protocol] = [['data' => $fw, 'message' => 'done'], 200];
            }
        }
    }

    #[Test]
    public function http2_and_http3_are_turned_on_and_off_from_their_card(): void
    {
        $this->withProtocols($this->protocols());
        $tab = $this->tab()
            ->assertData('protocols.blocked', null)
            ->assertData('protocols.http2.can_enable', true)->assertData('protocols.http3.can_enable', true)
            ->assertPageSays(['HTTP/2 and HTTP/3', "void s.call('setProtocol', protocol, on)"]);

        $tab->call('setProtocol', 'http2', true)->assertDispatched('notify');
        $this->assertNotNull($this->sent('PUT', '/api/firewall/http2'));
        $tab->call('setProtocol', 'http3', true);
        $this->assertNotNull($this->sent('PUT', '/api/firewall/http3'));
        // Off: only what is on.
        $tab->call('setProtocol', 'http3', false);
        $this->assertNull($this->sent('DELETE', '/api/firewall/http3'));

        $this->withProtocols($this->protocols(['enabled' => true], ['enabled' => true, 'vhosts' => 2, 'without' => ['old'], 'udp' => 'open']));
        $on = $this->tab()
            ->assertData('protocols.http3.vhosts', 2)->assertData('protocols.http3.https_vhosts', 3)
            ->assertData('protocols.http3.without', ['old'])->assertData('protocols.http3.port', 'open')
            ->assertPageSays(["t(':n of :total apps on HTTPS answer it", '443/udp is open in this firewall', 'Left without it'])
            ->assertData('protocols.http2.enabled', true)->assertData('protocols.http2.can_enable', false);
        $on->call('setProtocol', 'http3', false);
        $on->call('setProtocol', 'http2', false);
        $this->assertNotNull($this->sent('DELETE', '/api/firewall/http3'));
        $this->assertNotNull($this->sent('DELETE', '/api/firewall/http2'));

        // Only the two, whatever the request names.
        $on->call('setProtocol', 'spdy', true);
        $on->call('setProtocol', '../zt', false);
        $this->assertCount(4, Http::recorded(fn (Request $r) => $r->method() !== 'GET'));
    }

    #[Test]
    public function neither_is_offered_on_an_nginx_that_lacks_the_fixes_or_cannot_do_it(): void
    {
        $this->withProtocols($this->protocols(nginx: ['version' => '1.31.8', 'security' => 'vulnerable']));
        $tab = $this->tab()
            ->assertData('protocols.blocked', fn (?string $b) => str_contains((string) $b, 'nginx 1.31.8 lacks the latest security fixes'))
            ->assertPageSays('sudo cipi nginx upgrade')
            ->assertData('protocols.http2.can_enable', false)
            ->assertData('protocols.http3.can_enable', false);
        // …and a request made up for it never reaches the server.
        $tab->call('setProtocol', 'http2', true)->assertDispatched('notify');
        $tab->call('setProtocol', 'http3', true);
        $this->assertCount(0, Http::recorded(fn (Request $r) => $r->method() !== 'GET'));

        $this->withProtocols($this->protocols(http3: ['available' => false, 'reason' => 'nginx 1.31.9 is built without HTTP/3 — nginx.org mainline has it: cipi nginx upgrade']));
        $this->tab()
            ->assertSee('is built without HTTP/3')
            ->assertData('protocols.http2.can_enable', true)
            ->assertData('protocols.http3.can_enable', false);

        // QUIC set up by hand: the server would refuse, so it is not offered.
        $this->withProtocols($this->protocols(http3: ['elsewhere' => ['/etc/nginx/sites-enabled/own']]));
        $this->tab()->assertSee('/etc/nginx/sites-enabled/own')->assertData('protocols.http3.can_enable', false);
    }

    #[Test]
    public function the_port_of_http3_follows_the_zero_trust_lock_and_a_closed_one_is_said(): void
    {
        $this->withProtocols($this->protocols(['enabled' => true], ['enabled' => true, 'vhosts' => 3, 'udp' => 'closed', 'held_by' => ['cloudflare']]));
        $this->tab()
            ->assertData('protocols.http3.port', 'held')
            ->assertData('protocols.http3.holders', ['Cloudflare'])
            ->assertPageSays("which Zero Trust keeps to :holders");

        // Closed, and nobody holds it: said, with the way to open it again.
        $this->withProtocols($this->protocols([], ['enabled' => true, 'vhosts' => 3, 'udp' => 'closed']));
        $tab = $this->tab()->assertData('protocols.http3.port', 'closed')->assertPageSays('Check it again')->assertPageSays('HTTP/2 is off');
        $tab->call('setProtocol', 'http3', true);
        $this->assertNotNull($this->sent('PUT', '/api/firewall/http3'), 'on again while it is on: the server checks the vhosts and the port once more');

        // Its rule in the list is HTTP/3's, not one of the ports the server is reached on.
        $fw = $this->firewall() + ['protocols' => $this->protocols([], ['enabled' => true, 'vhosts' => 3, 'udp' => 'open'])];
        $fw['ufw']['rules'] = [$this->rule(['port' => '443', 'proto' => 'udp', 'comment' => 'cipi-http3', 'managed_by' => 'http3', 'protected' => true, 'removable' => false])];
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];
        $this->tab()->assertSee('443/udp')->assertDontSee('Kept open')->assertPageSays('HTTP/3\'s port');
    }

    #[Test]
    public function a_server_that_does_not_report_them_says_to_update_and_a_viewer_changes_nothing(): void
    {
        $tab = $this->tab()->assertData('protocols', null)->assertPageSays(['if (p === null) {', 'sudo cipi self-update']);
        $tab->call('setProtocol', 'http2', true);
        $this->assertNull($this->sent('PUT', '/api/firewall/http2'));

        $this->withProtocols($this->protocols(['enabled' => true]));
        $member = $this->member();
        Access::replaceGrants((int) $member->getKey(), [$this->server->id => Access::VIEW], []);
        $this->actingAs($member);
        $viewer = $this->tab()
            ->assertPageSays('Changing them needs Manage access')
            ->assertData('canManage', false);
        $viewer->call('setProtocol', 'http2', false);
        $viewer->call('setProtocol', 'http3', true);
        $this->assertCount(0, Http::recorded(fn (Request $r) => $r->method() !== 'GET'));
    }

    #[Test]
    public function an_nginx_nobody_updates_at_night_is_said_while_one_of_them_is_on(): void
    {
        $this->withProtocols($this->protocols(['enabled' => true], nginx: ['autoupdate' => false]));
        $this->tab()->assertData('protocols.unattended', true)->assertPageSays(['(p.blocked !== null || p.unattended) && (', 'sudo cipi autoupdate on nginx']);

        $this->withProtocols($this->protocols(nginx: ['autoupdate' => false]));
        $this->tab()->assertData('protocols.unattended', false);
    }

    #[Test]
    public function the_servers_refusal_of_a_protocol_is_shown_as_it_said_it(): void
    {
        $this->withProtocols($this->protocols());
        $this->answers['PUT /api/firewall/http3'] = [['error' => 'nginx did not open 443/udp — nothing changed'], 422];
        $this->tab()->call('setProtocol', 'http3', true)->assertSet('error', 'nginx did not open 443/udp — nothing changed');
    }

    #[Test]
    public function the_servers_refusal_is_shown_as_it_said_it(): void
    {
        $this->answers['POST /api/firewall/rules'] = [['error' => 'Zero Trust keeps 80/443 to Cloudflare (cipi zt lock http): an allow to everyone would reopen them'], 422];
        $this->tab()->set('rulePort', '443')->call('addRule')
            ->assertSet('error', 'Zero Trust keeps 80/443 to Cloudflare (cipi zt lock http): an allow to everyone would reopen them')
            ->assertSet('rulePort', '443');
    }

    // ── CrowdSec without its rescue listener (4.25.0, API 1.60 / Cipi 5.32.0) ──

    private function knowsRescue(array $crowdsec = []): void
    {
        $fw = $this->firewall($crowdsec + ['rescue_off' => false, 'rescue_console_access' => false, 'recovery' => []]);
        $this->answers['GET /api/firewall'] = [['data' => $fw], 200];
        $this->answers['POST /api/firewall/crowdsec/rescue'] = [['data' => $fw, 'message' => 'done'], 200];
    }

    #[Test]
    public function crowdsec_can_be_enabled_without_the_rescue_and_the_ways_back_are_listed(): void
    {
        $this->knowsRescue(['recovery' => [['kind' => 'mesh', 'detail' => 'Tailscale: SSH from any device of the network']]]);
        $this->tab()
            ->assertPageSays('Without the rescue listener')
            ->set('csNoRescue', true)
            ->assertSee('Tailscale: SSH from any device of the network')
            ->assertPageSays('this panel: its address goes on the allowlist')
            ->set('csConsoleAccess', true)
            ->call('enableCrowdsec')
            ->assertSet('jobLabel', 'Enable CrowdSec without the rescue');
        $this->assertSame(['rescue' => false, 'console_access' => true], $this->sent('POST', '/api/firewall/crowdsec/enable')?->data());
    }

    #[Test]
    public function an_older_server_is_not_sent_a_rescue_choice(): void
    {
        $this->tab()->assertDontSee('Without the rescue listener')->set('csNoRescue', true)->call('enableCrowdsec')->assertSet('jobLabel', 'Enable CrowdSec');
        $this->assertSame([], $this->sent('POST', '/api/firewall/crowdsec/enable')?->data());
    }

    #[Test]
    public function the_rescue_is_turned_off_and_on_from_the_tab(): void
    {
        $this->knowsRescue(['installed' => true, 'running' => true, 'bouncer' => 'running', 'rescue' => 'listening', 'rescue_port' => 47123]);
        $this->tab()->assertPageSays('Turn the rescue off')->assertPageSays('none was found')->assertPageSays('The provider\'s console is my way back')
            ->set('csConsoleAccess', true)->call('crowdsecRescueOff')->assertSet('error', null);
        $this->assertSame(['enabled' => false, 'console_access' => true], $this->sent('POST', '/api/firewall/crowdsec/rescue')?->data());

        $this->knowsRescue(['installed' => true, 'running' => true, 'bouncer' => 'running', 'rescue' => 'off', 'rescue_off' => true,
            'recovery' => [['kind' => 'allowlist', 'detail' => '198.51.100.0/24: an address CrowdSec never bans (cipi crowdsec allow)']]]);
        $this->tab()->assertPageSays('Turn the rescue on')->assertPageSays('no port, no token')->assertSee('198.51.100.0/24: an address CrowdSec never bans')
            ->call('crowdsecRescueOn');
        $this->assertSame(['enabled' => true], $this->sent('POST', '/api/firewall/crowdsec/rescue')?->data());
    }

    #[Test]
    public function the_servers_refusal_to_turn_the_rescue_off_is_shown(): void
    {
        $this->knowsRescue(['installed' => true, 'running' => true, 'bouncer' => 'running', 'rescue' => 'listening', 'rescue_port' => 47123]);
        $this->answers['POST /api/firewall/crowdsec/rescue'] = [['error' => 'No way back after a ban without the rescue: CrowdSec drops every packet from a banned address, the panel\'s too.'], 422];
        $this->tab()->call('crowdsecRescueOff')
            ->assertSet('error', 'No way back after a ban without the rescue: CrowdSec drops every packet from a banned address, the panel\'s too.');
    }
}
