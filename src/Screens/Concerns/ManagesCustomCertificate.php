<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiClient;
use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;

/**
 * App → Domains & SSL → a certificate of your own: one bought from a CA,
 * issued by a company's CA or made by hand, served instead of the Let's
 * Encrypt one the server issues and renews.
 *
 * The private key is never a property of this component: it is the argument
 * of the one call that installs the certificate, so it travels once and is
 * in nothing the page keeps between requests — and the field it was typed
 * in is emptied when that call answers, whatever the answer. The certificate
 * and its chain are public text and stay in the form after a refusal, so
 * only the key is pasted again. What the server says of the certificate is
 * its names, issuer and dates, never the files.
 */
trait ManagesCustomCertificate
{
    /** What the server reads for a certificate, its chain and its key together. */
    public const CUSTOM_CERT_MAX_BYTES = 262144;

    /** @var array<string, mixed>|null what the server said of the certificate */
    #[Locked]
    public ?array $customCert = null;

    public bool $customCertLoaded = false;

    /** Why the section has nothing to show: an older server, a token without the ability. */
    #[Locked]
    public ?string $customCertUnavailable = null;

    public bool $customCertForm = false;

    public string $customCertPem = '';

    public string $customCertChain = '';

    /** Why the certificate sent was not installed: the server's words. */
    #[Locked]
    public ?string $customCertError = null;

    /** @var list<string> what the server warned about and did anyway */
    #[Locked]
    public array $customCertNotes = [];

    public function loadCustomCert(): void
    {
        $this->customCertLoaded = false;
        $this->customCertUnavailable = null;

        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $data = $this->client()->showCustomCertificate($this->appName);
            if (! array_key_exists('installed', $data)) {
                // An answer that says nothing: not an app without a certificate of its own.
                $this->customCert = null;
                $this->customCertUnavailable = self::customCertNeedsUpdate();

                return;
            }
            $this->customCert = $data;
        } catch (CipiApiException $e) {
            $this->customCert = null;
            $this->customCertUnavailable = match (true) {
                $e->getStatusCode() === 403 => 'The panel\'s token cannot read the certificate: it needs the ssl-manage ability — create a new one from Connections.',
                in_array($e->getStatusCode(), [404, 405, 501, 503], true) => self::customCertNeedsUpdate(),
                default => self::versionless(self::plainCliText($e->getMessage())),
            };
        } finally {
            $this->customCertLoaded = true;
        }
    }

    protected static function customCertNeedsUpdate(): string
    {
        return 'Installing a certificate of your own from here needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).';
    }

    /** The app is served with a certificate of the operator's own. */
    public function customCertServed(): bool
    {
        return (bool) ($this->customCert['installed'] ?? false) && (bool) ($this->customCert['active'] ?? false);
    }

    public function openCustomCertForm(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }
        $this->resetCustomCertForm();
        $this->customCertForm = true;
    }

    public function closeCustomCertForm(): void
    {
        $this->resetCustomCertForm();
    }

    protected function resetCustomCertForm(): void
    {
        $this->customCertForm = false;
        $this->customCertPem = '';
        $this->customCertChain = '';
        $this->customCertError = null;
        $this->resetErrorBag(['customCertPem', 'customCertKey', 'customCertChain']);
    }

    /**
     * Install the certificate, or the next one over the one installed. The
     * key comes as the argument of this call and goes nowhere but the server.
     */
    public function installCustomCert(string $privateKey = ''): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $key = $privateKey;
        $this->customCertError = null;
        $this->resetErrorBag(['customCertPem', 'customCertKey', 'customCertChain']);

        $wrong = self::customCertTextError($this->customCertPem, $key, $this->customCertChain);
        if ($wrong !== null) {
            $this->addError($wrong[0], $wrong[1]);

            return;
        }

        try {
            $answer = $this->client()->installCustomCertificate(
                $this->appName,
                $this->customCertPem,
                $key,
                trim($this->customCertChain) !== '' ? $this->customCertChain : null,
            );
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 422) {
                // The server's reason — a key that is not the certificate's, a name it is not valid for.
                $this->customCertError = self::versionless(self::plainCliText($e->getMessage()));

                return;
            }
            $this->handleApiError($e);

            return;
        }

        $this->resetCustomCertForm();
        $this->customCert = $answer['data'];
        $this->customCertNotes = $answer['notes'];
        $this->loadApp();
        $this->dispatch('notify', type: 'success', message: 'Certificate installed. Nothing renews it: install the next one before it expires.');
    }

    /** Back to the Let's Encrypt certificate, or to http:// when the app has none. */
    public function removeCustomCert(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        try {
            $answer = $this->client()->removeCustomCertificate($this->appName);
        } catch (CipiApiException $e) {
            if ($e->getStatusCode() === 404) {
                $this->loadCustomCert();
            }
            $this->handleApiError($e);

            return;
        }

        $this->resetCustomCertForm();
        $this->customCert = $answer['data'];
        $this->customCertNotes = $answer['notes'];
        $this->loadApp();
        $this->dispatch('notify', type: 'success', message: 'Certificate removed.');
    }

    /** Let's Encrypt's certificate over the one of your own: issued first, then yours is removed. */
    public function replaceCustomCertWithLetsEncrypt(): void
    {
        if (! $this->allowed('edit')) {
            return;
        }

        $this->startJob("Let's Encrypt certificate", fn (CipiApiClient $api) => $api->installSsl($this->appName, true));
    }

    /**
     * What is wrong with the text, told before anything leaves the panel: the
     * field and the reason, or null. The server checks the rest. A reason
     * never quotes the key.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function customCertTextError(string $certificate, string $key, string $chain = ''): ?array
    {
        $labels = static function (string $text): array {
            preg_match_all('/^-----BEGIN ([A-Z0-9 ]+)-----\s*$/m', str_replace(["\r\n", "\r"], "\n", $text), $m);

            return $m[1];
        };
        $isKey = static fn (string $label): bool => str_ends_with($label, 'PRIVATE KEY');

        $certLabels = $labels($certificate);
        if (trim($certificate) === '') {
            return ['customCertPem', 'Paste the certificate.'];
        }
        if (! in_array('CERTIFICATE', $certLabels, true) && ! in_array('TRUSTED CERTIFICATE', $certLabels, true)) {
            return ['customCertPem', 'This is not a PEM certificate: it starts with -----BEGIN CERTIFICATE-----. A .der, .p12 or .pfx file is converted with openssl first.'];
        }
        if (array_filter($certLabels, $isKey) !== []) {
            return ['customCertPem', 'This holds a private key: the key goes in its own field.'];
        }

        $keyLabels = array_values(array_filter($labels($key), $isKey));
        if (trim($key) === '') {
            return ['customCertKey', 'Paste the private key of the certificate.'];
        }
        if ($keyLabels === []) {
            return ['customCertKey', 'This is not a PEM private key: it starts with -----BEGIN PRIVATE KEY-----.'];
        }
        if (count($keyLabels) > 1) {
            return ['customCertKey', 'This holds more than one key.'];
        }
        if ($keyLabels[0] === 'ENCRYPTED PRIVATE KEY' || preg_match('/^Proc-Type:\s*4,ENCRYPTED/mi', $key)) {
            return ['customCertKey', 'This key is protected by a passphrase, and the web server could not read it. Remove it first: openssl pkey -in key.pem -out key-plain.pem'];
        }

        if (trim($chain) !== '') {
            $chainLabels = $labels($chain);
            if (array_filter($chainLabels, $isKey) !== []) {
                return ['customCertChain', 'This holds a private key: the chain is the CA\'s certificates only.'];
            }
            if (! in_array('CERTIFICATE', $chainLabels, true)) {
                return ['customCertChain', 'This is not a PEM certificate.'];
            }
        }
        if (strlen($certificate) + strlen($key) + strlen($chain) > self::CUSTOM_CERT_MAX_BYTES) {
            return ['customCertPem', 'More than '.intdiv(self::CUSTOM_CERT_MAX_BYTES, 1024).' KB: a certificate, its chain and a key are a few.'];
        }

        return null;
    }

    /**
     * When the certificate expires, in words, and how much that matters.
     *
     * @param  array<string, mixed>  $cert
     * @return array{text: string, variant: string}
     */
    public static function customCertExpiry(array $cert): array
    {
        $days = is_numeric($cert['days_left'] ?? null) ? (int) $cert['days_left'] : null;
        $date = null;
        if (is_string($cert['expires_at'] ?? null) && ($ts = strtotime($cert['expires_at'])) !== false) {
            $date = gmdate('j M Y', $ts);
        } elseif (is_string($cert['not_after'] ?? null) && $cert['not_after'] !== '') {
            $date = $cert['not_after'];
        }

        return match (true) {
            $days === null => ['text' => $date !== null ? "Expires {$date}" : 'Expiry unknown', 'variant' => 'neutral'],
            $days < 0 => ['text' => 'Expired '.(-$days).' '.(-$days === 1 ? 'day' : 'days').' ago'.($date !== null ? " ({$date})" : ''), 'variant' => 'red'],
            $days === 0 => ['text' => 'Expires today'.($date !== null ? " ({$date})" : ''), 'variant' => 'red'],
            default => [
                'text' => "Expires in {$days} ".($days === 1 ? 'day' : 'days').($date !== null ? " ({$date})" : ''),
                'variant' => $days <= 30 ? 'amber' : 'green',
            ],
        };
    }
}
