<?php

namespace CipiGui\Screens\Concerns;

use CipiGui\Services\CipiApiException;
use CipiGui\Screens\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * App → SBOM: what the live release of the app is made of (`cipi app sbom`,
 * API 1.57+ / Cipi ≥ 5.29.0) — read on the server from the files the package
 * managers left in it: Composer, Cargo.lock, the Go binary or go.mod,
 * package-lock.json, WordPress core, plugins and themes. Listed here; handed
 * over as CycloneDX 1.6 or SPDX 2.3 for Dependency-Track, OSV-Scanner, Grype
 * or whoever asks for it (a customer, an auditor, a NIS2 supplier check).
 */
trait ManagesSbom
{
    /** The summary as the server gave it; null until read. */
    #[Locked]
    public ?array $sbom = null;

    public bool $sbomLoaded = false;

    /** Why nothing is shown: an older server, a token without the ability, an app never deployed. */
    #[Locked]
    public ?string $sbomUnavailable = null;

    /** Development dependencies too. */
    public bool $sbomDev = false;

    /** Narrows the list on screen; not sent to the server. */
    public string $sbomFilter = '';

    public function loadSbom(): void
    {
        $this->sbomUnavailable = null;

        try {
            $data = $this->client()->appSbom($this->appName, 'summary', $this->sbomDev);
            $data['components'] = array_values(array_filter((array) ($data['components'] ?? []), 'is_array'));
            $this->sbom = $data;
        } catch (CipiApiException $e) {
            $this->sbom = null;
            $this->sbomUnavailable = $this->sbomReason($e);
        } finally {
            $this->sbomLoaded = true;
        }
    }

    public function updatedSbomDev(): void
    {
        $this->loadSbom();
    }

    /** The document, as a file: cyclonedx or spdx. */
    public function downloadSbom(string $format): ?StreamedResponse
    {
        if (! in_array($format, ['cyclonedx', 'spdx'], true) || ! $this->allowed('view')) {
            return null;
        }
        try {
            $doc = $this->client()->appSbom($this->appName, $format, $this->sbomDev);
        } catch (CipiApiException $e) {
            $this->sbomUnavailable = $this->sbomReason($e);

            return null;
        }
        $release = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($this->sbom['release'] ?? 'current')) ?: 'current';
        $name = $this->appName.'-'.$release.($format === 'spdx' ? '.spdx.json' : '.cdx.json');
        $json = (string) json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, $name, ['Content-Type' => $format === 'spdx' ? 'application/spdx+json' : 'application/vnd.cyclonedx+json']);
    }

    /**
     * The components shown: the filter matches name, group, version, license
     * or ecosystem; grouped by ecosystem in a fixed order.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function sbomGroups(): array
    {
        $needle = mb_strtolower(trim($this->sbomFilter));
        $groups = [];
        foreach ((array) ($this->sbom['components'] ?? []) as $c) {
            if ($needle !== '') {
                $hay = mb_strtolower(implode(' ', [$c['group'] ?? '', $c['name'] ?? '', $c['version'] ?? '', implode(' ', (array) ($c['licenses'] ?? [])), $c['ecosystem'] ?? '']));
                if (! str_contains($hay, $needle)) {
                    continue;
                }
            }
            $groups[(string) ($c['ecosystem'] ?? 'other')][] = $c;
        }
        $order = ['composer' => 0, 'cargo' => 1, 'go' => 2, 'npm' => 3, 'wordpress' => 4];
        uksort($groups, fn ($a, $b) => ($order[$a] ?? 9) <=> ($order[$b] ?? 9) ?: strcmp($a, $b));
        foreach ($groups as &$list) {
            usort($list, fn ($a, $b) => strcasecmp($this->sbomName($a), $this->sbomName($b)));
        }

        return $groups;
    }

    /** vendor/package, @scope/name, or the name — a WordPress plugin says it is one. */
    public function sbomName(array $c): string
    {
        $group = (string) ($c['group'] ?? '');
        $name = (string) ($c['name'] ?? '');

        return match (true) {
            $group === '' => $name,
            str_starts_with($group, 'wordpress-') => $name,
            default => $group.'/'.$name,
        };
    }

    public function sbomEcosystemLabel(string $eco): string
    {
        return match ($eco) {
            'composer' => 'PHP — Composer',
            'cargo' => 'Rust — Cargo',
            'go' => 'Go modules',
            'npm' => 'JavaScript — npm',
            'wordpress' => 'WordPress — core, plugins, themes',
            default => ucfirst($eco),
        };
    }

    protected function sbomReason(CipiApiException $e): string
    {
        return match (true) {
            $e->getStatusCode() === 403 => 'The panel\'s token cannot read this app: create a new one from Connections.',
            $e->getStatusCode() === 409 => 'This app has no live release yet: deploy it first.',
            in_array($e->getStatusCode(), [404, 405, 501, 503], true) => 'The SBOM of an app needs an up-to-date Cipi on this server (sudo cipi self-update && sudo cipi api update).',
            default => self::versionless(self::plainCliText($e->getMessage())),
        };
    }
}
