<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Livewire\AppDetail;
use CipiGui\Models\CipiServer;
use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.18.0: a certificate of your own for an app — read, installed, replaced
 * and removed from Domains & SSL, next to the Let's Encrypt one.
 */
class Release4180Test extends TestCase
{
    private const CERT = "-----BEGIN CERTIFICATE-----\nMIIBleaf\n-----END CERTIFICATE-----\n";

    private const KEY = "-----BEGIN PRIVATE KEY-----\nMIIEsecret\n-----END PRIVATE KEY-----\n";

    private const WRONG_KEY = "-----BEGIN PRIVATE KEY-----\nMIIEwrong\n-----END PRIVATE KEY-----\n";

    private CipiServer $server;

    /** A server that knows the routes of a certificate of your own. */
    private bool $knowsCustom = true;

    /** @var array<string, mixed>|null the certificate of its own shop has */
    private ?array $cert = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $method = $request->method();

            if ($path === '/api/apps/shop' && $method === 'GET') {
                return Http::response(['data' => ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false,
                    'aliases' => ['www.shop.example.com'], 'repository' => 'git@github.com:acme/shop.git', 'branch' => 'main', 'force_https' => true]]);
            }
            if ($path === '/api/apps/shop/ssl/custom' && ! $this->knowsCustom) {
                return Http::response(['message' => 'The route api/apps/shop/ssl/custom could not be found.'], 404);
            }

            return match (true) {
                $path === '/api/apps/shop/ssl/custom' && $method === 'GET' => Http::response(['data' => $this->certView()]),
                $path === '/api/apps/shop/ssl/custom' && $method === 'PUT' => $this->fakeInstall($request->data()),
                $path === '/api/apps/shop/ssl/custom' && $method === 'DELETE' => $this->fakeRemove(),
                $path === '/api/apps/shop/ssl' && $method === 'POST' => Http::response(['job_id' => 'job-ssl', 'status' => 'pending'], 202),
                default => Http::response(['data' => []]),
            };
        });

        $this->server = $this->server();
        $this->actingAs($this->admin());
        session(['cipi_gui_server_id' => $this->server->id]);
    }

    /** @return array<string, mixed> what GET /api/apps/shop/ssl/custom answers */
    private function certView(): array
    {
        return $this->cert ?? ['app' => 'shop', 'installed' => false, 'active' => false, 'names' => [], 'subject' => null, 'issuer' => null, 'self_signed' => false,
            'not_before' => null, 'not_after' => null, 'expires_at' => null, 'days_left' => null, 'chain_length' => 0, 'fingerprint_sha256' => null];
    }

    /** @param  array<string, mixed>  $body */
    private function fakeInstall(array $body): \GuzzleHttp\Promise\PromiseInterface
    {
        if (($body['private_key'] ?? '') === self::WRONG_KEY) {
            return Http::response(['error' => 'The private key is not the key of this certificate'], 422);
        }
        $this->cert = ['app' => 'shop', 'installed' => true, 'active' => true, 'names' => ['shop.example.com'], 'subject' => 'CN=shop.example.com', 'issuer' => 'CN=Example CA',
            'self_signed' => false, 'not_before' => 'Dec  4 00:00:00 2026 GMT', 'not_after' => 'Dec 24 00:00:00 2026 GMT', 'expires_at' => '2026-12-24T00:00:00Z',
            'days_left' => 20, 'chain_length' => 2, 'fingerprint_sha256' => 'AB:CD'];

        return Http::response(['data' => $this->cert, 'notes' => ['Not covered by this certificate: www.shop.example.com'], 'message' => 'Certificate installed']);
    }

    private function fakeRemove(): \GuzzleHttp\Promise\PromiseInterface
    {
        if ($this->cert === null) {
            return Http::response(['error' => "App 'shop' has no certificate of its own"], 404);
        }
        $this->cert = null;

        return Http::response(['data' => $this->certView(), 'notes' => [], 'message' => 'Certificate removed']);
    }

    private function domainsTab(): \Livewire\Features\SupportTesting\Testable
    {
        return Livewire::withQueryParams(['tab' => 'domains'])->test(AppDetail::class, ['name' => 'shop']);
    }

    /** @return array<string, mixed>|null the body of the last request of this method to this path */
    private function sent(string $method, string $path): ?array
    {
        $sent = Http::recorded(fn (Request $r) => $r->method() === $method && parse_url($r->url(), PHP_URL_PATH) === $path);

        return $sent->isEmpty() ? null : $sent->last()[0]->data();
    }

    #[Test]
    public function the_version_is_4_18_0(): void
    {
        $this->assertTrue(version_compare(Theme::VERSION, '4.18.0', '>='));
    }

    #[Test]
    public function an_app_served_with_lets_encrypt_can_be_given_a_certificate_of_its_own(): void
    {
        $page = $this->domainsTab()
            ->assertSet('customCertLoaded', true)
            ->assertSeeHtml('data-ssl-card="letsencrypt"')
            ->assertSeeHtml('data-custom-cert="none"')
            ->assertSee('Issue / renew certificate')
            ->assertSee('Install a certificate')
            ->assertDontSeeHtml('data-custom-cert-form');

        $page->call('openCustomCertForm')
            ->assertSeeHtml('data-custom-cert-form')
            ->set('customCertPem', self::CERT)
            ->call('installCustomCert', self::KEY)
            ->assertHasNoErrors()
            ->assertSet('customCertForm', false)
            ->assertSet('customCertPem', '')
            ->assertSeeHtml('data-ssl-card="custom"')
            ->assertSeeHtml('data-custom-cert="served"')
            ->assertSeeHtml('data-custom-cert-expiry="amber"')
            ->assertSee('Expires in 20 days')
            ->assertSee('CN=Example CA')
            ->assertSeeHtml('data-custom-cert-note')
            ->assertSee('Not covered by this certificate: www.shop.example.com')
            ->assertSee('Install the next one')
            ->assertDontSee('Issue / renew certificate')
            ->assertDontSee('MIIEsecret');

        $this->assertSame(['certificate' => self::CERT, 'private_key' => self::KEY], $this->sent('PUT', '/api/apps/shop/ssl/custom'));
    }

    #[Test]
    public function what_the_server_refuses_is_said_in_the_form_and_the_key_is_not_kept(): void
    {
        $this->domainsTab()
            ->call('openCustomCertForm')
            ->set('customCertPem', self::CERT)
            ->call('installCustomCert', self::WRONG_KEY)
            ->assertSeeHtml('data-custom-cert-form')
            ->assertSeeHtml('data-custom-cert-error')
            ->assertSee('The private key is not the key of this certificate')
            ->assertSet('customCertPem', self::CERT)
            ->assertSeeHtml('data-custom-cert="none"')
            ->assertDontSee('MIIEwrong');
    }

    #[Test]
    public function what_is_not_a_certificate_and_its_key_never_leaves_the_panel(): void
    {
        $page = $this->domainsTab()->call('openCustomCertForm');

        $page->set('customCertPem', self::CERT)->call('installCustomCert', 'not a key')->assertHasErrors(['customCertKey']);
        $page->set('customCertPem', 'not a certificate')->call('installCustomCert', self::KEY)->assertHasErrors(['customCertPem']);
        $page->set('customCertPem', self::CERT)->set('customCertChain', self::WRONG_KEY)->call('installCustomCert', self::KEY)->assertHasErrors(['customCertChain']);
        $page->assertDontSee('MIIEsecret');

        $this->assertNull($this->sent('PUT', '/api/apps/shop/ssl/custom'));
    }

    #[Test]
    public function an_app_served_with_its_own_certificate_goes_back_to_lets_encrypt_only_when_asked(): void
    {
        $this->fakeInstall(['private_key' => self::KEY]);

        $page = $this->domainsTab()
            ->assertSeeHtml('data-ssl-card="custom"')
            ->assertSee('Replace with Let\'s Encrypt', false);   // the view's own text: not escaped

        // "Issue / renew" is not on the page; called anyway, it sends nothing.
        $page->call('installSsl');
        $this->assertNull($this->sent('POST', '/api/apps/shop/ssl'));

        $page->call('replaceCustomCertWithLetsEncrypt');
        $this->assertSame(['replace_custom' => true], $this->sent('POST', '/api/apps/shop/ssl'));
    }

    #[Test]
    public function the_certificate_is_removed_and_the_card_says_lets_encrypt_again(): void
    {
        $this->fakeInstall(['private_key' => self::KEY]);

        $this->domainsTab()
            ->assertSeeHtml('data-custom-cert="served"')
            ->call('removeCustomCert')
            ->assertSeeHtml('data-custom-cert="none"')
            ->assertSeeHtml('data-ssl-card="letsencrypt"')
            ->assertSee('Issue / renew certificate');

        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && parse_url($r->url(), PHP_URL_PATH) === '/api/apps/shop/ssl/custom');
    }

    #[Test]
    public function a_server_that_does_not_know_them_says_what_it_needs_and_keeps_lets_encrypt(): void
    {
        $this->knowsCustom = false;

        $this->domainsTab()
            ->assertSeeHtml('data-custom-cert="unavailable"')
            ->assertSeeHtml('data-custom-cert-unavailable')
            ->assertSee('needs an up-to-date Cipi on this server')
            ->assertSeeHtml('data-ssl-card="letsencrypt"')
            ->assertSee('Issue / renew certificate')
            ->assertDontSee('Install a certificate');
    }
}
