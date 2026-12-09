{{-- App → SBOM: what the release is made of (cipi app sbom). Included by livewire/app-detail. --}}
@php
    $sb = $sbom ?? null;
    $groups = $sb ? $this->sbomGroups() : [];
    $counts = is_array($sb['counts'] ?? null) ? $sb['counts'] : [];
    $generated = \CipiGui\Support\Clock::local($sb['generated_at'] ?? null);
@endphp
<div class="space-y-4" data-app-sbom>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="card-title flex items-center gap-2"><x-cipi::icon name="package" /> Software bill of materials</h2>
            <p class="card-subtitle">Every component of the live release, read on the server from the files its package managers left in it — nothing is fetched. Hand it over as CycloneDX or SPDX to a scanner, a customer or an auditor.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="sbomDev"> Development dependencies</label>
            <button type="button" class="btn btn-secondary btn-sm" wire:click="loadSbom" wire:loading.attr="disabled" wire:target="loadSbom"><x-cipi::icon name="refresh" /> Read again</button>
        </div>
    </div>

    @if(! $sbomLoaded)
        <div class="card"><div class="skeleton h-32 w-full"></div></div>
    @elseif($sbomUnavailable)
        <x-cipi::alert type="info">{{ $sbomUnavailable }}</x-cipi::alert>
    @elseif($sb)
        <div class="card" data-sbom-summary>
            <div class="card-header">
                <div>
                    <h3 class="card-title flex items-center gap-2">
                        {{ (int) ($sb['total'] ?? 0) }} components
                        @foreach($counts as $eco => $n)
                            <span class="badge badge-neutral">{{ $eco }} {{ $n }}</span>
                        @endforeach
                    </h3>
                    <p class="card-subtitle">
                        Release <span class="font-mono">{{ $sb['release'] ?? '?' }}</span>@if(!empty($sb['commit'])) · commit <span class="font-mono">{{ substr((string) $sb['commit'], 0, 12) }}</span>@endif
                        @if(!empty($sb['sources'])) · read from {{ implode(', ', (array) $sb['sources']) }}@endif
                        @if($generated) · {{ $generated->diffForHumans() }}@endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary btn-sm" wire:click="downloadSbom('cyclonedx')" wire:loading.attr="disabled" wire:target="downloadSbom"><x-cipi::icon name="download" /> CycloneDX</button>
                    <button type="button" class="btn btn-secondary btn-sm" wire:click="downloadSbom('spdx')" wire:loading.attr="disabled" wire:target="downloadSbom"><x-cipi::icon name="download" /> SPDX</button>
                </div>
            </div>
            @if(!empty($sb['warnings']))
                <div class="px-5 pb-4 space-y-2">
                    @foreach((array) $sb['warnings'] as $w)
                        <x-cipi::alert type="warn">{{ $w }}</x-cipi::alert>
                    @endforeach
                </div>
            @endif
            @if((int) ($sb['total'] ?? 0) > 0)
                <div class="px-5 pb-4">
                    <input type="search" wire:model.live.debounce.250ms="sbomFilter" placeholder="Filter by name, version, license…" aria-label="Filter components" class="w-full">
                </div>
            @endif
        </div>

        @if((int) ($sb['total'] ?? 0) === 0)
            <x-cipi::alert type="info">No dependency manifest in this release: nothing to list.</x-cipi::alert>
        @elseif($groups === [])
            <p class="text-sm text-muted">Nothing matches “{{ $sbomFilter }}”.</p>
        @else
            @foreach($groups as $eco => $list)
                <div class="card" data-sbom-ecosystem="{{ $eco }}" wire:key="sbom-{{ $eco }}">
                    <div class="card-header"><h3 class="card-title">{{ $this->sbomEcosystemLabel($eco) }} <span class="badge badge-neutral">{{ count($list) }}</span></h3></div>
                    <div class="overflow-x-auto px-5 pb-5">
                        <table class="table-compact table-plain table-fit w-full">
                            <thead><tr><th>Component</th><th>Version</th><th>License</th><th></th></tr></thead>
                            <tbody>
                                @foreach($list as $c)
                                    <tr wire:key="sbom-{{ $eco }}-{{ $loop->index }}">
                                        <td class="font-mono text-xs" title="{{ $c['purl'] ?? '' }}">{{ $this->sbomName($c) }}@if(str_starts_with((string) ($c['group'] ?? ''), 'wordpress-')) <span class="text-muted">({{ substr((string) $c['group'], 10) }})</span>@endif</td>
                                        <td class="font-mono text-xs">{{ ($c['version'] ?? '') !== '' ? $c['version'] : '—' }}</td>
                                        <td class="text-xs text-muted">{{ !empty($c['licenses']) ? implode(' OR ', (array) $c['licenses']) : '—' }}</td>
                                        <td class="text-right">@if(!empty($c['dev']))<span class="badge badge-neutral">dev</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif
        <p class="field-hint">On the server: <code>sudo cipi app sbom {{ $appName }} --format=cyclonedx</code> — a past release with <code>--release=</code>. The NIS2 evidence bundle of <code>sudo cipi compliance report</code> has the SBOM of every app.</p>
    @endif
</div>
