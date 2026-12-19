<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\ServerManage;
use CipiGui\Models\CipiServer;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

/**
 * Server → Certificates: where certificates come from (Let's Encrypt or the
 * ACME server of a CA of your own) and the CAs of your own the server trusts.
 */
class CertificateAuthoritiesTest extends TestCase
{
    private CipiServer $server;

    /** @var array<string, mixed> GET /api/ssl/acme */
    private array $acme = [];

    /** @var list<array<string, mixed>> GET /api/ssl/trust */
    private array $trusted = [];

    /** @var list<array{method: string, path: string, body: array<string, mixed>}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->acme = ['ca' => 'letsencrypt', 'server' => null, 'eab' => false, 'eab_kid' => null, 'set_at' => null, 'reachable' => null, 'error' => null, 'certificates' => []];
        $this->trusted = [[
            'name' => 'acme-root-ca-2026', 'subject' => 'CN=Acme Root CA 2026,O=Acme Corp', 'issuer' => 'CN=Acme Root CA 2026,O=Acme Corp',
            'expires' => '2036-12-12', 'sha256' => '3A:1F:7C', 'ca' => true, 'self_signed' => true,
        ]];

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $this->sent[] = ['method' => $request->method(), 'path' => $path, 'body' => $request->data()];

            return match (true) {
                $path === '/api/ssl/acme' && $request->method() === 'GET' => Http::response(['data' => $this->acme]),
                $path === '/api/ssl/acme' && $request->method() === 'PUT' => ($request->data()['server'] ?? '') === 'https://refused.internal/directory'
                    ? Http::response(['error' => 'https://refused.internal/directory does not answer as an ACME server: SSL certificate problem: unable to get local issuer certificate'], 422)
                    : Http::response(['data' => ['ca' => 'custom', 'server' => $request->data()['server'], 'eab' => isset($request->data()['eab_kid']), 'eab_kid' => $request->data()['eab_kid'] ?? null, 'reachable' => true, 'error' => null, 'certificates' => []]]),
                $path === '/api/ssl/acme' && $request->method() === 'DELETE' => Http::response(['data' => ['ca' => 'letsencrypt', 'server' => null, 'eab' => false, 'certificates' => []]]),
                $path === '/api/ssl/trust' && $request->method() === 'GET' => Http::response(['data' => $this->trusted]),
                $path === '/api/ssl/trust' && $request->method() === 'POST' => Http::response(['data' => ['name' => 'lab', 'added' => true, 'subject' => 'CN=Lab CA']], 201),
                str_starts_with($path, '/api/ssl/trust/') => Http::response(['data' => []]),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    private function page()
    {
        return TestableScreen::query(['tab' => 'certificates'])->test(ServerManage::class, ['serverId' => $this->server->id])->call('init');
    }

    /** @return list<array{method: string, path: string, body: array<string, mixed>}> */
    private function writes(): array
    {
        return array_values(array_filter($this->sent, fn ($r) => $r['method'] !== 'GET'));
    }

    #[Test]
    public function the_section_shows_where_certificates_come_from_and_the_trusted_cas(): void
    {
        $this->page()
            ->assertPageSays('Where certificates come from')
            ->assertPageSays('Let\'s Encrypt')
            ->assertPageSays('Trusted certificate authorities')
            ->assertSee('acme-root-ca-2026')
            ->assertSee('CN=Acme Root CA 2026,O=Acme Corp')
            ->assertSee('2036-12-12');
    }

    #[Test]
    public function an_acme_server_of_your_own_is_saved_and_the_hmac_key_is_not_kept(): void
    {
        $this->page()
            ->set('acmeServer', 'https://ca.internal:9000/acme/acme/directory')
            ->set('acmeEabKid', 'kid-1')
            ->set('acmeEabHmac', 'c2VjcmV0LWhtYWMta2V5')
            ->call('saveAcme')
            ->assertHasNoErrors()
            ->assertSet('acmeEabHmac', '')
            ->assertSet('acmeServer', 'https://ca.internal:9000/acme/acme/directory')
            ->assertDispatched('notify', type: 'success');

        $put = $this->writes()[0];
        $this->assertSame(['PUT', '/api/ssl/acme'], [$put['method'], $put['path']]);
        $this->assertSame(['server' => 'https://ca.internal:9000/acme/acme/directory', 'eab_kid' => 'kid-1', 'eab_hmac' => 'c2VjcmV0LWhtYWMta2V5'], $put['body']);
    }

    #[Test]
    public function what_is_not_an_acme_directory_or_half_a_binding_is_not_sent(): void
    {
        $this->page()->set('acmeServer', 'http://ca.internal/directory')->call('saveAcme')->assertHasErrors('acmeServer');
        $this->page()->set('acmeServer', 'https://ca.internal/directory')->set('acmeEabKid', 'kid-1')->call('saveAcme')->assertHasErrors('acmeEabHmac');
        $this->assertSame([], $this->writes());
    }

    #[Test]
    public function a_refusal_of_the_server_is_shown_in_its_words(): void
    {
        $this->page()
            ->set('acmeServer', 'https://refused.internal/directory')
            ->set('acmeEabKid', 'kid-1')
            ->set('acmeEabHmac', 'c2VjcmV0LWhtYWMta2V5')
            ->call('saveAcme')
            ->assertSet('acmeEabHmac', '')
            ->assertPageSays('Refused — nothing changed')
            ->assertSee('unable to get local issuer certificate');
    }

    #[Test]
    public function a_ca_is_trusted_from_its_pem_and_a_key_is_never_sent(): void
    {
        $pem = "-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----\n";
        $this->page()
            ->set('caPem', $pem."-----BEGIN PRIVATE KEY-----\nx\n-----END PRIVATE KEY-----\n")
            ->call('trustCa')
            ->assertHasErrors('caPem');
        $this->assertSame([], $this->writes());

        $this->page()
            ->set('caPem', $pem)
            ->set('caName', 'lab')
            ->call('trustCa')
            ->assertHasNoErrors()
            ->assertSet('caPem', '')
            ->assertDispatched('notify', type: 'success', message: 'Trusted: lab.');
        $this->assertSame(['POST', '/api/ssl/trust', ['certificate' => $pem, 'name' => 'lab']], [$this->writes()[0]['method'], $this->writes()[0]['path'], $this->writes()[0]['body']]);
    }

    #[Test]
    public function a_ca_is_removed_and_lets_encrypt_comes_back(): void
    {
        $this->page()->call('untrustCa', 'acme-root-ca-2026')->assertDispatched('notify', type: 'success');
        $this->page()->call('removeAcme')->assertSet('acmeServer', '')->assertDispatched('notify', type: 'success');
        $this->assertSame([['DELETE', '/api/ssl/trust/acme-root-ca-2026'], ['DELETE', '/api/ssl/acme']], array_map(fn ($r) => [$r['method'], $r['path']], $this->writes()));
    }
}
