<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\Access;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * Server → Certificates: the certificate authorities of a private network.
 *
 * - The CAs of your own the server trusts besides the public ones
 *   (`cipi ssl trust`): curl and the post-deploy health check, PHP, Git,
 *   Composer and certbot on the server then trust what they sign — an app
 *   served with a certificate of the company's CA, an internal Git server,
 *   that CA's ACME server.
 * - Where new certificates are asked for (`cipi ssl acme`): Let's Encrypt, or
 *   the ACME server of that CA (step-ca, Vault PKI, EJBCA…) for a server the
 *   internet cannot reach. Each certificate renews where it was issued.
 *
 * Synchronous: a certificate or an EAB key goes to the server in the request,
 * and the HMAC key never comes back (the field is emptied once saved).
 */
trait ManagesCertificateAuthorities
{
    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $trustedCas = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $acmeCa = [];

    public string $caPem = '';

    public string $caName = '';

    public string $acmeServer = '';

    public string $acmeEabKid = '';

    public string $acmeEabHmac = '';

    #[Locked]
    public ?string $caRefused = null;

    #[Locked]
    public ?string $acmeRefused = null;

    public function loadCertificateAuthorities(): void
    {
        $this->caRefused = null;
        $this->acmeRefused = null;
        $this->trustedCas = $this->client()->trustedCas();
        $this->acmeCa = $this->client()->acme();
        if ($this->acmeServer === '') {
            $this->acmeServer = (string) ($this->acmeCa['server'] ?? '');
        }
        if ($this->acmeEabKid === '') {
            $this->acmeEabKid = (string) ($this->acmeCa['eab_kid'] ?? '');
        }
    }

    /** What is wrong with the pasted text, or null: one PEM certificate, no key. */
    public static function caPemError(string $pem): ?string
    {
        if (preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----/', $pem)) {
            return 'That holds a private key: a CA is trusted by its certificate alone. Paste the certificate only.';
        }
        $n = preg_match_all('/^-----BEGIN CERTIFICATE-----\s*$/m', str_replace(["\r\n", "\r"], "\n", $pem));
        if ($n === 0) {
            return 'Paste the CA\'s certificate in PEM: it starts with -----BEGIN CERTIFICATE-----.';
        }
        if ($n > 1) {
            return $n.' certificates: one CA at a time — its root, and an intermediate on its own only if a client needs it.';
        }

        return null;
    }

    public function trustCa(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        $this->resetErrorBag(['caPem', 'caName']);
        $this->caRefused = null;
        if ($error = self::caPemError($this->caPem)) {
            $this->addError('caPem', $error);

            return;
        }
        $name = strtolower(trim($this->caName));
        if ($name !== '' && ! preg_match('/^[a-z0-9][a-z0-9-]{0,47}$/', $name)) {
            $this->addError('caName', 'Lowercase letters, digits and -, 48 at most — or leave it empty: the name comes from the certificate.');

            return;
        }

        try {
            $ca = $this->client()->trustCa($this->caPem, $name !== '' ? $name : null);
            $this->caPem = '';
            $this->caName = '';
            $this->trustedCas = $this->client()->trustedCas();
            $this->dispatch('notify', type: 'success', message: ($ca['added'] ?? true) === false
                ? 'Already trusted, as '.($ca['name'] ?? '?').'.'
                : 'Trusted: '.($ca['name'] ?? '?').'.');
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                $this->caRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);
        }
    }

    public function untrustCa(string $name): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        $this->caRefused = null;
        try {
            $this->trustedCas = $this->client()->untrustCa($name);
            $this->dispatch('notify', type: 'success', message: 'No longer trusted: '.$name.'.');
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }

    public function saveAcme(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        $this->resetErrorBag(['acmeServer', 'acmeEabKid', 'acmeEabHmac']);
        $this->acmeRefused = null;
        $server = trim($this->acmeServer);
        if (! preg_match('#^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~%/-]*)?$#', $server)) {
            $this->addError('acmeServer', 'The https:// address of the ACME directory, e.g. https://ca.internal:9000/acme/acme/directory');

            return;
        }
        $kid = trim($this->acmeEabKid);
        $hmac = trim($this->acmeEabHmac);
        // The key id is shown again after a save; the HMAC key is not. A key id
        // alone, with a binding already saved, keeps the one the server has.
        $keepBinding = $hmac === '' && $kid !== '' && (bool) ($this->acmeCa['eab'] ?? false)
            && $kid === (string) ($this->acmeCa['eab_kid'] ?? '') && $server === (string) ($this->acmeCa['server'] ?? '');
        if ($keepBinding) {
            $this->dispatch('notify', type: 'info', message: 'Nothing changed: to replace the account binding, enter its HMAC key too.');

            return;
        }
        if (($kid === '') !== ($hmac === '')) {
            $this->addError($kid === '' ? 'acmeEabKid' : 'acmeEabHmac', 'An external account binding takes both the key id and the HMAC key.');

            return;
        }

        try {
            $this->acmeCa = $this->client()->setAcme($server, $kid !== '' ? $kid : null, $hmac !== '' ? $hmac : null);
            $this->acmeEabHmac = '';
            $this->acmeServer = (string) ($this->acmeCa['server'] ?? $server);
            $this->dispatch('notify', type: 'success', message: 'New certificates are asked of '.$this->acmeServer.'.');
        } catch (CipiApiException $e) {
            $this->acmeEabHmac = '';
            if ($e->getStatusCode() === 422) {
                $this->acmeRefused = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);
        }
    }

    public function removeAcme(): void
    {
        if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {
            return;
        }
        $this->acmeRefused = null;
        try {
            $this->acmeCa = $this->client()->removeAcme();
            $this->acmeServer = '';
            $this->acmeEabKid = '';
            $this->acmeEabHmac = '';
            $this->dispatch('notify', type: 'success', message: "New certificates are asked of Let's Encrypt.");
        } catch (CipiApiException $e) {
            $this->handleApiError($e);
        }
    }
}
