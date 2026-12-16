<?php
// Standalone checks for the parts of the panel that do not need the framework
// (php tests/standalone.php — no vendor/ required): the pure helpers behind
// the deploy history, the dump upload and the saved commands, and what the
// views must and must not contain. The PHPUnit suite covers the pages.
namespace CipiGui\Support {
    // The settings store, in memory.
    class Panel
    {
        public static array $store = [];
        public static function get(string $key, ?string $default = null): ?string { return self::$store[$key] ?? $default; }
        public static function set(string $key, ?string $value): void { if ($value === null) { unset(self::$store[$key]); } else { self::$store[$key] = $value; } }
        public static function flush(): void {}
    }
}
namespace {
    $root = $argv[1] ?? dirname(__DIR__);
    $GLOBALS['CFG'] = ['cipi-gui.db_upload_chunk_mb' => 4];
    function config(string $k, mixed $d = null): mixed { return $GLOBALS['CFG'][$k] ?? $d; }
    require $root.'/src/Support/DeployLog.php';
    require $root.'/src/Support/Presets.php';
    require $root.'/src/Support/Metrics.php';
    require $root.'/src/Support/Notifications.php';
    require $root.'/src/Http/Controllers/DbUploadController.php';
    require $root.'/src/Services/CipiApiException.php';
    require $root.'/src/Livewire/Concerns/ManagesBackups.php';
    require $root.'/src/Support/Firewall.php';
    require $root.'/src/Support/Mesh.php';
    require $root.'/src/Services/JobOutputParser.php';
    require $root.'/src/Support/Sync.php';

    use CipiGui\Http\Controllers\DbUploadController as Up;
    use CipiGui\Support\DeployLog;
    use CipiGui\Support\Panel;
    use CipiGui\Support\Presets;

    $pass = 0; $fail = 0;
    $check = function (bool $ok, string $what) use (&$pass, &$fail): void {
        if ($ok) { $pass++; echo "  OK: {$what}\n"; } else { $fail++; fwrite(STDERR, "  FAIL: {$what}\n"); }
    };

    echo "--- deploy history\n";
    $b = DeployLog::bannersFromRuns([
        ['result' => 'ok', 'kind' => 'deploy', 'release' => '31', 'duration' => 76],
        ['result' => 'ok', 'kind' => 'rollback', 'release' => '29', 'duration' => 9],
        ['result' => 'failed', 'kind' => 'deploy', 'release' => '30', 'duration' => '40'],
        ['result' => 'ok', 'kind' => 'deploy', 'release' => null, 'duration' => 5],
        ['result' => 'ok', 'kind' => 'deploy', 'release' => '28'],
        'junk',
    ]);
    $check($b === [['event' => 'failed', 'release' => '30', 'seconds' => 40], ['event' => 'rollback', 'release' => '29', 'seconds' => 9], ['event' => 'published', 'release' => '31', 'seconds' => 76]],
        'runs become banners: oldest first, the ledger\'s words, runs without a release or a duration left out');
    $check(DeployLog::bannersFromRuns([]) === [], 'no runs, no banners');
    $check(DeployLog::format(125) === '2m'."\u{00A0}".'5s', 'durations read like the CLI');

    echo "--- dump upload\n";
    $check(Up::iniBytes('64M') === 67108864 && Up::iniBytes('2G') === 2147483648 && Up::iniBytes('8388608') === 8388608 && Up::iniBytes('512k') === 524288, 'php.ini sizes are read (K, M, G, bytes)');
    $check(Up::iniBytes('') === 0 && Up::iniBytes('-1') === 0 && Up::iniBytes('lots') === 0, 'unlimited or unreadable is 0, not a limit');
    $check(Up::humanBytes(2147483648) === '2 GB' && Up::humanBytes(524288000) === '500 MB' && Up::humanBytes(1610612736) === '1.5 GB' && Up::humanBytes(900) === '900 B', 'sizes for people');
    $chunk = Up::panelChunkBytes();
    $php = min(array_filter([Up::iniBytes((string) ini_get('upload_max_filesize')), Up::iniBytes((string) ini_get('post_max_size'))]) ?: [PHP_INT_MAX]);
    $check($chunk >= 65536 && $chunk <= 4 * 1048576 && $chunk < $php, "a chunk is at most the configured 4 MB and fits in what this PHP accepts ({$chunk} bytes here)");
    $GLOBALS['CFG']['cipi-gui.db_upload_chunk_mb'] = 0;
    $check(Up::panelChunkBytes() >= 65536, 'a chunk size of 0 in the config is not taken literally');
    $GLOBALS['CFG']['cipi-gui.db_upload_chunk_mb'] = 4;

    echo "--- saved commands\n";
    $check(Presets::get('artisan') === Presets::DEFAULTS['artisan'] && ! Presets::isCustom('artisan'), 'until somebody edits the list, the defaults');
    $check(Presets::normalize('artisan', '  php   artisan  horizon:terminate ') === 'horizon:terminate' && Presets::normalize('run', ' npm   ci ') === 'npm ci', 'a command is stored on one line, without "php artisan"');
    Presets::add('artisan', 'php artisan horizon:terminate');
    $check(in_array('horizon:terminate', Presets::get('artisan'), true) && Presets::isCustom('artisan') && count(Presets::get('artisan')) === count(Presets::DEFAULTS['artisan']) + 1, 'a command is added to the list');
    $check(Presets::error('artisan', 'horizon:terminate') === 'That command is already in the list.', 'the same command twice is refused');
    $check(Presets::error('artisan', '   ') === 'Enter a command to save.' && Presets::error('run', str_repeat('x', 201)) !== null && Presets::error('nope', 'x') === 'Unknown list.', 'empty, too long, unknown list: refused');
    $check(Presets::error('run', "ls\nrm -rf x") === null && Presets::normalize('run', "ls\nrm -rf x") === 'ls rm -rf x', 'a pasted line break becomes a space: one line is what is stored');
    $check(Presets::error('run', "ls \x07") !== null, 'a control character is refused');
    Presets::remove('artisan', 'about');
    $check(! in_array('about', Presets::get('artisan'), true), 'a default can be removed like any other');
    foreach (Presets::get('artisan') as $c) { Presets::remove('artisan', $c); }
    $check(Presets::get('artisan') === [] && Presets::isCustom('artisan'), 'an emptied list stays empty (it is not the defaults again)');
    for ($i = 0; $i < Presets::MAX + 5; $i++) { Presets::add('run', 'echo '.$i); }
    $check(count(Presets::get('run')) === Presets::MAX && str_contains((string) Presets::error('run', 'echo last'), 'The list is full'), 'the list stops at '.Presets::MAX.' commands');
    Panel::$store['artisan_presets'] = '{"not":"a list"';
    $check(Presets::get('artisan') === Presets::DEFAULTS['artisan'], 'a stored value that is not a list falls back to the defaults');
    Panel::$store['artisan_presets'] = json_encode(['ok', 7, '', "two\nlines", 'ok', str_repeat('y', 300)]);
    $check(Presets::get('artisan') === ['ok'], 'what is read back is cleaned: strings, one line, no duplicates');
    $check(Presets::get('nope') === [] && ! Presets::isKind('nope'), 'an unknown list is empty');

    echo "--- views\n";
    $views = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) { if (str_ends_with((string) $f, '.blade.php')) { $views[(string) $f] = (string) file_get_contents((string) $f); } }
    $all = implode("\n", $views);
    $check(! str_contains($all, 'wire:confirm'), 'no view asks with the browser\'s confirm() any more');
    $check(str_contains((string) file_get_contents($root.'/resources/views/layouts/app.blade.php'), "@include('cipi-gui::partials.confirm-dialog')"), 'the layout carries the confirmation dialog');
    preg_match_all('/<[a-z][^<>]*\sdata-confirm="[^"]*"[^<>]*>/s', $all, $m);
    $bare = array_filter($m[0], fn (string $tag) => ! preg_match('/wire:click|type="submit"|x-on:click|@click/', $tag));
    $check(count($m[0]) >= 30 && $bare === [], count($m[0]).' confirmations, each on an element that does something when confirmed');
    foreach (['dashboard' => 'loadStatuses', 'apps' => 'loadApps', 'databases' => 'loadDatabases', 'server-manage' => 'init', 'log-viewer' => 'loadLogs'] as $view => $method) {
        $check(str_contains($views[$root.'/resources/views/livewire/'.$view.'.blade.php'] ?? '', 'wire:init="'.$method.'"'), "{$view}: the page is sent first and asks its server after (wire:init=\"{$method}\")");
    }
    $check(! preg_match('/function mount\([^)]*\)[^{]*\{[^}]*\$this->loadLogs\(\)/s', (string) file_get_contents($root.'/src/Livewire/LogViewer.php')), 'the log viewer reads nothing in mount()');
    // Blade reads "@endif" as a directive only where a word could start. A closing slot tag
    // becomes " @endslot", so a directive right after it is glued to a word too.
    $glued = [];
    foreach ($views as $path => $text) {
        $text = (string) preg_replace('/{{--(.*?)--}}/s', '', $text);
        if (preg_match('/[A-Za-z0-9_]@(if|elseif|else|endif|foreach|endforeach|forelse|endforelse|empty|unless|endunless|error|enderror|isset|endisset|php|endphp|include|class|disabled|js|json)\b|<\/x-slot[^>]*>@\w/', $text, $g)) {
            $glued[] = basename($path).': '.$g[0];
        }
    }
    $check($glued === [], 'no Blade directive is glued to a word or to a closing slot tag (Blade would print it instead of compiling it)'.($glued ? ' — '.implode(', ', $glued) : ''));
    $routes = (string) file_get_contents($root.'/routes/web.php');
    $group = substr($routes, (int) strpos($routes, "Route::middleware(['auth', 'cipi-gui.2fa'])"));
    $check(str_contains($group, 'cipi-gui.db-uploads.start') && str_contains($group, 'cipi-gui.db-uploads.chunk') && str_contains($group, 'cipi-gui.db-uploads.cancel'), 'the upload routes are behind sign-in and two-factor');

    echo "--- 4.2.1: what the panel says must be what the server said\n";
    // The Backups tab's loader, with the API's answer handed to it.
    $page = new class
    {
        use \CipiGui\Livewire\Concerns\ManagesBackups;

        public mixed $answer = [];

        protected function client(): object
        {
            return new class($this->answer)
            {
                public function __construct(private mixed $answer) {}

                public function backupStatus(): array { return $this->answer; }
            };
        }

        /** @return int|null the status of the error the load raised, null when it loaded */
        public function load(mixed $answer): ?int
        {
            $this->answer = $answer;
            $this->backup = [];
            try {
                $this->loadBackups();
            } catch (\CipiGui\Services\CipiApiException $e) {
                return $e->getStatusCode();
            }

            return null;
        }
    };
    $check($page->load(['configured' => true, 'profiles' => [['name' => 'nightly']], 'destinations' => 'junk']) === null && $page->backup['configured'] === true && count($page->backup['profiles']) === 1 && $page->backup['destinations'] === [],
        'a configured server is loaded (and a list that is not one becomes empty, as before)');
    $check($page->load(['configured' => false, 'host' => 'fra1', 'config_file' => '/etc/cipi/backup.json']) === null && $page->backup['configured'] === false && $page->backup['host'] === 'fra1' && $page->backup['config_file'] === '/etc/cipi/backup.json',
        '"not configured" is taken from the server, with where it looked');
    $check($page->load(['configured' => false]) === null && $page->backup['host'] === null && $page->backup['config_file'] === null, 'an API that does not say where it looked (1.39.0) is still read');
    foreach (['an empty answer' => [], 'an answer without the flag' => ['profiles' => [], 'destinations' => []], 'a flag that is not one' => ['configured' => 'maybe'], 'a null flag' => ['configured' => null]] as $what => $answer) {
        $check($page->load($answer) === 502 && $page->backup === [], "{$what} is a read that failed, never \"not configured\"");
    }
    $manage = $views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '';
    $errorAt = strpos($manage, "@elseif(\$activeTab === 'backups' && (\$tabError['backups'] ?? '') !== '')");
    $includeAt = strpos($manage, "@include('cipi-gui::partials.server-backups')");
    $check($errorAt !== false && $includeAt !== false && $errorAt < $includeAt, 'the Backups tab shows a failed read instead of the page drawn from empty data');
    $check(str_contains($manage, '$unsupportedReason[$activeTab]') && str_contains($manage, "\$status['system']['api']"), 'a section that is not available says what the server answered; the header shows the API version the server reports');
    $manageClass = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $check(str_contains($manageClass, '$this->unsupportedReason[$tab] = $this->apiReason($e);') && str_contains($manageClass, '$this->tabError[$tab] = $this->apiReason($e);'), 'the reason of a refused or failed read is kept for the section');
    $check(! str_contains($all, '1.31 ready') && ! preg_match('/<dd[^>]*>\s*\d+\.\d+ ready/', $all), 'no view states an API version nobody checked');
    foreach (['app', 'guest'] as $layout) {
        $title = preg_match('/<title>.*<\/title>/', $views[$root.'/resources/views/layouts/'.$layout.'.blade.php'] ?? '', $t) ? $t[0] : '';
        $check($title !== '' && ! str_contains($title, 'app.name') && str_contains($title, 'Theme::NAME'), "the {$layout} layout's title is the panel's name, not APP_NAME");
    }
    $theme = (string) file_get_contents($root.'/src/Support/Theme.php');
    $check(str_contains($theme, "public const NAME = 'Cipi';") && (bool) preg_match("/public const API = '\d+\.\d+';/", $theme), 'the name and the API release the panel is written for are constants');
    $check(! str_contains($all, "config('app.name'"), 'no view reads APP_NAME');

    echo "--- metrics (4.3.0)\n";
    $M = 'CipiGui\Support\Metrics';
    $check($M::validRange('7d') === '7d' && $M::validRange('3w') === '24h' && $M::validRange(null) === '24h', 'a range the tab does not offer falls back to 24h');
    $check($M::pollSeconds('1h') === 30 && $M::pollSeconds('24h') === 30 && $M::pollSeconds('7d') === 120 && $M::pollSeconds('30d') === 120, 'poll every 30 s up to 24h, every 2 min beyond');
    $check($M::rangeSeconds('6h') === 21600 && $M::rangeSeconds('30d') === 2592000, 'range seconds');
    $chart = $M::chart(['step' => 600, 'from' => 100, 'to' => 900, 'series' => ['cpu' => [[100, 12.5, 30], [700, 'x', 1], [800, 20]], 'mem' => []]],
        [['metric' => 'cpu', 'name' => 'CPU', 'color' => 'accent', 'band' => true], ['metric' => 'mem', 'name' => 'Memory', 'color' => 'info', 'kind' => 'line']], '%', [], null, 100.0);
    $check($chart['series'][0]['points'] === [[100, 12.5, 30.0], [800, 20.0, 20.0]] && $chart['series'][0]['band'] === true && $chart['series'][1]['points'] === [] && $chart['yMax'] === 100.0 && ! array_key_exists('threshold', $chart),
        'chart: points kept as [t, avg, max], a point that is not numeric dropped, max defaults to avg, nulls left out');
    $check(! $M::chartEmpty($chart) && $M::chartEmpty($M::chart(['series' => []], [['metric' => 'cpu', 'name' => 'CPU', 'color' => 'accent']], '%')), 'an empty chart is told apart');
    $marks = $M::markers([
        ['ts' => 500, 'source' => 'deploy', 'subject' => 'shop', 'status' => 'ok', 'summary' => 'release 4'],
        ['ts' => 600, 'source' => 'health', 'subject' => 'shop', 'status' => 'crit', 'summary' => 'down'],
        ['ts' => 650, 'source' => 'health', 'subject' => 'blog', 'status' => 'ok', 'summary' => 'back up'],
        ['ts' => 50, 'source' => 'deploy', 'subject' => 'shop', 'status' => 'ok', 'summary' => 'too old'],
        ['ts' => 700, 'source' => 'deploy', 'subject' => 'shop', 'status' => 'crit', 'summary' => 'unhealthy release'],
    ], 100, 900, 'shop');
    $check(array_column($marks, 'kind') === ['deploy', 'crit', 'crit'] && $marks[0]['label'] === 'Deploy — release 4', 'markers: in the window, of the app, a failed deploy in red');
    $sp = $M::spark([1, null, 3, 2]);
    $check($sp !== null && str_starts_with($sp['line'], 'M0,') && str_ends_with($sp['area'], 'Z') && $M::spark([5]) === null, 'sparkline: gaps skipped, one point is no line');
    $check($M::uptimeClass(100) === 'is-ok' && $M::uptimeClass(99.9) === 'is-ok' && $M::uptimeClass(99.5) === 'is-warn' && $M::uptimeClass(98) === 'is-bad' && $M::uptimeClass(null) === 'is-none', 'uptime colours: 99.9 / 99 thresholds');
    $now = 86400 * 100 + 3600;
    $bars = $M::uptimeDays([[86400 * 99, 99.5], [86400 * 100, 100], [86400 * 50, 1]], 3, $now);
    $check(array_column($bars, 'pct') === [null, 99.5, 100.0] && $bars[2]['ts'] === 86400 * 100, 'uptime bars: one per day, oldest first, a day without probes is empty, older days ignored');
    $check($M::format(12.345, '%') === '12.3%' && $M::format(1534, 'ms') === '1.53 s' && $M::format(91.4, 'ms') === '91 ms' && $M::format(2048, 'mb') === '2.0 GB'
        && $M::format(1536, 'bps') === '1.5 KB/s' && $M::format(12345, 'count') === '12.3k' && $M::format(null) === '—' && $M::format(0.5, 'count') === '0.5', 'formatting with units');
    $mv = $views[$root.'/resources/views/livewire/metrics.blade.php'] ?? '';
    $check(str_contains($mv, 'wire:poll.{{ $poll }}s.visible="poll"') && str_contains($mv, '@if($live)'), 'the tab polls only while live and visible');
    $chartPartial = $views[$root.'/resources/views/partials/metrics-chart.blade.php'] ?? '';
    $check(str_contains($chartPartial, 'wire:ignore') && str_contains($chartPartial, 'wire:key="chart-{{ $key }}-{{ $version }}"') && str_contains($chartPartial, 'data-cipi-chart='), 'a chart is drawn by the script, and replaced when new data arrives');
    $script = $views[$root.'/resources/views/partials/chart-script.blade.php'] ?? '';
    $check(str_contains($views[$root.'/resources/views/layouts/app.blade.php'] ?? '', "@include('cipi-gui::partials.chart-script')") && ! preg_match('/<script[^>]+src=/', $script), 'the chart script is in the layout and loads nothing from elsewhere');
    $check(str_contains($views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '', "@livewire('cipi-gui.metrics', ['serverId' => \$serverId]") && str_contains($views[$root.'/resources/views/livewire/app-detail.blade.php'] ?? '', "@livewire('cipi-gui.metrics', ['serverId' => \$serverId, 'app' => \$appName]"), 'the Metrics tab is on the server page and on the app page');
    $css = (string) file_get_contents($root.'/resources/css/cipi-gui.css');
    $check(str_contains($css, 'svg.chart-svg:not([class*="h-"]):not([class*="w-"])'), 'charts are not shrunk to icon size by the base svg rule');
    $comp = (string) file_get_contents($root.'/src/Livewire/Metrics.php');
    $check(str_contains($comp, '#[Locked]') && str_contains($comp, "Access::can(\$user, 'view', \$id, \$this->app)") && str_contains($comp, 'return $this->serverAllowed(Access::MANAGE'), 'the app is locked; reading needs view, changing needs manage on the server');

    echo "--- notifications (4.4.0)\n";
    $N = 'CipiGui\Support\Notifications';
    $check(array_keys($N::TYPES) === ['smtp', 'resend', 'ses', 'slack', 'discord', 'mattermost', 'googlechat', 'telegram', 'ntfy', 'pushover', 'webhook'] && array_keys($N::FIELDS) === array_keys($N::TYPES), 'every channel type of Cipi 5.12, each with its fields');
    $check($N::target(['type' => 'smtp', 'host' => 'h.test', 'port' => '587', 'from' => 'a@x.it', 'to' => ['b@x.it', 'c@x.it']]) === 'h.test:587 · a@x.it → b@x.it, c@x.it' && $N::target(['type' => 'telegram', 'chat_id' => '-1']) === 'chat -1' && $N::target(['type' => 'webhook', 'url' => 'https://x/***', 'secret_set' => true]) === 'https://x/*** · signed', 'target: one line, nothing secret');
    $fv = $N::formValues(['type' => 'resend', 'api_key_set' => true, 'from' => 'a@x.it', 'to' => ['b@x.it', 'c@x.it']]);
    $check($fv === ['api_key' => '', 'from' => 'a@x.it', 'to' => 'b@x.it, c@x.it'], 'form values: secrets empty, recipients joined');
    $check($N::secretStored(['token_set' => true], 'token') && ! $N::secretStored(['secret_set' => false], 'secret') && $N::secretStored([], 'url'), 'a stored secret is told apart');
    $nv = $views[$root.'/resources/views/livewire/notifications.blade.php'] ?? '';
    $check(str_contains($nv, 'wire:model.live="triggerState.{{ $tid }}"') && str_contains($nv, 'wire:click="saveTriggers"') && ! preg_match('/value="\{\{\s*\$form\[/', $nv), 'triggers are switched locally and saved together; no secret is written into the form');
    $check(str_contains($views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '', "@livewire('cipi-gui.notifications', ['serverId' => \$serverId]") && str_contains($views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '', 'data-notifications-legacy'), 'the Notifications tab, and the SMTP form for an older server');
    $nc = (string) file_get_contents($root.'/src/Livewire/Notifications.php');
    $check(substr_count($nc, '$this->guardManage()') >= 6 && str_contains($nc, 'Access::canManageServer('), 'every change needs manage on the server');

    echo "--- 4.5.0: Cipi 5.13 / API 1.43\n";
    require_once $root.'/src/Livewire/Concerns/InteractsWithCipiServer.php';
    $cli = new class { use \CipiGui\Livewire\Concerns\InteractsWithCipiServer; };
    $raw = "\e[1mBasic auth — newsltrc3072\e[0m\n━━━━━━━━━━━━━━━━\n  Status     \e[2mdisabled\e[0m\n\n";
    $check(! str_contains($cli::plainCliText($raw), '[') && ! str_contains($cli::plainCliText($raw), '━') && str_contains($cli::plainCliText('[1mBasic auth — x[0m ━━━ Status [2mdisabled[0m'), 'Basic auth — x') && ! str_contains($cli::plainCliText('[1mBasic auth — x[0m ━━━ Status [2mdisabled[0m'), '[0m'),
        'CLI text without colours, escaped or bare, nor the rule under the title');
    $check($cli::basicAuthStateFromCliText($raw) === ['enabled' => false, 'users' => []]
        && $cli::basicAuthStateFromCliText('[1mBasic auth — shop[0m ━━ Status [0;32menabled[0m Users [0;36madmin,ops[0m') === ['enabled' => true, 'users' => ['admin', 'ops']]
        && $cli::basicAuthStateFromCliText('App not found') === null, 'basic auth: the state an older API answered as an error is read from its text');
    $B = get_class($page);
    $check($B::backupExcludePaths(" storage/app/uploads, *.mp4\nshop:public/my files ,storage/app/uploads,, ") === ['storage/app/uploads', '*.mp4', 'shop:public/my files'], 'exclude paths: commas and new lines, spaces inside a path kept, duplicates dropped');
    $okPaths = array_filter(['storage/app/uploads', '*.mp4', 'shop:storage/app/uploads', 'api-*:public/a[1]', 'wp-content/uploads/'], fn ($p) => $B::validBackupExcludePath($p));
    $badPaths = array_filter(['/var/www', '*', '*/', 'shared', 'htdocs', 'shop:*', 'shop:/etc', 'a;rm -rf', "a\nb", 'x$(id)', str_repeat('a', 256)], fn ($p) => $B::validBackupExcludePath($p));
    $check(count($okPaths) === 5 && $badPaths === [], 'exclude paths: the rule of the CLI — relative, never the whole app, nothing a shell would read');
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = $views[$root.'/resources/views/livewire/app-detail.blade.php'] ?? '';
    $check(str_contains($ad, 'public function moveEnvRow(int $from, int $to): void') && (bool) preg_match('/function moveEnvRow[^{]+\{\s+if \(! \$this->allowed\(\'env\'\)\)/', $ad), 'moving a .env row needs the env ability');
    $check(str_contains($ad, '$this->client()->updateEnv($this->appName, $set, $unset, $order)') && str_contains($ad, 'array_keys($this->envOriginal) !== $order'), 'the new order is saved with the other changes, and an API that drops it is told apart');
    $check(str_contains($adv, 'class="env-grip" role="button"') && str_contains($adv, 'x-on:drop.prevent="drop(@js($key))"') && str_contains($adv, 'x-on:keydown.arrow-up.prevent') && str_contains($adv, "x-bind:aria-disabled=\"filter !== ''\""),
        '.env rows: a drag handle (not a <button>: Firefox), arrow keys, off while filtering');

    echo "--- 4.5.1: a moved .env row keeps its value\n";
    // Livewire does not re-read a wire: attribute that a morph changes: a row
    // kept by its key alone, moved, still bound envRows.<old place>.value.
    $check(str_contains($adv, 'wire:key="env-{{ $index }}-{{ $key }}"') && ! str_contains($adv, 'wire:key="env-{{ $key }}"'), 'every .env row is keyed by its place too: one that moves is drawn again with its new binding');
    $check(str_contains($adv, '$wire.moveEnvKey(k, toKey)') && str_contains($adv, 'regrip(@js($key), @js($envRows[$index - 1][\'key\']))') && str_contains($adv, 'wire:click="removeEnvKey(@js($key))"')
        && ! str_contains($adv, '$wire.moveEnvRow(') && ! str_contains($adv, 'removeEnvRow({{ $index }})'), 'the page tells the server keys, never positions');
    $check(str_contains($ad, 'public function moveEnvKey(string $key, string $target): void') && str_contains($ad, 'public function removeEnvKey(string $key): void'), 'moveEnvKey() and removeEnvKey()');
    $check(str_contains($adv, 'data-deploy-paused') && str_contains($adv, 'Resume automatic deploys') && str_contains($ad, "\$this->deployStatus['paused_commit']"), 'a paused commit is shown, with a way to resume');
    $check(str_contains($views[$root.'/resources/views/partials/server-backups.blade.php'] ?? '', 'wire:model="bpExcludePaths"'), 'backup profiles: paths to leave out');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($client, 'public function updateEnv(string $name, array $set = [], array $unset = [], ?array $order = null): array') && str_contains($client, "\$payload['order'] = array_values(\$order);"), 'the client sends order');
    $theme = (string) file_get_contents($root.'/src/Support/Theme.php');
    preg_match("/VERSION = '([0-9.]+)'/", $theme, $tv); preg_match("/API = '([0-9.]+)'/", $theme, $ta);
    $check(version_compare($tv[1] ?? '0', '4.5.0', '>=') && version_compare($ta[1] ?? '0', '1.43', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.5.0]'), 'version 4.5.0 or later, for API 1.43 or later');

    echo "--- 4.6.0: firewall\n";
    $FW = \CipiGui\Support\Firewall::class;
    $check($FW::normalizePort('8080') === '8080' && $FW::normalizePort(' 0080 ') === '80' && $FW::normalizePort('8000:8100') === '8000:8100', 'ports and ranges, without leading zeros');
    $check(array_filter(['0', '65536', '8000:7000', '22;id', '80,443', 'ssh', '', '-1'], fn ($p) => $FW::normalizePort($p) !== null) === [], 'not a port: 0, 65536, a range backwards, shell characters, a list, a name, nothing');
    $check($FW::isAddress('203.0.113.9') && $FW::isAddress('10.0.0.0/8') && $FW::isAddress('2001:db8::/48') && ! $FW::isAddress('1.2.3.4/33') && ! $FW::isAddress('example.com') && ! $FW::isAddress('1.2.3.4;id') && ! $FW::isAddress('') && ! $FW::isAddress('*'), 'addresses: IPv4, IPv6, CIDR — nothing else');
    $check($FW::tooWide('0.0.0.0/0') && $FW::tooWide('10.0.0.0/7') && ! $FW::tooWide('10.0.0.0/8') && $FW::tooWide('::/0') && ! $FW::tooWide('2001:db8::/32'), 'too wide to block: below IPv4 /8, IPv6 /16');
    $check($FW::portLabel(['port' => '8080', 'proto' => 'tcp']) === '8080/tcp' && $FW::portLabel(['port' => '3000', 'proto' => 'any']) === '3000' && $FW::portLabel(['port' => 'any', 'proto' => 'any']) === 'Every port', 'port labels');
    $check($FW::fromLabel(['from' => 'any']) === 'Anywhere' && $FW::familyLabel('both') === 'IPv4 + IPv6' && $FW::familyLabel('v6') === 'IPv6' && $FW::managedLabel('zero-trust') === 'Zero Trust' && $FW::managedLabel('') === null, 'from, family, the feature that owns a rule');
    $check($FW::duration(86400) === '1d' && $FW::duration(3600) === '1h' && $FW::duration(600) === '10m' && $FW::duration(45) === '45s' && $FW::duration(null) === '—', 'durations like the CLI');
    $fwData = ['fail2ban' => ['jails' => [['jail' => 'sshd', 'banned' => ['198.51.100.20', '203.0.113.66']], ['jail' => 'recidive', 'banned' => ['198.51.100.20']], 'junk']],
        'crowdsec' => ['decisions' => [['ip' => '203.0.113.66', 'reason' => 'crowdsecurity/ssh-bf', 'duration' => '3h'], ['ip' => '']]],
        'ufw' => ['rules' => [['kind' => 'block', 'from' => '192.0.2.1'], ['kind' => 'port', 'port' => '22'], ['kind' => 'other', 'port' => 'any'], 'junk']]];
    $bans = $FW::bans($fwData);
    $check(count($bans) === 2 && $bans[0]['by'] === ['fail2ban · sshd', 'fail2ban · recidive'] && $bans[1]['by'] === ['fail2ban · sshd', 'CrowdSec'] && $bans[1]['reason'] === 'crowdsecurity/ssh-bf', 'bans: one row per address, every jail and CrowdSec named');
    $sec = $FW::sections($fwData);
    $check(count($sec['blocks']) === 1 && $sec['blocks'][0]['from'] === '192.0.2.1' && count($sec['rules']) === 2, 'sections: blocks apart from the rules, in order');
    $fwc = (string) file_get_contents($root.'/src/Livewire/Firewall.php');
    $fwv = $views[$root.'/resources/views/livewire/firewall.blade.php'] ?? '';
    $check(str_contains($fwv, 'wire:init="init"') && str_contains($fwv, "@include('cipi-gui::partials.job-overlay')"), 'firewall: the tab paints first and asks its server after; CrowdSec jobs have their overlay');
    $check((bool) preg_match('/#\[Locked\]\s+public array \$firewall/', $fwc), 'firewall: what the server answered is locked — actions take only what it lists');
    foreach (['addRule', 'removeRule', 'blockAddress', 'unblock', 'saveAttempts', 'defaultAttempts', 'unban', 'enableCrowdsec', 'disableCrowdsec', 'crowdsecAllow', 'crowdsecUnallow'] as $action) {
        $check((bool) preg_match('/function '.$action.'\([^)]*\): void\s+\{\s+if \(! \$this->serverAllowed\(Access::MANAGE/', $fwc), "firewall: {$action}() needs Manage on the server");
    }
    $check(str_contains($fwc, "! (\$rule['removable'] ?? false)") && str_contains($fwc, "in_array(\$ip, array_column(F::bans(\$this->firewall), 'ip'), true)") && str_contains($fwc, "in_array(\$address, \$listed, true)"), 'firewall: a rule the server marks removable, a ban and a block the page lists');
    $sm = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $check(str_contains($sm, "'firewall' => 'Firewall'") && str_contains($views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '', "@livewire('cipi-gui.firewall'"), 'the server page has a Firewall tab');
    $cfg = (string) file_get_contents($root.'/config/cipi-gui.php');
    $check(str_contains($cfg, "'firewall-view', 'firewall-manage'"), 'the token command on Connections asks for firewall-view and firewall-manage');
    $check(str_contains($client, "public function firewall(): array") && str_contains($client, "'/firewall/crowdsec/enable'") && str_contains($client, "request(\$method, \$path, data: \$data)"), 'the client: the firewall routes of API 1.44');

    echo "--- 4.6.0: two-factor authentication required for every account\n";
    $mw = (string) file_get_contents($root.'/src/Http/Middleware/EnsureTwoFactorVerified.php');
    $tfs = (string) file_get_contents($root.'/src/Services/TwoFactorService.php');
    $check(str_contains($mw, "redirect()->route('cipi-gui.2fa')") && str_contains($mw, "TwoFactorService::setupRequired(\$user, \$session)") && str_contains($mw, "routeIs('cipi-gui.2fa*')"), 'the 2FA middleware: the code first, then the setup when required; its own pages pass');
    $check(str_contains($mw, "\$request->user() ?? auth()->user()") && str_contains($mw, "\$request->hasSession() ? \$request->session() : app('session.store')"), '…on a request Livewire makes for a persistent middleware, user and session come from the application');
    $check(str_contains($tfs, 'return Panel::enforceTwoFactor() && self::setupRequiredIfEnforced($user, $session);') && str_contains($tfs, '$session->get(self::SSO_SESSION)'), 'required only when an admin turned it on, never for an SSO session');
    $sp = (string) file_get_contents($root.'/src/CipiGuiServiceProvider.php');
    $check(str_contains($sp, 'addPersistentMiddleware([EnsureTwoFactorVerified::class])'), 'Livewire actions go through the 2FA middleware too');
    $authGroup = substr($routes, (int) strpos($routes, "Route::middleware(['auth'])->group"), (int) strpos($routes, "Route::middleware(['auth', 'cipi-gui.2fa'])") - (int) strpos($routes, "Route::middleware(['auth'])->group"));
    $check(str_contains($authGroup, "name('cipi-gui.2fa.setup')") && str_contains($authGroup, "name('cipi-gui.2fa.enable')"), 'the setup page is behind sign-in, outside the 2FA check (it is where the check sends)');
    $setupView = $views[$root.'/resources/views/auth/2fa-setup.blade.php'] ?? '';
    $check(str_contains($setupView, "route('cipi-gui.2fa.enable')") && str_contains($setupView, '@csrf') && str_contains($setupView, "route('cipi-gui.logout')") && ! str_contains($setupView, 'wire:'), 'the setup page: a plain form (no Livewire on the guest layout), CSRF, a way out');
    $ctl = (string) file_get_contents($root.'/src/Http/Controllers/Auth/TwoFactorController.php');
    $check(str_contains($ctl, 'TwoFactorService::SETUP_SECRET') && ! str_contains($setupView, 'name="secret"'), 'the secret being enrolled stays in the session, never in the form');
    $login = (string) file_get_contents($root.'/src/Http/Controllers/Auth/LoginController.php');
    $sso = (string) file_get_contents($root.'/src/Http/Controllers/Auth/SsoController.php');
    $inv = (string) file_get_contents($root.'/src/Http/Controllers/Auth/InviteController.php');
    $check(str_contains($login, "forget(['cipi_gui_2fa_verified', TwoFactorService::SSO_SESSION])") && str_contains($login, "redirect()->route('cipi-gui.2fa.setup')") && str_contains($sso, 'TwoFactorService::SSO_SESSION => true') && str_contains($inv, "'cipi-gui.2fa.setup'"), 'sign-in, SSO and invites: password sessions set it up, SSO sessions are marked');
    $team = (string) file_get_contents($root.'/src/Livewire/Team.php');
    $check(str_contains($team, 'public function setTwoFactorRequired(bool $required): void') && str_contains($team, 'setupRequiredIfEnforced(Auth::user()') && str_contains($team, 'public function resetTwoFactor(TwoFactorService $twoFactor): void') && str_contains($team, 'if (! $id || $id === (int) Auth::id())'), 'Team: require it (not before your own), reset another account\'s 2FA (not your own)');
    $settings = (string) file_get_contents($root.'/src/Livewire/Settings.php');
    $check((bool) preg_match('/function disableTwoFactor[^{]+\{.*?if \(Panel::enforceTwoFactor\(\)( && ! \\\\CipiGui\\\\Services\\\\Passkeys::has\(Auth::user\(\)\))?\)/s', $settings), 'Settings: required 2FA is not turned off (unless a passkey stays as the second factor)');
    $panel = (string) file_get_contents($root.'/src/Support/Panel.php');
    $check(str_contains($panel, "public const ENFORCE_2FA = 'enforce_2fa';") && str_contains($panel, "self::get(self::ENFORCE_2FA, '0') === '1'"), 'the setting enforce_2fa, off by default');
    echo "--- 4.6.0: Team → access editor\n";
    $css = (string) file_get_contents($root.'/resources/css/cipi-gui.css');
    $ae = $views[$root.'/resources/views/partials/access-editor.blade.php'] ?? '';
    $missing = [];
    preg_match_all('/class="([^"]*)"/', $ae, $cm);
    foreach ($cm[1] as $list) {
        foreach (preg_split('/\s+/', trim((string) preg_replace('/\{\{.*?\}\}/', '', $list))) as $c) {
            if ($c !== '' && preg_match('/^[a-z][a-z0-9:\/-]*$/', $c) && ! preg_match('/\.'.preg_quote(str_replace(':', '\\:', $c), '/').'(?=[\s,{:.>\[)])/', $css)) {
                $missing[] = $c;
            }
        }
    }
    $check($missing === [], 'every class of the access editor is in the stylesheet (gap-x-*, sm:ml-auto were not: the abilities were glued together)'.($missing ? ' — '.implode(', ', array_unique($missing)) : ''));
    $check(str_contains($ae, 'class="access-ability"') && str_contains($ae, 'type-picker role-picker') && str_contains($css, '.access-ability:has(input:checked)'), 'abilities are toggles of their own; the two roles share the row');

    echo "--- 4.6.0: optional packages, installed and removed from the panel\n";
    $cfg = (string) file_get_contents($root.'/config/cipi-gui.php');
    $check(str_contains($cfg, "'packages-view', 'packages-manage',"), 'the token abilities include packages-manage');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($client, "return \$this->post('/packages/'.rawurlencode(\$id));") && str_contains($client, "return \$this->delete('/packages/'.rawurlencode(\$id));"), 'client: POST and DELETE /api/packages/{id}, the id URL-encoded');
    $sm = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $check((bool) preg_match('/function installPackage\(string \$id\): void\s*\{\s*\$pkg = \$this->knownPackage\(\$id\);\s*if \(! \$this->serverAllowed\(Access::MANAGE/s', $sm) && (bool) preg_match('/function removePackage\(string \$id\): void\s*\{\s*\$pkg = \$this->knownPackage\(\$id\);\s*if \(! \$this->serverAllowed\(Access::MANAGE/s', $sm), 'install and remove need manage access and an id the page listed');
    $check(str_contains($sm, "\$api->installPackage(\$id)") && str_contains($sm, "\$api->removePackage(\$id)"), 'both run as jobs');
    $smv = $views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '';
    $pkgTab = (string) (preg_match("/@elseif\(\\\$activeTab === 'packages'\)(.*?)@elseif\(\\\$activeTab === 'zt'\)/s", $smv, $pm) ? $pm[1] : '');
    $check($pkgTab !== '' && ! str_contains($pkgTab, 'Read-only by design') && str_contains($pkgTab, 'wire:click="installPackage(@js($pkgId))" data-confirm=') && str_contains($pkgTab, 'wire:click="removePackage(@js($pkgId))" data-confirm=') && str_contains($pkgTab, '@if($canManage && $pkgId !== \'\')'), 'the packages tab: Install and Remove, confirmed, only with manage access');
    $check(str_contains($pkgTab, "\$pkg['binaries']") && str_contains($pkgTab, "\$pkg['missing']") && str_contains($pkgTab, '>Libraries</span>'), 'it shows the commands, what is missing, and which entries are libraries');
    $check(str_contains($pkgTab, '>Upstream{{') && str_contains($pkgTab, "'Update to '.\$pkgVersion") && str_contains($pkgTab, '@if($pkgInstalled || $pkgPartial || $pkgOutdated)') && str_contains($sm, "empty(\$pkg['outdated'])"), 'upstream entries: their pinned version, Update when outdated, removable');
    $missing = [];
    preg_match_all('/class="([^"]*)"/', $pkgTab, $cm);
    foreach ($cm[1] as $list) {
        foreach (preg_split('/\s+/', trim((string) preg_replace('/\{\{.*?\}\}/', '', $list))) as $c) {
            if ($c !== '' && preg_match('/^[a-z][a-z0-9:\/-]*$/', $c) && ! preg_match('/\.'.preg_quote(str_replace(':', '\\:', $c), '/').'(?=[\s,{:.>\[)])/', $css)) {
                $missing[] = $c;
            }
        }
    }
    $check($missing === [], 'every class of the packages tab is in the stylesheet'.($missing ? ' — '.implode(', ', array_unique($missing)) : ''));
    $fx = (string) file_get_contents($root.'/dev/demo/api/fixtures.php');
    $check(substr_count($fx, "        ['") >= 20 && str_contains($fx, "['browsershot', [") && str_contains($fx, "['tesseract', [") && str_contains($fx, "['sec-nuclei', [], ['nuclei']") && str_contains($fx, "'sec-zap' => '2.16.1'"), 'the demo lists the whole 5.14.0 catalog, sec entries and an outdated one included');

    echo "--- 4.6.0: the app page says where to connect and as whom\n";
    require_once $root.'/src/Support/AppEnv.php';
    require_once $root.'/src/Livewire/Concerns/InteractsWithCipiServer.php';
    $norm = new class
    {
        use \CipiGui\Livewire\Concerns\InteractsWithCipiServer { normalizeApp as public; }
    };
    $check($norm->normalizeApp(['app' => 'shop', 'user' => 'shop'])['user'] === 'shop' && $norm->normalizeApp(['app' => 'shop'])['user'] === 'shop' && $norm->normalizeApp(['app' => 'shop', 'user' => ''])['user'] === 'shop',
        'the user of an app: what the server says, or the app\'s name when it says nothing');
    $check($norm->normalizeApp(['app' => 'shop', 'user' => 'shop $(id)'])['user'] === 'shop' && $norm->normalizeApp(['app' => 'Shop;id', 'user' => '-oProxyCommand=x'])['user'] === '' && $norm->normalizeApp([])['user'] === '',
        'a user name or nothing: never an option of ssh, never a shell character');
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = $views[$root.'/resources/views/livewire/app-detail.blade.php'] ?? '';
    $check(str_contains($ad, "return \$ip !== '' && filter_var(\$ip, FILTER_VALIDATE_IP) ? \$ip : null;") && str_contains($ad, 'return $user !== \'\' && $ip !== null ? "ssh {$user}@{$ip}" : null;'),
        'the address is an IP or nothing, and the ssh command needs both');
    $details = (string) (preg_match('/<h2 class="card-title">Details<\/h2>(.*?)<\/dl>/s', $adv, $dm) ? $dm[1] : '');
    $check($details !== '' && str_contains($details, '<dt>User</dt>') && str_contains($details, '<dt>Server IP</dt>') && str_contains($details, '<x-cipi::copyable :value="$appUser"') && str_contains($adv, "\$appUser = (string) (\$app['user'] ?? '');") && str_contains($details, '<x-cipi::copyable :value="$serverIp"') && str_contains($details, '<x-cipi::copyable :value="$sshCommand"'),
        'Details: User, Server IP and the ssh command, each copied with a click');
    $check(str_contains($details, 'data-server-ip-unknown') && (bool) preg_match('/@if\(\$sshCommand\)\s*<dt>SSH<\/dt>/', $details), 'an address the panel does not know is said, and no command is offered without it');
    $header = (string) (preg_match('/<x-slot:meta>(.*?)<\/x-slot:meta>/s', $adv, $hm) ? $hm[1] : '');
    $check(str_contains($header, '@if($serverIp)<x-cipi::copyable :value="$serverIp" label="Copy server IP"'), 'the address is next to the server\'s name in the header, on every tab');
    $check(! str_contains($ad, "->status()") && ! str_contains($ad, "'/status'"), 'nothing is asked of the server for it: the address is the one the panel keeps');
    $missing = [];
    preg_match_all('/class="([^"]*)"/', $details.$header, $cm);
    foreach ($cm[1] as $list) {
        foreach (preg_split('/\s+/', trim((string) preg_replace('/\{\{.*?\}\}/', '', $list))) as $c) {
            if ($c !== '' && preg_match('/^[a-z][a-z0-9:\/.-]*$/', $c) && ! preg_match('/\.'.preg_quote(str_replace([':', '.'], ['\\:', '\\.'], $c), '/').'(?=[\s,{:.>\[)])/', $css)) {
                $missing[] = $c;
            }
        }
    }
    $check($missing === [], 'every class of the Details card and of the header is in the stylesheet'.($missing ? ' — '.implode(', ', array_unique($missing)) : ''));
    $check(str_contains((string) file_get_contents($root.'/dev/demo/api/index.php'), "\$out['user'] = \$out['app'];"), 'the demo API answers with the user of each app');

    echo "--- 4.6.0: the .env as text, live job output, commit titles, worker hooks, IPv6, aligned fields\n";
    require_once $root.'/src/Support/EnvText.php';
    $ET = \CipiGui\Support\EnvText::class;
    $pasted = "\xEF\xBB\xBF# from the README\r\nexport APP_NAME=\"My \\\"shop\\\" app\"\r\n\r\nMAIL_HOST=smtp.example.com   # the relay\nMAIL_PASSWORD='p@ss #1 \$x'\n```env\nEMPTY=\nURL=https://x.test/?a=1&b=2#frag\nPATH_WIN=\"C:\\\\dir\"\nAPP_NAME=Second\n  SPACED = padded value  \n```\n";
    $parsed = $ET::parse($pasted);
    $check($parsed['errors'] === [] && $parsed['vars'] === ['MAIL_HOST' => 'smtp.example.com', 'MAIL_PASSWORD' => 'p@ss #1 $x', 'EMPTY' => '', 'URL' => 'https://x.test/?a=1&b=2#frag', 'PATH_WIN' => 'C:\\dir', 'APP_NAME' => 'Second', 'SPACED' => 'padded value'] && $parsed['duplicates'] === ['APP_NAME'],
        '.env text: comments, export, quotes, an inline comment, a code fence, CRLF, a BOM; a key twice keeps the last value');
    $rowsOf = fn (array $vars) => array_map(fn ($k, $v) => ['key' => $k, 'value' => $v], array_keys($vars), $vars);
    $tricky = ['A' => 'plain', 'B' => 'two words', 'C' => 'has "quotes" and \\back', 'D' => "it's", 'E' => 'a#b', 'F' => 'x=y', 'G' => '$HOME `id`', 'H' => '', 'I' => ' padded ', 'J' => 'ünïcödé ¿'];
    $check($ET::parse($ET::dump($rowsOf($tricky)))['vars'] === $tricky && $ET::dump([['key' => 'A', 'value' => 'plain'], ['key' => 'B', 'value' => 'two words'], ['key' => '', 'value' => 'x']]) === "A=plain\nB=\"two words\"",
        '.env text: what dump() writes, parse() reads back — quoted where the CLI would quote it');
    $bad = $ET::parse("FOO\n1BAD=x\nA=\"open\nB='open\nC=\"x\" y\nD=ok\nE=a\x01b");
    $check($bad['vars'] === ['D' => 'ok'] && count($bad['errors']) === 6 && $bad['errors'][0] === 'Line 1: expected KEY=value.' && str_contains($bad['errors'][2], 'never closed — a value has to stay on one line') && str_contains($bad['errors'][5], 'control character'),
        '.env text: a line that is not KEY=value, a bad key, an open quote, text after a quote, a control character — each named with its line');
    $check($ET::parse(str_repeat('A=1', 30000))['errors'] === ['The text is too long (64 KB at most).'], '.env text: 64 KB at most');
    $merge = $ET::apply([['key' => 'A', 'value' => '1'], ['key' => 'B', 'value' => '2']], ['B' => '3', 'C' => '4'], false);
    $replace = $ET::apply([['key' => 'A', 'value' => '1'], ['key' => 'B', 'value' => '2']], ['B' => '2', 'C' => '4'], true);
    $check($merge === ['rows' => [['key' => 'A', 'value' => '1'], ['key' => 'B', 'value' => '3'], ['key' => 'C', 'value' => '4']], 'added' => 1, 'changed' => 1, 'removed' => 0]
        && $replace === ['rows' => [['key' => 'B', 'value' => '2'], ['key' => 'C', 'value' => '4']], 'added' => 1, 'changed' => 0, 'removed' => 1],
        '.env text: pasting adds and updates in place, editing the whole text replaces the list');
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = $views[$root.'/resources/views/livewire/app-detail.blade.php'] ?? '';
    $check((bool) preg_match('/function openEnvText\(string \$mode\): void\s*\{\s*if \(! \$this->allowed\(\'env\'\)/', $ad) && (bool) preg_match('/function applyEnvText\(\): void\s*\{\s*if \(! \$this->allowed\(\'env\'\)/', $ad) && str_contains($ad, 'EnvText::apply($this->envRows, $parsed[\'vars\'], $replace)'),
        'the text panel needs the env ability, and changes the rows only: Save sends them');
    $check(str_contains($adv, 'wire:click="openEnvText(\'paste\')"') && str_contains($adv, 'wire:click="openEnvText(\'edit\')"') && str_contains($adv, '<form wire:submit="applyEnvText"') && str_contains($adv, "@if(\$envTextMode !== 'edit')"),
        'Environment tab: Paste variables, Edit as text; the rows give way to the text while it is edited');

    $jobs = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesAsyncJobs.php');
    $overlay = $views[$root.'/resources/views/partials/job-overlay.blade.php'] ?? '';
    $terminal = $views[$root.'/resources/views/partials/terminal.blade.php'] ?? '';
    $check(str_contains($jobs, "} elseif (is_string(\$data['output'] ?? null) && \$data['output'] !== '') {") && str_contains($jobs, 'array_slice($lines, -self::JOB_LIVE_LINES)') && str_contains($jobs, 'public function jobLiveLines(): array'),
        'a running job that says its output so far (cipi/api 1.44) is kept: its last lines');
    $check(str_contains($overlay, "\$liveLines = (\$jobRunning ?? false) ? \$this->jobLiveLines() : [];") && str_contains($overlay, 'data-job-live') && str_contains($overlay, "'follow' => true") && ! str_contains($overlay, 'output appears when the job finishes'),
        'the overlay of a running job shows that output, live');
    $check(str_contains($terminal, 'new MutationObserver(() => { if (stick) $el.scrollTop = $el.scrollHeight })') && str_contains($terminal, 'x-on:scroll.passive="stick = '), 'the terminal follows new lines, unless the reader scrolled up');
    $check(str_contains($ad, "\$this->activeJobType === 'app-deploy' && \$this->deployActive()") && str_contains($ad, 'jobLiveLines as protected jobOutputLines;'), 'a deploy on an older API is followed through deploy.log');

    $check(str_contains($adv, "\$subject = is_string(\$record['subject'] ?? null) ? trim(\$record['subject']) : '';") && str_contains($adv, 'data-commit-subject>{{ $subject }}</span>'), 'deploy audit: the commit\'s title under its release, escaped');
    $check(str_contains($adv, "\$runsHorizon = array_key_exists('horizon', \$app) ? (bool) \$app['horizon'] : null;") && str_contains($adv, 'data-worker-hooks=') && str_contains($adv, 'Skipped: no Horizon here'), 'deploy pipeline: which of queue:restart and horizon:terminate applies to this app');
    $norm2 = new class { use \CipiGui\Livewire\Concerns\InteractsWithCipiServer { normalizeApp as public; } };
    $check($norm2->normalizeApp(['app' => 'shop', 'horizon' => 'true'])['horizon'] === true && $norm2->normalizeApp(['app' => 'shop', 'horizon' => null])['horizon'] === false && ! array_key_exists('horizon', $norm2->normalizeApp(['app' => 'shop'])),
        'horizon: true, false, or not said by the server');
    $smv = $views[$root.'/resources/views/livewire/server-manage.blade.php'] ?? '';
    $check(str_contains($smv, "filter_var(\$sys['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)") && str_contains($smv, '<dt>Public IPv6</dt>'), 'server page: its IPv6 address, when it is one');

    $check(! str_contains($all, 'items-end'), 'no row of fields is aligned to the bottom: a hint or an error under one input no longer moves its neighbours');
    $check((bool) preg_match('/\.check \{[^}]*margin: 0;[^}]*\}.*\.field-action \{ margin-top: 1\.59375rem; min-height: 2\.25rem; \}/s', $css), '.field-action comes after .check in the stylesheet: a checkbox of a row keeps its place on the line of the inputs');
    $check(substr_count($all, 'field-action') >= 5 && str_contains($adv, '<form wire:submit="saveHealth" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-start">'), 'the healthcheck form and the rows with a button line up on their labels');
    $missing = [];
    $envPanel = (string) (preg_match('/<form wire:submit="applyEnvText".*?<\/form>/s', $adv, $em) ? $em[0] : '');
    $hooks = (string) (preg_match('/<p class="field-hint" data-worker-hooks=.*?<\/p>/s', $adv, $hm2) ? $hm2[0] : '');
    preg_match_all('/class="([^"]*)"/', $envPanel.$hooks.$overlay.'<span class="block font-sans text-xs text-soft truncate commit-subject">', $cm);
    foreach ($cm[1] as $list) {
        foreach (preg_split('/\s+/', trim((string) preg_replace('/\{\{.*?\}\}/', '', $list))) as $c) {
            if ($c !== '' && preg_match('/^[a-z][a-z0-9:\/.-]*$/', $c) && ! preg_match('/\.'.preg_quote(str_replace([':', '.'], ['\\:', '\\.'], $c), '/').'(?=[\s,{:.>\[)])/', $css)) {
                $missing[] = $c;
            }
        }
    }
    $check($envPanel !== '' && $hooks !== '' && $missing === [], 'every class of the text panel, the hooks note, the overlay and the commit title is in the stylesheet'.($missing ? ' — '.implode(', ', array_unique($missing)) : ''));
    $demo = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demo, 'function liveOutput(string $type, float $seconds): string') && str_contains((string) file_get_contents($root.'/dev/demo/api/fixtures.php'), "'subject' => 'Fix checkout tax rounding'") && str_contains((string) file_get_contents($root.'/dev/demo/api/fixtures.php'), "'ipv6' => '2001:db8:24::1'"), 'demo API: live output of running jobs, commit titles, an IPv6 address');

    echo "--- 4.6.0: Routing → Nginx directives\n";
    $ex = \CipiGui\Services\CipiApiException::fromResponse(422, ['error' => 'nginx refused the directives', 'reasons' => ['nginx refused the directives', 5, 'line 2: unknown directive "boom"']]);
    $check($ex->getStatusCode() === 422 && $ex->getMessage() === 'nginx refused the directives' && $ex->getDetails() === ['reasons' => ['nginx refused the directives', 'line 2: unknown directive "boom"']]
        && \CipiGui\Services\CipiApiException::fromResponse(422, ['message' => 'x', 'errors' => ['config' => ['too long']]])->getDetails() === ['config' => ['too long']],
        'a refused change keeps its reasons; validation errors are what they were');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($client, 'return $this->get("/apps/{$app}/nginx")[\'data\'] ?? [];') && str_contains($client, 'return $this->put("/apps/{$app}/nginx", [\'config\' => $config])[\'data\'] ?? [];') && str_contains($client, 'return $this->request(\'delete\', "/apps/{$app}/nginx")[\'data\'] ?? [];'),
        'client: GET, PUT and DELETE /api/apps/{app}/nginx');
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = $views[$root.'/resources/views/livewire/app-detail.blade.php'] ?? '';
    $check((bool) preg_match('/function saveNginx\(\): void\s*\{\s*if \(! \$this->serverAllowed\(Access::MANAGE/', $ad) && (bool) preg_match('/function resetNginx\(\): void\s*\{\s*if \(! \$this->serverAllowed\(Access::MANAGE/', $ad)
        && (bool) preg_match('/function loadNginx\(\): void\s*\{.*?if \(! \$this->canManageNginx\(\)\) \{\s*return;/s', $ad) && str_contains($ad, 'return Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));'),
        'nginx directives are read and changed only by who manages the server — an ability on the app is not enough');
    $check(str_contains($ad, "\$reasons = \$e->getDetails()['reasons'] ?? [];") && str_contains($ad, "'routing' => [\$this->loadRouting(), \$this->loadNginx()],"), 'a 422 becomes the list of reasons; the card loads with the Routing tab');
    $ngCard = (string) (preg_match('/@if\(\$canManageNginx\)\s*<div class="card lg:col-span-2" data-nginx-directives>.*?<\/form>\s*@endif\s*<\/div>\s*@endif/s', $adv, $nm) ? $nm[0] : '');
    $check($ngCard !== '' && str_contains($ngCard, '<form wire:submit="saveNginx">') && str_contains($ngCard, 'wire:click="resetNginx" data-confirm=') && str_contains($ngCard, 'data-nginx-refused') && str_contains($ngCard, 'data-nginx-unavailable'),
        'Routing tab: the card, only for who manages the server; Remove is confirmed; a refusal and an older server are said');
    $missing = [];
    preg_match_all('/class="([^"]*)"/', $ngCard, $cm);
    foreach ($cm[1] as $list) {
        foreach (preg_split('/\s+/', trim((string) preg_replace('/\{\{.*?\}\}/', '', $list))) as $c) {
            if ($c !== '' && preg_match('/^[a-z][a-z0-9:\/.-]*$/', $c) && ! preg_match('/\.'.preg_quote(str_replace([':', '.'], ['\\:', '\\.'], $c), '/').'(?=[\s,{:.>\[)])/', $css)) {
                $missing[] = $c;
            }
        }
    }
    $check($missing === [] && str_contains($css, '.badge-amber') && str_contains($css, '.badge-green'), 'every class of the card is in the stylesheet'.($missing ? ' — '.implode(', ', array_unique($missing)) : ''));
    $check(str_contains((string) file_get_contents($root.'/config/cipi-gui.php'), "'proxies-view', 'proxies-manage', 'nginx-view', 'nginx-manage',"), 'the token abilities include nginx-view and nginx-manage');
    $check(str_contains((string) file_get_contents($root.'/dev/demo/api/index.php'), "case \$sub === '/nginx' && \$method === 'PUT':"), 'demo API: an app\'s nginx directives');

    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.6.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.6.0]'), 'version 4.6.0+ (changelog 4.6.0)');

    echo "--- 4.7.0: Cloudflare real IP, events per channel, MySQL on 3306, version-agnostic text, the heartbeat field\n";
    $fwView = (string) file_get_contents($root.'/resources/views/livewire/firewall.blade.php');
    $fwComp = (string) file_get_contents($root.'/src/Livewire/Firewall.php');
    $check(str_contains($fwView, 'data-firewall-real-ip') && str_contains($fwView, 'wire:click="enableRealIp"') && str_contains($fwView, 'wire:click="refreshRealIp"') && str_contains($fwView, 'wire:click="disableRealIp"'), 'Firewall tab: the Cloudflare real IP card — on, fetch the ranges again, off');
    $check(str_contains($fwView, "@if(! empty(\$rip['can_disable']))") && str_contains($fwView, "! empty(\$rip['bans_active'])") && str_contains($fwView, 'data-real-ip-unsupported'), '…off only when the server says it may be, the warning when fail2ban or CrowdSec run, a word for an older server');
    $check(str_contains($fwComp, "if (! (\$this->firewall['real_ip']['can_disable'] ?? false)) {") && substr_count($fwComp, "serverAllowed(Access::MANAGE") >= 12, '…the component checks can_disable and Manage on every action');
    $check(str_contains($client, "firewallChange('put', '/firewall/real-ip', [])") && str_contains($client, "firewallChange('delete', '/firewall/real-ip', [])") && str_contains($client, "firewallChange('post', '/firewall/real-ip/refresh', [])"), 'the client: the real-ip routes');
    $check(str_contains((string) file_get_contents($root.'/dev/demo/api/index.php'), "'real_ip' => ['enabled' => false"), 'demo API: real_ip');

    $N = \CipiGui\Support\Notifications::class;
    $cats = [['id' => 'security', 'label' => 'Security'], ['id' => 'deploy', 'label' => 'Deploy']];
    $check($N::events(['events' => null]) === null && $N::events(['events' => []]) === null && $N::events(['events' => ['deploy', 'all']]) === null && $N::events([]) === null, 'events: null, [], a list with all, none — everything');
    $check($N::events(['events' => ['security', 'urgent', 'security', 'Bad Id', 7]]) === ['security', 'urgent'], 'events: selectors only, once each');
    $check($N::eventsLabel(['events' => ['urgent', 'security', 'backup_fail']], $cats) === 'Urgent, Security, backup_fail' && $N::eventsLabel(['events' => null], $cats) === 'Everything', 'events: labels for people');
    $nView = (string) file_get_contents($root.'/resources/views/livewire/notifications.blade.php');
    $nComp = (string) file_get_contents($root.'/src/Livewire/Notifications.php');
    $check(str_contains($nView, 'data-channel-events-form') && str_contains($nView, "wire:model=\"formEvents.{{ N::URGENT }}\"") && str_contains($nView, '>Receives</th>') && str_contains($nView, '@if($this->supportsEvents())'), 'Notifications: what each channel receives — the column and the form, only where the server keeps it');
    $check(str_contains($nComp, "\$payload['events'] = \$events;") && str_contains($nComp, "'Choose at least one kind of event — or Everything.'") && str_contains($nComp, '$this->formEventsExtra'), '…sent only when it changed, never empty, single triggers set at the server kept');

    $dbComp = (string) file_get_contents($root.'/src/Livewire/Databases.php');
    $dbView = (string) file_get_contents($root.'/resources/views/livewire/databases.blade.php');
    $check(str_contains($dbComp, "'MariaDB / MySQL'") && str_contains($dbComp, "\$engineCards[\$engine]['label'] = \$engine === 'mariadb' ? \$mysqlLabel") && substr_count($dbView, "{{ \$card['label'] }}") === 1 && str_contains($dbComp, "'label' => \$card['label']") && str_contains($dbView, '{{ $mysqlLabel }} and PostgreSQL'), 'Databases: the filter, the card and the intro say MySQL where port 3306 runs it (both names across a fleet with both)');
    eval('namespace CipiGui\\Livewire\\Probe; class D { '.(preg_match('/public static function isClientNoise\(string \$name\): bool\s*\{.*?\n    \}/s', $dbComp, $mm) ? $mm[0] : '').' }');
    $check(\CipiGui\Livewire\Probe\D::isClientNoise('mysql: [Warning] Using a password on the command line interface can be insecure.') && \CipiGui\Livewire\Probe\D::isClientNoise('WARNING: database "x" has a collation version mismatch') && ! \CipiGui\Livewire\Probe\D::isClientNoise('mysql_archive') && ! \CipiGui\Livewire\Probe\D::isClientNoise('shop'), 'Databases: a client\'s warning is not a database, a name like mysql_archive is');

    $concern = (string) file_get_contents($root.'/src/Livewire/Concerns/InteractsWithCipiServer.php');
    eval('namespace CipiGui\\Livewire\\Probe; class V { '.(preg_match('/public static function versionless\(string \$message\): string\s*\{.*?\n    \}/s', $concern, $mm) ? $mm[0] : '').' }');
    $V = \CipiGui\Livewire\Probe\V::class;
    $check($V::versionless('The firewall from the panel needs Cipi 5.14.0+ — this server runs Cipi 5.13.1') === 'The firewall from the panel needs an update of Cipi on this server (sudo cipi self-update && sudo cipi api update)', "versionless: the API's \"needs Cipi x+ — this server runs Cipi y\"");
    $check($V::versionless('cipi notification status --json returned no JSON (Cipi CLI ≥ 5.12.0 required)') === 'cipi notification status --json returned no JSON' && $V::versionless('PHP 8.4 is not installed') === 'PHP 8.4 is not installed' && ! preg_match('/\d+\.\d+/', $V::versionless('This server cannot edit nginx directives yet: Cipi 5.14.0+ is required (cipi self-update).')), 'versionless: a version in brackets or "is required" goes, PHP versions stay');
    $check(str_contains($concern, '$message = self::versionless(self::plainCliText($e->getMessage()));'), "friendlyApiError: the server's messages without versions");

    // No user-facing text names a version of Cipi or of its API: comments aside, nothing like "API 1.39+" or "Cipi 5.14.0".
    $hits = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views', FilesystemIterator::SKIP_DOTS)) as $f) {
        foreach (file((string) $f) as $i => $line) {
            $code = (string) preg_replace('/\{\{--.*?--\}\}/', '', $line);
            if (preg_match('/^\s*(\{\{--|\/\/|\*)/', $code)) {
                continue;
            }
            if (preg_match('/\b(API|Cipi(?: CLI)?|cipi\/api|cipi\/gui)\s*(?:≥|>=)?\s*v?\d+\.\d+(?:\.\d+)?\+?/', $code)) {
                $hits[] = basename((string) $f).':'.($i + 1);
            }
        }
    }
    foreach (glob($root.'/src/Livewire/*.php') as $f) {
        foreach (file($f) as $i => $line) {
            if (! preg_match('/^\s*(\/\/|\*|\/\*)/', $line) && preg_match("/'[^']*\b(API|Cipi|cipi\/api)\s*(?:≥|>=)?\s*\d+\.\d+[^']*'/", $line)) {
                $hits[] = basename($f).':'.($i + 1);
            }
        }
    }
    $check($hits === [], 'no version of Cipi or of its API in what the panel shows'.($hits ? ': '.implode(', ', $hits) : ''));
    $check(! str_contains((string) file_get_contents($root.'/src/Livewire/Settings.php'), "'Built for Cipi API'") && ! str_contains((string) file_get_contents($root.'/resources/views/livewire/servers.blade.php'), 'abilities the panel uses with API'), 'Settings claims no API version; the token command names none');

    $ms = (string) file_get_contents($root.'/resources/views/partials/metrics-settings.blade.php');
    $check(str_contains($ms, '<label class="label" for="m-hb">Heartbeat URL</label>') && str_contains($ms, '<label class="label" for="m-hb-every">Every</label>') && str_contains($ms, '<div class="flex items-start gap-2">') && ! str_contains($ms, 'class="input-group"'), 'Metrics: the heartbeat is a field like the retention\'s — labelled URL and interval on the line of their inputs');

    $check(preg_match("/VERSION = '(\d+\.\d+\.\d+)'/", $theme, $tv47) === 1 && version_compare($tv47[1], '4.7.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.7.0]'), 'version 4.7.0 or later, its changelog kept');

    echo "--- 4.8.0: connectors, passkeys, Zero Trust in full\n";
    $routes = (string) file_get_contents($root.'/routes/web.php');
    $check(preg_match("/VERSION = '(\d+\.\d+\.\d+)'/", $theme, $tv) === 1 && version_compare($tv[1], '4.8.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.8.0]'), 'version 4.8.0 or later; 4.8.0 is in the changelog');
    $check(str_contains($routes, "Route::get('/infrastructure/{connector}', Infrastructure::class)") && strpos($routes, "/infrastructure/{connector}") > strpos($routes, "Route::middleware('cipi-gui.admin')"), 'Infrastructure: a route of the admin group');
    $check(str_contains($routes, "'/passkeys/login/options'") && str_contains($routes, "'/passkeys/login'") && str_contains($routes, "'/2fa/passkey'") && str_contains($routes, "'/passkeys/register'") && substr_count($routes, "middleware('throttle:10,1')") >= 3, 'passkeys: login (guests), second step and register (signed in), each rate-limited');
    $mig = implode('', array_map('file_get_contents', glob($root.'/database/migrations/2026_11_25_*.php')));
    $check(str_contains($mig, "Schema::create('cipi_connector_accounts'") && str_contains($mig, "Schema::create('cipi_passkeys'") && str_contains($mig, "'cf_access_client_secret'") && str_contains($mig, "char('credential_hash', 64)->unique()"), 'three migrations; a passkey looked up by the hash of its id');
    $model = (string) file_get_contents($root.'/src/Models/CipiConnectorAccount.php');
    $check(str_contains($model, "'credentials' => 'encrypted:array'") && str_contains($model, "protected \$hidden = ['credentials']"), 'connector credentials: encrypted, hidden');
    $srv = (string) file_get_contents($root.'/src/Models/CipiServer.php');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($srv, "Crypt::encryptString(\$value)") && str_contains($srv, "'cf_access_client_secret',\n    ];") && str_contains($client, '$server->cloudflareAccessHeaders()'), 'a server behind Cloudflare Access: the secret encrypted and hidden, the headers on every call');
    $tfs = (string) file_get_contents($root.'/src/Services/TwoFactorService.php');
    $mw = (string) file_get_contents($root.'/src/Http/Middleware/EnsureTwoFactorVerified.php');
    $check(str_contains($tfs, 'Passkeys::has($user)') && str_contains($mw, 'TwoFactorService::hasSecondFactor($user)') && str_contains((string) file_get_contents($root.'/src/Http/Controllers/Auth/LoginController.php'), 'TwoFactorService::hasSecondFactor($user)'), 'a passkey is a second factor: after the password, for the requirement, in the middleware');
    $pk = (string) file_get_contents($root.'/src/Http/Controllers/Auth/PasskeyController.php');
    $check(str_contains($pk, "Passkeys::mayRegister(\$request->user(), \$request->session())") && substr_count($pk, '->regenerate()') === 1, 'adding a passkey needs the second step first (or no second factor yet); a passkey sign-in regenerates the session');
    foreach (['infrastructure', 'connector-accounts', 'passkey-list'] as $v) {
        $text = (string) file_get_contents($root."/resources/views/livewire/{$v}.blade.php");
        $check(! preg_match('/\b(API|Cipi) \d+\.\d+/', $text), "{$v}: no version of Cipi or of its API in its text");
    }

    echo "--- 4.9.0: page cache, Octane, Valkey per app, hostname, Written as\n";
    require_once $root.'/src/Support/PageCache.php';
    $PC = \CipiGui\Support\PageCache::class;
    $theme = (string) file_get_contents($root.'/src/Support/Theme.php');
    $changelog = (string) file_get_contents($root.'/CHANGELOG.md');
    $check(preg_match("/VERSION = '(\d+\.\d+\.\d+)'/", $theme, $tv49) === 1 && version_compare($tv49[1], '4.9.0', '>=') && preg_match("/API = '(\d+\.\d+)'/", $theme, $ta49) === 1 && version_compare($ta49[1], '1.47', '>=') && str_contains($changelog, '## [4.9.0]'), 'version 4.9.0 or later, for API 1.47 or later');

    // The page cache: the values the form takes are the server's own rules.
    $check($PC::ttlValid('30s') && $PC::ttlValid('10m') && $PC::ttlValid('30d') && ! $PC::ttlValid('31d') && ! $PC::ttlValid('0s') && ! $PC::ttlValid('10') && ! $PC::ttlValid('10 m') && ! $PC::ttlValid('1w') && $PC::ttlSeconds('2h') === 7200,
        'page cache: a time is a number and s, m, h or d — one second to thirty days');
    $check($PC::sizeValid('16m') && $PC::sizeValid('100g') && ! $PC::sizeValid('15m') && ! $PC::sizeValid('101g') && ! $PC::sizeValid('1G') && ! $PC::sizeValid('256'), 'page cache: a size is 16m to 100g');
    $check($PC::ttlLabel('10m') === '10 minutes' && $PC::ttlLabel('1h') === '1 hour' && $PC::ttlLabel('45m') === '45 minutes' && $PC::sizeLabel('256m') === '256 MB' && $PC::sizeLabel('2g') === '2 GB' && $PC::bytes(5242880) === '5.0 MB' && $PC::bytes(900) === '900 B',
        'page cache: times, sizes and bytes for people');
    $check(array_filter(array_keys($PC::TTL_CHOICES), fn ($t) => ! $PC::ttlValid((string) $t)) === [] && array_filter(array_keys($PC::SIZE_CHOICES), fn ($t) => ! $PC::sizeValid((string) $t)) === [], 'every choice of the form is a value the server takes');
    $check($PC::clearCommand(['clear_command' => 'sudo /usr/local/bin/cipi-cache-clear shop'], 'shop') === 'sudo /usr/local/bin/cipi-cache-clear shop'
        && $PC::clearCommand(['clear_command' => 'sudo rm -rf / # shop'], 'shop') === 'sudo /usr/local/bin/cipi-cache-clear shop'
        && $PC::clearCommand(null, 'blog') === 'sudo /usr/local/bin/cipi-cache-clear blog',
        'the command shown for a recipe is the helper and the app, whatever the server sent');

    // The paths an app keeps out of its cache.
    $check($PC::excludeParse("cart*\n /feed ,/cart*\r\n\n/a**b  /caff%C3%A8_1.0~x") === ['/cart*', '/feed', '/a*b', '/caff%C3%A8_1.0~x'] && $PC::excludeParse(" \n ") === [] && $PC::excludeParse('//x') === ['/x'],
        'page cache paths: one per line (or commas, or spaces), each with its /, several * as one, once');
    $check($PC::excludeError(['/cart*', '/feed', '/shop/*/reviews', '/']) === null && $PC::excludeError([]) === null, 'page cache paths: letters, digits, . _ ~ % - / and *');
    $badPaths = ['/a;b', '/a"b', "/a'b", '/a$b', '/a{b}', '/a|b', '/(a)', '/a\\b', '/a?b=1', '/a#b', '/a<b', '/'.str_repeat('a', 128)];
    $check(array_filter($badPaths, fn ($b) => $PC::excludeError([$b]) === null) === [] && str_contains((string) $PC::excludeError(['/*']), 'every page') && $PC::excludeError($PC::excludeParse('*')) !== null,
        'page cache paths: ; " \' $ { | ( \\ ? # <, 129 characters and /* (every page) never leave the panel');
    $check($PC::excludeError(array_map(fn ($i) => "/p{$i}", range(1, 50))) === null && str_contains((string) $PC::excludeError(array_map(fn ($i) => "/p{$i}", range(1, 51))), 'Up to 50'), 'page cache paths: fifty at most');
    $check($PC::excludes(['exclude' => ['/cart*', 7, '/x;y', null, '/feed']]) === ['/cart*', '/feed'] && $PC::excludes(null) === [] && $PC::excludes(['exclude' => 'nope']) === [], 'page cache paths: only what is a path is shown, whatever the server sent');

    $adv = (string) file_get_contents($root.'/resources/views/livewire/app-detail.blade.php');
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $check(str_contains($adv, 'data-page-cache-exclude') && str_contains($adv, 'wire:submit="saveCacheExclude"') && str_contains($adv, 'wire:model="cacheExclude"') && str_contains($adv, 'Paths that are never cached') && str_contains($adv, "array_key_exists('exclude', \$pc)") && str_contains($adv, 'The cache is off: the list is kept for when it is turned on.'),
        'the Page cache tab has the app\'s own paths: one per line, saved on their own, kept while the cache is off — shown when the server gives them');
    $check(preg_match('/public function saveCacheExclude\(\): void\s*\{\s*if \(! \$this->allowed\(\'edit\'\)\)/', $ad) === 1 && str_contains($ad, 'PageCache::excludeError($paths)') && str_contains($ad, '$this->cacheExcludeRefused = self::plainCliText($e->getMessage());') && str_contains((string) file_get_contents($root.'/src/Services/CipiApiClient.php'), '"/apps/{$app}/cache/exclude"'),
        'saving the paths needs Edit, checks them first, and shows a refusal in the server\'s words');
    // 4.12.0: the tab is "Cache" — the page cache, and next to it WordPress's object cache or a Laravel app's Valkey.
    $check(str_contains($ad, "\$tabs['cache'] = 'Cache';") && str_contains($ad, "\$tabs['octane'] = 'Octane';") && str_contains($ad, "'cache' => [\$this->loadPageCache(), \$this->loadCacheExtras()],") && str_contains($ad, "'octane' => \$this->loadOctane(),"), 'an app has a Cache tab (not a Node app) and, on Octane, an Octane tab');
    $check(str_contains($adv, 'OPcache is on already') && str_contains($adv, 'PHP still runs') && str_contains($adv, 'The page cache keeps the page itself.') && str_contains($adv, 'Not OPcache — the other cache'), 'the tab says what OPcache does and what the page cache adds');
    $check(str_contains($adv, 'WordPress, WooCommerce, blogs, catalogues, landing pages') && str_contains($adv, 'Traffic peaks') && str_contains($adv, 'What is never cached') && str_contains($adv, 'A Laravel app chooses its pages'), 'what one gets (WordPress and the like), what is never cached, and Laravel\'s own case');
    $check(str_contains($adv, 'Cipi empties the cache by itself after every successful deploy and rollback') && str_contains($adv, "after('deploy:symlink', function () {") && str_contains($adv, 'data-page-cache-wordpress') && str_contains($adv, '$pcRecipe') && str_contains($adv, 'data-page-cache-purge'),
        'how to empty it: nothing after a Cipi deploy, one command in a recipe of one\'s own, the WordPress plugin');
    $check($PC::purgeParse("/a/?x=1#y\n b/*  /a/\nhttps://x.test/c/") === ['/a/', '/b/*', 'https://x.test/c/'] && $PC::purgeError(['/a/', '/b/*', 'https://x.test/c/', '/caff%C3%A8/']) === null
        && $PC::purgeError([]) !== null && $PC::purgeError(['/a*b']) !== null && $PC::purgeError(["/x'"]) !== null && $PC::purgeError(array_fill(0, 501, '/x')) !== null, 'purge some pages: parsed and checked as the server checks them');
    $check(str_contains($adv, 'wire:submit="purgePageCache"') && str_contains($adv, 'wire:model="cachePurge"') && str_contains($adv, 'data-page-cache-purge-some') && str_contains($adv, '@if($pcOn && $pcMayClear)')
        && preg_match('/public function purgePageCache\(\): void\s*\{\s*if \(! \$this->allowed\(\(\$this->can\[\'deploy\'\] \?\? false\) \? \'deploy\' : \'edit\'\)\)/', $ad) === 1, 'purging some pages: with the cache on, for whoever may empty it');
    $check(str_contains($adv, 'PageCache::WP_PLUGIN_REPO') && str_contains($adv, 'PageCache::WP_PLUGIN_ZIP') && str_contains($adv, 'PageCache::PHP_PACKAGE_REPO') && $PC::WP_PLUGIN_REPO === 'https://github.com/cipi-sh/cache-wp' && $PC::PHP_PACKAGE_REPO === 'https://github.com/cipi-sh/cache-php', 'the tab links the WordPress plugin and the PHP package, with how to install them');
    $check(str_contains($adv, 'wire:click="clearPageCache"') && str_contains($adv, 'wire:click="disablePageCache"') && str_contains($adv, 'wire:submit="savePageCache"') && str_contains($adv, 'X-Cache-Status'), 'turn on, save, empty now, turn off — and how to check a page');
    $check(preg_match('/public function savePageCache\(\): void\s*\{\s*if \(! \$this->allowed\(\'edit\'\)\)/', $ad) === 1 && preg_match('/public function disablePageCache\(\): void\s*\{\s*if \(! \$this->allowed\(\'edit\'\)\)/', $ad) === 1 && str_contains($ad, "\$this->allowed((\$this->can['deploy'] ?? false) ? 'deploy' : 'edit')"),
        'turning the cache on or off needs Edit on the app; emptying it comes with Deploy too');
    $check(preg_match('/public function switchOctanePhp\(\?string \$version = null\): void\s*\{\s*if \(! \$this->allowed\(\'edit\'\)\)/', $ad) === 1 && str_contains($ad, 'preg_match(\'/^\d\.\d$/\', $version) !== 1') && str_contains($ad, 'in_array($version, $this->installedPhpVersions, true)'),
        'Octane: a PHP version is X.Y, installed on the server, and switching needs Edit');
    $check(str_contains($adv, 'Two PHP versions in one app') && str_contains($adv, 'wire:click="switchOctanePhp"') && str_contains($adv, 'wire:click="restartOctane"') && str_contains($adv, 'wire:click="upgradeOctaneBuild"') && str_contains($adv, 'Why two PHP'), 'Octane tab: the two PHP, the mismatch and its fix, switch, restart, update the build');
    $check(! str_contains($adv, 'type="submit" class="btn btn-primary field-action" data-confirm'), 'a confirmation sits on a click, not on a form\'s submit');

    // Valkey per app, with the server's services.
    $sm = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $smv = (string) file_get_contents($root.'/resources/views/livewire/server-manage.blade.php');
    $check(str_contains($sm, "\$this->client()->prefetch(['/services', '/valkey']);") && str_contains($sm, 'protected function loadValkey(): void') && str_contains($smv, 'data-valkey') && str_contains($smv, 'wire:click="isolateAllValkey"') && str_contains($smv, 'wire:click="flushSharedValkey"'),
        'Services tab: Valkey per app, read with the services; isolate one, isolate all, empty the shared instance');
    foreach (['isolateValkey', 'isolateAllValkey', 'shareValkey', 'restartValkey', 'flushSharedValkey'] as $method) {
        $check(preg_match('/public function '.$method.'\([^)]*\): void\s*\{\s*if \(! \$this->serverAllowed\(Access::MANAGE, \(int\) \$this->serverId\)/', $sm) === 1, "{$method}: Manage access to the server, asked at the call");
    }
    $check(str_contains($sm, "} elseif (\$tab === 'services' && ! (\$this->loaded['valkey'] ?? false)) {") && str_contains($sm, "\$this->loaded['valkey'] = true;"), 'Valkey is read when the Services tab is opened after the Overview, which has read the services already');
    $check(str_contains($smv, 'No password travels through the panel') && ! preg_match('/valkey[^\n]*password\'\]/i', $smv), 'the Valkey card shows no password, and says so');

    // The machine's own name.
    $srv = (string) file_get_contents($root.'/src/Models/CipiServer.php');
    $mig = (string) file_get_contents($root.'/database/migrations/2026_11_26_000000_add_hostname_to_cipi_servers_table.php');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($mig, "\$table->string('hostname', 253)->nullable()->after('ip');") && str_contains($mig, "Schema::hasColumn('cipi_servers', 'hostname')"), 'cipi_servers.hostname: added once, nullable');
    $check(str_contains($srv, 'public function rememberHostname(?array $status): void') && str_contains($srv, 'public static function cleanHostname(mixed $hostname): ?string') && str_contains($client, '$server->rememberHostname($results[$server->id][\'data\']);')
        && str_contains($sm, '$this->currentServer()?->rememberHostname($this->status);') && str_contains((string) file_get_contents($root.'/src/Livewire/Servers.php'), '$server->rememberHostname($status);'),
        'the hostname is kept from every status read: the dashboard, the server page, a connection test');
    $sv = (string) file_get_contents($root.'/resources/views/livewire/servers.blade.php');
    $check(str_contains($sv, '>Hostname</th>') && str_contains($sv, '<span class="badge badge-accent badge-mono"') && str_contains($sv, '{{ $server->hostname }}') && str_contains($sv, 'data-hostname-hint'), 'Connections: a Hostname column, set apart, and what it is');
    $check(str_contains($smv, 'data-server-hostname') && str_contains($smv, '<dt>Name here</dt>') && str_contains((string) file_get_contents($root.'/resources/views/livewire/dashboard.blade.php'), '$server->machine_name')
        && str_contains((string) file_get_contents($root.'/resources/views/partials/server-switcher.blade.php'), '$s->machine_name'), 'the server page, the dashboard and the switcher show it too');

    // Notifications → Written as.
    $N = \CipiGui\Support\Notifications::class;
    $check(preg_match($N::SERVER_NAME_PATTERN, 'production') === 1 && preg_match($N::SERVER_NAME_PATTERN, 'EU West 1.a_b-c') === 1 && preg_match($N::SERVER_NAME_PATTERN, '--clear') === 0 && preg_match($N::SERVER_NAME_PATTERN, "prod\nSubject: x") === 0 && preg_match($N::SERVER_NAME_PATTERN, 'prod $(id)') === 0 && preg_match($N::SERVER_NAME_PATTERN, str_repeat('a', 41)) === 0,
        'a server name is letters, digits, spaces, dots, dashes, underscores — 40 at most, not an option, not a header');
    $check(preg_match($N::TIMEZONE_PATTERN, 'Europe/Rome') === 1 && preg_match($N::TIMEZONE_PATTERN, 'America/Argentina/Buenos_Aires') === 1 && preg_match($N::TIMEZONE_PATTERN, 'UTC') === 1 && preg_match($N::TIMEZONE_PATTERN, '../etc/passwd') === 0 && preg_match($N::TIMEZONE_PATTERN, 'Europe/Rome; id') === 0, 'a time zone is an IANA name');
    $nt = (string) file_get_contents($root.'/src/Livewire/Notifications.php');
    $ntv = (string) file_get_contents($root.'/resources/views/livewire/notifications.blade.php');
    $check(str_contains($nt, "\$this->syncSettings(\$status['settings'] ?? null);") && preg_match('/public function saveSettings\(\): void\s*\{\s*if \(! \$this->guardManage\(\)/', $nt) === 1 && str_contains($nt, 'public function usePanelName(): void'), 'Written as: read with the channels, changed with Manage access');
    $check(str_contains($ntv, 'data-notification-settings') && str_contains($ntv, 'wire:model="settingsTimezone"') && str_contains($ntv, 'wire:model="settingsServerName"') && str_contains($ntv, 'data-use-panel-name') && str_contains($ntv, '@if($settings !== null)'), 'Written as: the server name (the panel\'s own in one click) and the time zone, on a server that has them');

    foreach (['page cache and Octane tabs' => substr($adv, (int) strpos($adv, "@elseif(\$activeTab === 'cache')"), (int) strpos($adv, "@elseif(\$activeTab === 'deploy')") - (int) strpos($adv, "@elseif(\$activeTab === 'cache')"))] as $label => $text) {
        $visible = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $text);
        $check(! preg_match('/\b(API|Cipi) \d+\.\d+/', $visible), "{$label}: no version of Cipi or of its API in its text");
    }

    echo "--- 4.10.0: the mesh network (Tailscale, NetBird) in the Zero Trust tab, who holds a firewall lock\n";
    $check(str_contains($changelog, '## [4.10.0]'), 'CHANGELOG 4.10.0');
    $check($FW::zeroTrustLocks(['lock_http' => false, 'lock_ssh' => false, 'by' => ['http' => [], 'ssh' => []]]) === null && $FW::zeroTrustLocks([]) === null, 'no lock: no notice');
    $l = $FW::zeroTrustLocks(['lock_http' => true, 'lock_ssh' => true]);
    $check($l['text'] === 'Zero Trust keeps 80/443 to Cloudflare and SSH closed: opening them to everyone from here is refused.' && $l['commands'] === ['sudo cipi zt unlock http', 'sudo cipi zt ssh unlock'], 'a server that does not say who holds a lock: Cloudflare, as before');
    $l = $FW::zeroTrustLocks(['lock_http' => false, 'lock_ssh' => true, 'by' => ['http' => [], 'ssh' => ['tailscale']]]);
    $check($l['text'] === 'Zero Trust keeps SSH to the Tailscale network: opening it to everyone from here is refused.' && $l['commands'] === ['sudo cipi zt tailscale unlock ssh'], "SSH locked by the mesh: its name, and its own unlock command");
    $l = $FW::zeroTrustLocks(['lock_http' => true, 'lock_ssh' => true, 'by' => ['http' => ['cloudflare', 'netbird'], 'ssh' => ['cloudflare', 'netbird']]]);
    $check($l['text'] === 'Zero Trust keeps 80/443 to Cloudflare and the NetBird network and SSH closed: opening them to everyone from here is refused.'
        && $l['commands'] === ['sudo cipi zt unlock http', 'sudo cipi zt netbird unlock http', 'sudo cipi zt ssh unlock', 'sudo cipi zt netbird unlock ssh'], 'both sides hold a lock: both named, a command each');
    $l = $FW::zeroTrustLocks(['lock_http' => true, 'by' => ['http' => ['tailscale; rm -rf /', ['x'], 'TAILSCALE'], 'ssh' => ['tailscale']]]);
    $check($l['commands'] === ['sudo cipi zt tailscale unlock http'] && ! str_contains($l['text'], 'rm -rf'), 'a holder is one of three names, whatever the server sends; a lock that is off has none');
    $check($FW::mesh(null) === null && $FW::mesh('x') === null, 'a server that says nothing of a mesh: no card');
    $off = $FW::mesh(['enabled' => false, 'provider' => null, 'active' => null]);
    $check($off['on'] === false && $off['badge'] === 'Off' && $off['tone'] === 'gray', 'no mesh on: Off');
    $m = $FW::mesh(['enabled' => true, 'provider' => 'tailscale', 'connected' => true, 'key_expiry' => null, 'warnings' => [], 'ssh' => ['provider_ssh' => false]]);
    $check($m['on'] && $m['badge'] === 'Tailscale connected' && $m['tone'] === 'green' && $m['key'] === 'Does not expire' && $m['ssh'] === "OpenSSH, with the server's keys", 'Tailscale connected, a node key that does not expire, OpenSSH');
    $m = $FW::mesh(['enabled' => true, 'provider' => 'tailscale', 'connected' => true, 'key_expiry' => '2027-01-06T10:00:00Z', 'key_expires_in_days' => 40, 'warnings' => ['The node key expires in 40 days'], 'ssh' => ['provider_ssh' => true]]);
    $check($m['tone'] === 'amber' && $m['key'] === 'Expires on 2027-01-06 — in 40 days' && str_starts_with($m['ssh'], 'Tailscale SSH'), 'a node key that expires: the day, the days left, amber; Tailscale SSH said');
    $m = $FW::mesh(['enabled' => true, 'provider' => 'tailscale', 'connected' => false, 'key_expiry' => '2026-11-20T10:00:00Z', 'key_expires_in_days' => -7]);
    $check($m['tone'] === 'red' && $m['badge'] === 'Tailscale disconnected' && $m['key'] === 'Expired on 2026-11-20', 'off the network with an expired key: red, and why');
    $m = $FW::mesh(['enabled' => true, 'provider' => 'netbird', 'connected' => true, 'warnings' => []]);
    $check($m['badge'] === 'NetBird connected' && $m['key'] === null, 'NetBird: no node key line');
    $check($FW::mesh(['enabled' => true, 'provider' => ''])['on'] === false, 'a mesh with no provider is off');
    $ztTab = (string) (preg_match("/@elseif\(\\\$activeTab === 'zt'\)(.*?)@elseif\(\\\$activeTab === 'ip'\)/s", $smv, $zm) ? $zm[1] : '');
    $check($ztTab !== '' && str_contains($ztTab, 'data-zt-mesh') && str_contains($ztTab, "\\CipiGui\\Support\\Firewall::mesh(\$mesh)")
        && strpos($ztTab, 'data-zt-mesh') > strpos($ztTab, 'data-zt-details'), 'Zero Trust tab: the mesh card, in the detailed view');
    $check(! preg_match('/\b(API|Cipi) \d+\.\d+/', (string) preg_replace('/{{--(.*?)--}}/s', '', $ztTab)), 'Zero Trust tab: no version of Cipi or of its API in its text');
    $fwv = $views[$root.'/resources/views/livewire/firewall.blade.php'] ?? '';
    $check(str_contains($fwv, 'F::zeroTrustLocks($zt)') && str_contains($fwv, 'data-firewall-zt') && ! str_contains($fwv, "'80/443 to Cloudflare'"), 'Firewall tab: the lock notice comes from who holds it');

    echo "--- the mesh network managed from the Zero Trust tab: join, leave, locks, Tailscale SSH\n";
    $MS = 'CipiGui\Support\Mesh';
    $check($MS::joinErrors(['provider' => 'tailscale', 'key' => 'tskey-auth-kABC-0123456789']) === [] && $MS::joinErrors(['provider' => 'netbird', 'key' => 'A1B2C3D4-E5F6-7890-ABCD-EF1234567890']) === [], 'join: an auth key, a setup key');
    $check($MS::joinErrors(['provider' => 'tailscale', 'key' => '']) === [] && $MS::joinErrors(['provider' => 'netbird']) === [], 'join without a key: the server takes a client that is already connected');
    $check(array_keys($MS::joinErrors(['provider' => 'zerotier'])) === ['provider'] && array_keys($MS::joinErrors([])) === ['provider'], 'join: Tailscale or NetBird');
    foreach (["tskey'; id", 'short', 'has space key', 'tskey$(id)xx', "tskey\nabcdefg"] as $bad) {
        $check(isset($MS::joinErrors(['provider' => 'tailscale', 'key' => $bad])['key']), 'join: not a key '.json_encode($bad));
    }
    $e = $MS::joinErrors(['provider' => 'tailscale', 'key' => 'tskey-abcdef', 'hostname' => 'web_1', 'control_url' => 'ftp://x', 'tags' => 'ok, no way']);
    $check(array_keys($e) === ['hostname', 'control_url', 'tags'], 'join: a hostname, a control URL and a tag that are not ones, each on its field');
    $check($MS::joinErrors(['provider' => 'netbird', 'key' => 'abcdefgh', 'tags' => 'no way']) === [], 'join NetBird: tags are not its own — not read, not an error');
    $check($MS::tags('cipi, tag:prod ,cipi,') === ['tag:cipi', 'tag:prod'] && $MS::tags('') === [] && $MS::tags(null) === [] && $MS::tags("a';id") === null, 'tags: tag: added, doubles dropped; a bad one refused');
    $check($MS::joinPayload(['provider' => 'tailscale', 'key' => ' tskey-auth-k1 ', 'hostname' => 'web1', 'control_url' => '', 'tags' => 'cipi', 'direct' => true, 'accept_dns' => false, 'accept_routes' => false, 'ssh' => true])
        === ['provider' => 'tailscale', 'key' => 'tskey-auth-k1', 'hostname' => 'web1', 'direct' => true, 'tags' => ['tag:cipi'], 'ssh' => true], 'join Tailscale: only what was filled in');
    $check($MS::joinPayload(['provider' => 'netbird', 'key' => 'A1B2C3D4', 'control_url' => 'https://nb.example.com', 'tags' => 'cipi', 'ssh' => true, 'accept_routes' => true])
        === ['provider' => 'netbird', 'key' => 'A1B2C3D4', 'control_url' => 'https://nb.example.com', 'accept_routes' => true], 'join NetBird: nothing of Tailscale\'s goes');
    $check($MS::keyName('tailscale') === 'Auth key' && $MS::keyName('netbird') === 'Setup key' && $MS::label('netbird') === 'NetBird' && $MS::label(['x']) === 'Mesh', 'each provider calls its key by its own name');
    $b = $MS::blocked(['enabled' => true, 'provider' => 'tailscale']);
    $check($b === ['managed' => false, 'lock_ssh' => null, 'lock_http' => null, 'leave' => null], 'a server that does not say what the panel may do: not managed from here');
    $b = $MS::blocked(['panel' => ['via' => 'public', 'blocked' => ['lock_ssh' => ' Nobody has signed in over SSH through Tailscale yet. ', 'lock_http' => 'The panel reaches this server on its public address', 'disable' => null]]]);
    $check($b['managed'] && $b['lock_ssh'] === 'Nobody has signed in over SSH through Tailscale yet.' && str_starts_with($b['lock_http'], 'The panel reaches') && $b['leave'] === null, 'what the server would refuse, with its reason; the rest goes');
    $check($MS::blocked(['panel' => ['blocked' => ['lock_ssh' => ['x'], 'lock_http' => '', 'disable' => 5]]]) === ['managed' => true, 'lock_ssh' => null, 'lock_http' => null, 'leave' => null], 'a reason is text or nothing');
    $r = fn (array $panel, string $p = 'tailscale') => $MS::route(['provider' => $p, 'panel' => $panel]);
    $check($MS::route(['provider' => 'tailscale']) === null && $MS::route(null) === null, 'no route said: no line');
    $check(str_contains($r(['via' => 'mesh', 'from' => '100.64.0.2']), 'over Tailscale (from 100.64.0.2)') && str_contains($r(['via' => 'mesh'], 'netbird'), 'over NetBird:'), 'the panel over the mesh');
    $check(str_contains($r(['via' => 'public', 'from' => '203.0.113.9']), 'on its public address (from 203.0.113.9)') && str_contains($r(['via' => 'public', 'from' => '<b>x']), 'public address:'), 'the panel on the public address; an address that is not one is not shown');
    $check(str_contains($r(['via' => 'tunnel']), 'Cloudflare tunnel') && str_contains($r(['via' => 'unknown']), 'could not tell') && str_contains($r(['via' => 'whatever']), 'could not tell'), 'through the tunnel; unknown');
    $check(str_contains($r(['via' => 'local', 'client' => ['via' => 'public', 'from' => '198.51.100.7']]), 'You are looking at it on its public address (from 198.51.100.7)')
        && str_contains($r(['via' => 'local', 'client' => ['via' => 'public', 'from' => '198.51.100.7']]), 'on its Tailscale address first'), 'a panel on the server, looked at on the public address: said, with what to do');
    $check(str_contains($r(['via' => 'local', 'client' => ['via' => 'mesh', 'from' => '100.64.0.9']]), 'over Tailscale (from 100.64.0.9): closing 80/443 to the world keeps this page')
        && str_contains($r(['via' => 'local', 'client' => ['via' => 'tunnel']]), 'through the Cloudflare tunnel') && str_contains($r(['via' => 'local', 'client' => null]), 'runs on the server itself'), 'a panel on the server, looked at over the mesh or through the tunnel');
    $check($MS::seen(['ssh' => ['seen' => ['at' => '2026-11-27T12:00:01', 'from' => '100.99.1.2']]]) === 'Last login over the network from 100.99.1.2 · 2026-11-27T12:00:01'
        && $MS::seen(['ssh' => ['seen' => null]]) === null && $MS::seen([]) === null && $MS::seen(['ssh' => ['seen' => ['at' => 'Nov 27 12:00:01', 'from' => 'x; id']]]) === 'Last login over the network · Nov 27 12:00:01', 'the last login over the mesh; nobody yet is nothing');

    $trait = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesMesh.php');
    $actions = ['joinMesh', 'leaveMesh', 'lockMesh', 'unlockMesh', 'setMeshSsh'];
    $guarded = true;
    foreach ($actions as $a) {
        $guarded = $guarded && (bool) preg_match('/public function '.$a.'\([^)]*\): void\s*\{\s*if \(! \$this->serverAllowed\(Access::MANAGE, \(int\) \$this->serverId\)/', $trait);
    }
    $check($guarded, 'every action of the mesh needs Manage on the server, before anything else');
    $check(str_contains($trait, "finally {") && str_contains($trait, "\$this->meshKey = '';") && ! str_contains($trait, 'Log::') && ! str_contains($trait, 'session('), 'the key is cleared once sent, whatever the server answered; never logged, never in the session');
    $check(str_contains($trait, "in_array(\$port, ['ssh', 'http'], true)") && str_contains($trait, 'zt-manage') && str_contains($trait, 'sudo cipi self-update && sudo cipi api update'), 'a port is ssh or http; a token without zt-manage and an older server are said in words');
    $check(substr_count($trait, '$this->meshBrowserIp()') >= 6 && str_contains($trait, 'request()->ip()'), 'the browser\'s address goes with every call: the server refuses to close 80/443 under the page being looked at');
    $smc = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $check(str_contains($smc, 'use ManagesMesh;') && str_contains($smc, "'zt' => fn () => \$this->zt = \$this->loadZt(),"), 'the server page has the mesh actions and reads Zero Trust for this browser');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    foreach (["'post', '/zt/mesh'," => 'join', "'delete', '/zt/mesh'," => 'leave', "'post', '/zt/mesh/lock'," => 'lock', "'delete', '/zt/mesh/lock'," => 'unlock', "'put', '/zt/mesh/ssh'," => 'Tailscale SSH'] as $needle => $what) {
        $check(str_contains($client, $needle), "client: {$what}");
    }
    $check(str_contains($client, "max(240, (int) config('cipi-gui.http_timeout', 30))") && str_contains($client, "\$data['client'] = \$client;"), 'client: a join gets minutes, not seconds; the browser\'s address goes in the body');
    $check(str_contains($cfg, "'zt-view', 'zt-manage'"), 'the token command on Connections asks for zt-manage');
    foreach (['data-zt-mesh-join' => 'the join form', 'wire:submit="joinMesh"' => 'join', "wire:click=\"lockMesh('ssh')\"" => 'close SSH', "wire:click=\"lockMesh('http')\"" => 'close 80/443', "wire:click=\"unlockMesh('ssh')\"" => 'reopen SSH',
        "wire:click=\"unlockMesh('http')\"" => 'reopen 80/443', 'wire:click="setMeshSsh(true)"' => 'Tailscale SSH on', 'wire:click="setMeshSsh(false)"' => 'Tailscale SSH off', 'wire:click="leaveMesh"' => 'leave',
        'data-zt-mesh-why="ssh"' => 'why SSH is not closed', 'data-zt-mesh-why="http"' => 'why 80/443 are not closed', 'data-zt-mesh-why="leave"' => 'why the network is not left', 'data-zt-mesh-route' => 'how the panel reaches the server',
        'data-zt-mesh-seen' => 'the last login over the mesh', 'data-zt-mesh-update' => 'a server that needs an update', 'data-zt-mesh-shell' => 'a mesh the panel is not told about'] as $needle => $what) {
        $check(str_contains($ztTab, $needle), "Zero Trust tab: {$what}");
    }
    preg_match_all('/<button[^>]*wire:click="(lockMesh|unlockMesh|leaveMesh|setMeshSsh\(true\))[^>]*>/', $ztTab, $bm);
    $check(count($bm[0]) === 6 && ! array_filter($bm[0], fn ($b) => ! str_contains($b, 'data-confirm="')), 'closing, reopening, leaving and Tailscale SSH on all ask first');
    $check(substr_count($ztTab, '@disabled($meshBlocked[') === 3 && str_contains($ztTab, 'type="password" wire:model="meshKey"') && str_contains($ztTab, 'autocomplete="off"'), 'a button the server would refuse is greyed out; the key is typed as a secret');
    $check(str_contains($ztTab, '@elseif($canManage)') && str_contains($ztTab, '@if(! $canManage)') && str_contains($ztTab, 'needs Manage access to this server'), 'without Manage access: the status, and no form or button');
    $cfCard = (string) (preg_match('/data-zt-details>(.*?)\$mesh = is_array/s', $ztTab, $cm) ? $cm[1] : 'wire:click');
    $check(! str_contains($cfCard, 'wire:click') && ! str_contains($cfCard, 'wire:submit') && str_contains($cfCard, 'Status only'), 'Cloudflare\'s card is still status only');
    $check(! preg_match('/\b(API|Cipi) \d+\.\d+/', (string) preg_replace('/{{--(.*?)--}}/s', '', $ztTab)) && ! preg_match('/\b(API|Cipi) \d+\.\d+/', (string) preg_replace('~/\*.*?\*/|//[^\n]*~s', '', (string) file_get_contents($root.'/src/Support/Mesh.php'))), 'the mesh in the panel: no version of Cipi or of its API in what it says');
    $l = $FW::zeroTrustLocks(['lock_http' => false, 'lock_ssh' => true, 'by' => ['http' => [], 'ssh' => ['tailscale']]]);
    $l2 = $FW::zeroTrustLocks(['lock_http' => true, 'lock_ssh' => false]);
    $check($l['mesh'] === true && $l2['mesh'] === false && str_contains($fwv, 'data-firewall-zt-tab') && str_contains($fwv, 'href="?tab=zt"'), 'Firewall tab: a lock of the mesh is reopened in the Zero Trust tab, and the notice links there');
    $demo = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demo, "\$r('/zt/mesh(/lock|/ssh)?')") && str_contains($demo, 'function ztMeshRoute('), 'the demo API joins, leaves and locks too');

    $appsView = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $check(str_contains($appsView, 'data-create-coming-soon') && str_contains($appsView, "@if(\$appKind === 'custom')") && str_contains($appsView, 'Coming soon</em> page'), 'Create app, custom: the form says what the domain shows while there is no repository');

    echo "--- a deploy stopped on the clock: said as that, with hints of its own\n";
    $jp = new CipiGui\Services\JobOutputParser;
    $generic = $jp->deployHints();
    // What the job of the report carried: the build at Deployer's 300 seconds.
    $old = "[INFO] Deploying 'iceberg'...\n\ntask deploy:vendors\ntask cipi:node_build\n[localhost] Deployer\\Exception\\TimeoutException in deploy.php on line 52:\n\n"
        ."  The command \"test ! -x /home/iceberg/.deployer/node-build.sh || /home/iceberg/.deployer/node-build.sh /home/iceberg/releases/71\" exceeded the timeout of 300 seconds.\n\n"
        ."task deploy:failed\ntask deploy:unlock\n\n\e[0;31m[ERROR]\e[0m Deploy failed (exit 1)\n\e[0;33m[WARN]\e[0m Log: /var/log/cipi-apps/iceberg/deploy.log";
    $check($jp->deployTimeout($old) === ['step' => 'cipi:node_build', 'seconds' => 300, 'build' => true], 'the step and its seconds are read from the output — the step before the error, not deploy:failed after it');
    $check($jp->extractError($old) === 'The build (cipi:node_build) ran for 5 minutes, the most it is given, and was stopped.', 'the error is that sentence, not "Deploy failed (exit 1)"');
    $hints = $jp->deployHints($old);
    $check($hints !== $generic && str_contains($hints[0], 'cipi self-update') && str_contains($hints[0], '30 minutes') && ! str_contains(implode(' ', $hints), 'deploy key'), 'a build stopped at 5 minutes: update the server — not the hints about the Git repository');
    $check(preg_match('/\d+\.\d+/', implode(' ', $hints).$jp->extractError($old)) === 0, '…and no version number in any of it');
    $new = str_replace('of 300 seconds', 'of 1800 seconds', $old);
    $check($jp->extractError($new) === 'The build (cipi:node_build) ran for 30 minutes, the most it is given, and was stopped.' && str_contains($jp->deployHints($new)[0], 'short of memory') && ! str_contains(implode(' ', $jp->deployHints($new)), 'self-update'),
        'a build that used its 30 minutes: where to look, and no "update the server"');
    $node = "task node:install\n[localhost] Deployer\\Exception\\TimeoutException in deploy.php on line 80:\n\n  The command \"export PATH=/opt/cipi/node/22/bin && cd /home/web/releases/3 && npm ci --no-audit --no-fund\" exceeded the timeout of 300 seconds.\n\n[ERROR] Deploy failed (exit 1)";
    $check($jp->deployTimeout($node)['build'] === true && $jp->extractError($node) === 'The build (node:install) ran for 5 minutes, the most it is given, and was stopped.', 'a Node app: its install and its build are build steps too');
    $migrate = "➤ Executing task artisan:migrate\n[localhost] Deployer\\Exception\\TimeoutException in Client.php on line 99:\n\n  The command \"/usr/bin/php8.5 artisan migrate --force\" exceeded the timeout of 300 seconds.\n\n[ERROR] Deploy failed (exit 1)";
    $check($jp->extractError($migrate) === 'The step artisan:migrate ran for 5 minutes, the most it is given, and was stopped.' && str_contains($jp->deployHints($migrate)[0], 'Every step of a deploy has 5 minutes'), 'another step, announced the verbose way: named as a step');
    $check($jp->extractError("The command \"x\" exceeded the timeout of 45 seconds.") === 'A step of the deploy ran for 45 seconds, the most it is given, and was stopped.', 'no step in the output: said without one');
    $api = "task deploy:vendors\ntask cipi:node_build\n\n[cipi-api] Stopped after 120 minutes: the time the API gives a job of this kind. The command had not ended. On the server, `cipi deploy shop --status` says whether a deploy is still running, and the deploy log how far it went.";
    $check(str_starts_with($jp->extractError($api), 'Stopped after 120 minutes: the time the API gives a job of this kind.') && count($jp->deployHints($api)) === 2 && str_contains($jp->deployHints($api)[0], '--status') && str_contains($jp->deployHints($api)[1], 'Unlock deploy'),
        'a deploy job the API closed after its two hours: its line is the error, the hints say where to look');
    // A refused deploy key has hints of its own since 4.14.2 (below): another failure stands for "every other".
    $key = "task deploy:vendors\n[ERROR] Your lock file does not contain a compatible set of packages.";
    $check($jp->deployTimeout($key) === null && $jp->extractError($key) === 'Your lock file does not contain a compatible set of packages.' && $jp->deployHints($key) === $generic && count($generic) === 5, 'every other failed deploy: the error and the hints it had');
    $check($jp->extractError("task deploy:update_code\n[ERROR] Permission denied (publickey).") === 'Permission denied (publickey).', 'a refused key: its line is still the error');
    $trait = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesAsyncJobs.php');
    $check(str_contains($trait, "\$parser->deployHints(\$rawOutput ?? '')"), 'the overlay asks for the hints of this output');

    echo "--- the two clocks of a deploy in the Deploy pipeline card (Laravel and Node apps)\n";
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = (string) file_get_contents($root.'/resources/views/livewire/app-detail.blade.php');
    $check(str_contains($ad, "'dcBuildTimeout' => ['required', 'integer', 'min:60', 'max:3600']") && str_contains($ad, "'dcStepTimeout' => ['required', 'integer', 'min:60', 'max:1800']"), 'the bounds of the server: 60-3600 seconds for the build, 60-1800 for every other step');
    $check(str_contains($ad, "\$this->dcTimeouts = is_numeric(\$data['build_timeout'] ?? null) && is_numeric(\$data['step_timeout'] ?? null);") && (bool) preg_match('/#\[Locked\]\s+public bool \$dcTimeouts = false;/', $ad)
        && str_contains($ad, "if (\$this->dcTimeouts) {\n            \$payload += ['build_timeout' => (int) \$this->dcBuildTimeout, 'step_timeout' => (int) \$this->dcStepTimeout];"),
        'they are shown and sent back only to a server that reported them (the browser cannot say it did)');
    $check(str_contains($ad, "\$payload = ['keep_releases' => (int) \$this->dcKeepReleases, 'predeploy_snapshot' => \$this->dcPredeploySnapshot];\n        if (\$type === 'laravel') {")
        && substr_count($ad, 'if ($this->appHasDeployOptions($this->app ?? [])) {') === 1, 'a Node app loads its deploy options and saves the four it takes — no artisan hook, no asset build');
    $check(str_contains($adv, "@if(\$appType !== 'custom')") && str_contains($adv, 'data-deploy-pipeline-form="{{ $appType }}"') && substr_count($adv, 'data-dc-build-timeout') === 2 && substr_count($adv, 'data-dc-step-timeout') === 2
        && substr_count($adv, '@if($dcTimeouts)') === 2, 'the card: one form for a Laravel app, one for every other type with releases, the two numbers in each');
    $check(substr_count($adv, '@if(') + substr_count($adv, '@if (') === substr_count($adv, '@endif'), 'app-detail: every @if has its @endif');
    $demoApi = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demoApi, "'build_timeout' => 1800, 'step_timeout' => 300") && str_contains($demoApi, "['app' => \$name, 'runtime' => 'node'] + \$a['deploy_config']"), 'the demo API answers with the clocks, and for a Node app');

    echo "--- Create app: a database made with a custom or a Node app\n";
    $appsSrc = (string) file_get_contents($root.'/src/Livewire/Apps.php');
    $appsView = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $check(str_contains($appsSrc, "\$this->dbName = \$isNode || \$isCustom ? trim(\$this->dbName) : '';") && str_contains($appsSrc, "\$rules['dbName'] = ['regex:/^[a-z][a-z0-9_]{1,63}\$/'];")
        && str_contains($appsSrc, "\$payload['db'] = \$this->dbName;"), 'the name is checked like the server checks it, sent as db, and never for a Laravel app');
    $check(str_contains($appsSrc, "'docroot', 'engine', 'dbName',") && str_contains($appsSrc, "'docroot', 'dbName', 'assetBuild'"), 'it is part of the draft: reset with the form, kept while the form has input');
    $check(str_contains($appsSrc, "\$payload['docroot'] = \$this->docroot !== '' ? \$this->docroot : '/';"), 'a custom app always sends its docroot, "/" for htdocs: an older Cipi would ask for it with no terminal and stop');
    $check(str_contains($appsView, "@if(\$appKind !== 'laravel')\n                        <div class=\"grid grid-cols-1 sm:grid-cols-2 gap-4\" data-create-db>") && str_contains($appsView, 'wire:model="dbName"')
        && str_contains($appsView, '@if(count($availableEngines) > 1 && $appKind !== \'wordpress\''), 'the form: the field for custom and Node apps, the engine only where there is a choice (and never for WordPress: MySQL/MariaDB)');
    $check(substr_count($appsView, '@if(') + substr_count($appsView, '@if (') === substr_count($appsView, '@endif'), 'apps: every @if has its @endif');

    echo "--- Server → Transfer: apps sent to another server, with the key and the passphrase managed\n";
    $S = \CipiGui\Support\Sync::class;
    $check($S::sshHost('198.51.100.42', 'https://clients.example.com') === '198.51.100.42' && $S::sshHost(null, 'https://clients.example.com:8443/x') === 'clients.example.com'
        && $S::sshHost('', 'http://[2001:db8::1]/') === '' && $S::sshHost('1.2.3.4; id', 'not a url') === '', 'the address suggested for a server of the panel: its IP, else the host of its URL, never something that is not a host');
    $existing = ['shop', 'docs'];
    $check($S::movable([['app' => 'shop', 'kind' => 'laravel'], ['app' => 'console', 'kind' => 'node'], ['app' => 'docs', 'kind' => 'custom'], ['app' => '', 'kind' => 'laravel']]) === $existing
        && $S::movable([['app' => 'console', 'kind' => 'node']]) === [] && array_keys($S::errors('h1', '22', true, [], [])) === ['syncApps'], 'Node apps are not moved by a transfer: left out of what is sent, and a server with nothing else has nothing to send');
    $check($S::errors('203.0.113.9', '22', true, [], $existing) === [] && $S::errors('fra1.tail1234.ts.net', '2222', false, ['docs'], $existing) === []
        && $S::errors('fd7a:115c:a1e0::6f01', '22', true, [], $existing) === [], 'an IPv4, an IPv6 or a hostname and a port are a target');
    $check(array_keys($S::errors('a b', '22', true, [], $existing)) === ['syncHost'] && array_keys($S::errors('-oProxyCommand=x', '22', true, [], $existing)) === ['syncHost']
        && array_keys($S::errors('', '22', true, [], $existing)) === ['syncHost'] && array_keys($S::errors('host$(id)', '22', true, [], $existing)) === ['syncHost'], 'a host with a space, a leading dash or shell characters is refused in the page');
    $check(array_keys($S::errors('h1', '0', true, [], $existing)) === ['syncPort'] && array_keys($S::errors('h1', '65536', true, [], $existing)) === ['syncPort']
        && array_keys($S::errors('h1', '22x', true, [], $existing)) === ['syncPort'] && array_keys($S::errors('h1', '', true, [], $existing)) === ['syncPort'], 'a port is 1–65535, digits only');
    $check(array_keys($S::errors('h1', '22', false, [], $existing)) === ['syncApps'] && array_keys($S::errors('h1', '22', false, ['shop', 'ghost'], $existing)) === ['syncApps']
        && $S::errors('h1', '22', true, ['ghost'], $existing) === [], 'chosen apps: at least one, all of them on the server (ticks do not count when every app is sent)');
    $ok = ['ok' => true, 'auto_passphrase' => true];
    $check($S::verdict(null, false) === ['none', ''] && $S::verdict($ok, false)[0] === 'ok' && $S::verdict(['ok' => true, 'auto_passphrase' => false], true)[0] === 'old'
        && $S::verdict(['ok' => true], true)[0] === 'old', 'a target that answers is ready only when its Cipi takes the passphrase from the source');
    $check($S::verdict(['ok' => false, 'reason' => 'not-trusted'], false)[0] === 'trust' && str_contains($S::verdict(['ok' => false, 'reason' => 'not-trusted'], false)[1], 'add the key below')
        && str_contains($S::verdict(['ok' => false, 'reason' => 'not-trusted'], true)[1], 'sync-manage'), 'not trusted: the key to add for a server outside the panel, the token to look at for one inside');
    $check($S::verdict(['ok' => false, 'reason' => 'unreachable'], false)[0] === 'error' && str_contains($S::verdict(['ok' => false, 'reason' => 'unreachable'], false)[1], 'from this server, not from your browser')
        && str_contains($S::verdict(['ok' => false, 'reason' => 'host-key-changed'], false)[1], 'ssh-keygen -R') && str_contains($S::verdict(['ok' => false, 'reason' => 'no-cipi'], false)[1], 'Cipi does not')
        && $S::verdict(['ok' => false, 'reason' => 'else', 'message' => 'Odd.'], false) === ['error', 'Odd.'] && $S::verdict(['ok' => false], false)[1] === 'The target could not be checked.', 'every other answer of the check has its sentence, and an unknown one the server\'s own');
    $all = $S::summary(true, $existing, 2, true, false, 'clients');
    $check(str_starts_with($all, 'Send all 2 apps of this server to clients, with their databases?') && str_contains($all, 'their database there is replaced') && str_contains($all, 'Nothing is removed or stopped on this server.'), 'the confirmation says what is sent, where, and what is replaced there');
    $check(str_starts_with($S::summary(false, ['docs'], 2, false, false, '203.0.113.9'), 'Send the app docs to 203.0.113.9, without databases or uploaded files')
        && ! str_contains($S::summary(false, ['docs'], 2, false, false, 'x'), 'is replaced') && str_contains($S::summary(false, ['a', 'b'], 5, true, true, 'x'), '2 apps (a, b)')
        && str_contains($S::summary(false, ['a', 'b'], 5, true, true, 'x'), 'their database and storage there is replaced') && str_starts_with($S::summary(true, ['a'], 1, false, true, 'x'), 'Send the app of this server to x, with their uploaded files?'), 'one app, some apps, with and without data');

    $syncTrait = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesSync.php');
    $syncView = (string) file_get_contents($root.'/resources/views/partials/server-sync.blade.php');
    $apiClient = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($manageClass, 'use ManagesSync;') && str_contains($manageClass, "'sync' => 'Transfer'") && str_contains($manageClass, "'sync' => fn () => \$this->loadSync()")
        && str_contains($manageClass, '$this->syncAfterJob($data);'), 'the server page has the tab, loads it on demand and tells it when a job ends');
    $check(str_contains((string) file_get_contents($root.'/resources/views/livewire/server-manage.blade.php'), "@elseif(\$activeTab === 'sync')\n") && str_contains((string) file_get_contents($root.'/resources/views/livewire/server-manage.blade.php'), "@include('cipi-gui::partials.server-sync')"), 'and shows it');
    $check(str_contains($apiClient, "\$this->get('/sync/key')") && str_contains($apiClient, "'/sync/check', data: ['host' => \$host, 'port' => \$port]") && str_contains($apiClient, "\$this->request('post', '/sync/trust', data: ['key' => \$key])")
        && str_contains($apiClient, "\$this->request('delete', '/sync/trust', data: ['key' => \$key])") && str_contains($apiClient, "\$this->request('post', '/sync/push', data: \$payload)"), 'the client: key, check, trust, untrust, push');
    $check(str_contains((string) file_get_contents($root.'/config/cipi-gui.php'), "'zt-manage', 'sync-manage',"), 'sync-manage is one of the abilities the panel asks a token for');
    $check(substr_count($syncTrait, '$this->serverAllowed(Access::MANAGE, (int) $this->serverId)') >= 3 && substr_count($syncTrait, 'Access::canManageServer($this->panelUser(), $peer->id)') === 2
        && str_contains($syncTrait, "return \$this->manageableServers()->where('id', '!=', (int) \$this->serverId)->values();"), 'checking, starting and removing need Manage on this server; a target of the panel is one the user manages too');
    $check(! preg_match('/passphrase|password/i', str_replace("\$this->syncCheck['auto_passphrase']", '', preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $syncTrait))) && ! str_contains($syncView, 'type="password"') && ! preg_match('/wire:model[.a-z]*="[^"]*pass/i', $syncView)
        && ! str_contains($apiClient, 'auto_passphrase\' =>') && str_contains($syncView, 'never passes through this panel'), 'no passphrase anywhere in the wizard: no field, no property, nothing sent — and the page says so');
    $check(str_contains($syncTrait, "empty(\$this->syncCheck['ok']) || empty(\$this->syncCheck['auto_passphrase'])") && str_contains($syncTrait, "(\$this->syncCheck['host'] ?? null) !== trim(\$this->syncHost)")
        && (bool) preg_match('/public function updatedSyncHost\(\): void\s+\{\s+\$this->syncCheck = null;/', $syncTrait) && (bool) preg_match('/public function updatedSyncPort\(\): void\s+\{\s+\$this->syncCheck = null;/', $syncTrait),
        'a transfer starts only after a check that said yes for this very address and port');
    $check((bool) preg_match('/#\[Locked\]\s+public \?array \$syncCheck = null;/', $syncTrait) && (bool) preg_match('/#\[Locked\]\s+public int \$syncTrustedPeerId = 0;/', $syncTrait)
        && (bool) preg_match('/#\[Locked\]\s+public array \$syncSourceApps = \[\];/', $syncTrait) && (bool) preg_match('/#\[Locked\]\s+public \?array \$syncKey = null;/', $syncTrait), 'what the server said — the check, the key, the apps, where the key was added — cannot be set from the browser');
    $check(str_contains($syncTrait, "if ((\$data['type'] ?? '') !== 'sync-push') {") && str_contains($syncTrait, 'if ($this->syncTrustedPeerId !== 0 && ! $this->syncKeepTrust) {')
        && str_contains($syncTrait, "if (! empty(\$trusted['changed'])) {\n                        \$this->syncTrustedPeerId = \$peer->id;"), 'the key the wizard added is taken back when the transfer ends, whatever its end — not one that was trusted before it');
    $check(str_contains($syncView, 'data-sync-step="what"') && str_contains($syncView, 'data-sync-step="where"') && str_contains($syncView, 'data-sync-step="go"') && str_contains($syncView, 'data-sync-receive')
        && str_contains($syncView, "['serverId' => \$peer->id, 'tab' => 'sync', 'to' => \$server->id]") && str_contains($syncView, 'data-sync-forget'), 'the view: three steps, and the way in from the server that receives');
    $check(str_contains($syncView, '$syncMovable = \\CipiGui\\Support\\Sync::movable($syncSourceApps);') && str_contains($syncView, 'data-sync-node') && str_contains($syncView, "@if(\$item['kind'] === 'node')")
        && str_contains($syncTrait, 'Sync::movable($this->syncSourceApps)'), 'Node apps are shown as not moved, and never counted or sent');
    $check(substr_count($syncView, '@if(') === substr_count($syncView, '@endif') && substr_count($syncView, '<div') === substr_count($syncView, '</div>') && substr_count($syncView, '<section') === substr_count($syncView, '</section>'), 'server-sync: every @if, div and section is closed');
    preg_match_all('/<x-cipi::icon name="([a-z-]+)"/', $syncView, $syncIcons);
    $iconsSrc = (string) file_get_contents($root.'/src/Support/Icons.php');
    $check($syncIcons[1] !== [] && array_filter($syncIcons[1], fn ($n) => ! str_contains($iconsSrc, "'{$n}' =>")) === [], 'every icon of the tab exists');
    $check(! preg_match('/Cipi \d+\.\d+|API \d+\.\d+/', $syncView) && ! str_contains($syncView, "\$syncCheck['cipi']"), 'no version is named in the tab, not even the target\'s');
    $check(str_contains($demoApi, "if (\$r('/sync/(key|check|trust|push)')) {") && str_contains($demoApi, 'function syncPushJob(array &$state, string $profile, array $p): array'), 'the demo API has the four routes and the job');

    echo "--- Backups: SFTP destinations; Server → Updates: signature and delay\n";
    require_once $root.'/src/Support/BackupSftp.php';
    require_once $root.'/src/Support/UpdatePolicy.php';
    $B = \CipiGui\Support\BackupSftp::class;
    $check($B::errors('box', 'u1.your-storagebox.de', '23', 'u1', 'cipi') === [] && $B::errors('vps', 'fd7a::1', '22', 'backup', '/srv/backups') === [], 'an SFTP destination: a name, a host, a port, a user, a folder');
    $check(array_keys($B::errors('s3', 'a;b', '0', 'a b', '../x')) === ['sftpName', 'sftpHost', 'sftpPort', 'sftpUser', 'sftpPath'] && array_keys($B::errors('box', 'h', '22', 'u', '', ['local', 'box'])) === ['sftpName'], 'each field refused as the server would; a name that is taken');
    $check($B::isStorageBox(['host' => 'u1.your-storagebox.de']) && ! $B::isStorageBox(['host' => 'backup.example.com']) && $B::storageBoxCommand(['name' => 'box', 'port' => 23, 'user' => 'u1', 'host' => 'u1.your-storagebox.de']) === 'ssh-copy-id -p 23 -s -f -i cipi-backup-box.pub u1@u1.your-storagebox.de'
        && str_contains($B::authorizedKeysCommand("ssh-ed25519 AAAA x'y"), "echo 'ssh-ed25519 AAAA xy' >> ~/.ssh/authorized_keys"), 'how to install the key: ssh-copy-id -s for a Storage Box, authorized_keys elsewhere — no quote can break the line');
    $mb = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesBackups.php');
    $bv = (string) file_get_contents($root.'/resources/views/partials/server-backups.blade.php').(string) file_get_contents($root.'/resources/views/partials/server-backups-sftp-form.blade.php');
    $check(substr_count($mb, 'if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)') >= 6 && (bool) preg_match('/#\[Locked\]\s+public \?array \$sftpAdded = null;/', $mb) && (bool) preg_match('/#\[Locked\]\s+public \?string \$sftpEditing = null;/', $mb), 'SFTP destinations need Manage; what the server answered cannot be set from the browser');
    $check(! preg_match('/password|secret/i', preg_replace('#/\*.*?\*/|//[^\n]*#s', '', substr($mb, strpos($mb, '// ── SFTP destinations'), 4000))) && ! str_contains($bv, 'type="password"'), 'no password, no secret in the SFTP form');
    $check(str_contains($bv, 'data-backup-sftp-form') && str_contains($bv, 'data-backup-sftp-install') && str_contains($bv, 'wire:click="sftpPresetStorageBox"') && str_contains($bv, "'sftp' => 'sftp://'"), 'the view: the form, the key with how to install it, a Storage Box preset, sftp:// addresses');
    $api = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($api, "\$this->post('/backups/destinations', ['type' => 'sftp'] + \$payload)") && str_contains($api, "'/self-update/policy'"), 'the client: SFTP destinations, the update policy');
    $up = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesUpdatePolicy.php');
    $uv = (string) file_get_contents($root.'/resources/views/partials/server-updates.blade.php');
    $check(str_contains($manageClass, "'updates' => 'Updates'") && str_contains($manageClass, "'updates' => fn () => \$this->loadUpdatePolicy()") && str_contains((string) file_get_contents($root.'/resources/views/livewire/server-manage.blade.php'), "@include('cipi-gui::partials.server-updates')"), 'the server page has an Updates tab');
    $check(str_contains($up, "\$firstTrust = \$this->upVerify && empty(\$this->updatePolicy['signers_ready']);") && str_contains($up, "preg_match('#^SHA256:[A-Za-z0-9+/]{43}\$#', \$fp)") && (bool) preg_match('/#\[Locked\]\s+public \?array \$updatePolicy = null;/', $up), 'the first trust takes a fingerprint the person pasted; what the server said is locked');
    $check(! preg_match("/'\\/self-update'|selfUpdate\(\)|self-update --now'/", $api) && str_contains($uv, 'Starting an update is not done from the panel'), 'the panel never starts an update');
    $check(array_keys(\CipiGui\Support\UpdatePolicy::DELAYS) === [0, 6, 12, 24, 48, 72, 168] && str_contains((string) file_get_contents($root.'/config/cipi-gui.php'), "'updates-view', 'updates-manage',"), 'delays up to a week; the token asks for updates-view and updates-manage');
    $check(substr_count($uv, '@if(') + substr_count($uv, '@if (') === substr_count($uv, '@endif') && substr_count($uv, '<div') === substr_count($uv, '</div>'), 'server-updates: balanced');
    preg_match_all('/<x-cipi::icon name="([a-z-]+)"/', $uv.$bv, $ic);
    $iconsSrc = (string) file_get_contents($root.'/src/Support/Icons.php');
    $check(array_filter(array_unique($ic[1]), fn ($n) => ! str_contains($iconsSrc, "'{$n}' =>")) === [], 'every icon of the two tabs exists');

    echo "--- Backups set up and managed from the panel: on the server first, S3 buckets and SFTP servers on a par, the key, the retention\n";
    $check(preg_match("/VERSION = '(\d+\.\d+\.\d+)'/", $theme, $tv411) === 1 && version_compare($tv411[1], '4.11.1', '>=') && preg_match("/API = '(\d+\.\d+)'/", $theme, $ta411) === 1 && version_compare($ta411[1], '1.49', '>=') && str_contains($changelog, '## [4.11.0]') && str_contains($changelog, '## [4.11.1]'), 'version 4.11.1 or later, for API 1.49 or later');

    echo "--- The .env as text: the file itself, saved as typed (4.11.1)\n";
    $check((bool) preg_match('/function openEnvText\(string \$mode\): void\s*\{\s*if \(! \$this->allowed\(\'env\'\)/', $ad) && str_contains($ad, '$data = $this->client()->showEnvRaw($this->appName);') && str_contains($ad, 'if (! $this->isUnsupported($e)) {'), 'Edit as text reads the file itself; a server without it: the list as text, as before');
    $check((bool) preg_match('/function saveEnvText\(\): void\s*\{\s*if \(! \$this->allowed\(\'env\'\) \|\| \$this->envTextMode !== \'edit\' \|\| ! \$this->envTextRaw\)/', $ad) && str_contains($ad, '$this->client()->updateEnvRaw($this->appName, $this->envText);') && preg_match('/function saveEnvText\(\): void\s*\{.*?\n    \}\n/s', $ad, $saveFn) === 1 && ! preg_match('/trim\(\$this->envText\)\s*[,;)]|EnvText::(parse|dump|quote)/', $saveFn[0]), 'Save sends the text as typed: never parsed, quoted or trimmed (only checked for empty)');
    $check(str_contains($ad, 'Save or discard the changes in the list first'), 'the file is not opened over unsaved changes in the list');
    $check(str_contains($client, '"/apps/{$name}/env/raw"') && str_contains($client, "['text' => \$text]"), 'the client: GET|PUT /apps/{name}/env/raw');
    $check(str_contains($adv, '<form wire:submit="saveEnvText" wire:key="env-text-file"') && str_contains($adv, 'wrap="off"') && str_contains($adv, '@unless($envTextFile)'), 'the file in a textarea that keeps its columns; the list\'s Save is not shown with it');
    $check(str_contains($demo, "case \$sub === '/env/raw' && \$method === 'GET':") && str_contains($demo, "case \$sub === '/env/raw' && \$method === 'PUT':"), 'the demo API keeps the .env as written');
    $srvView = (string) file_get_contents($root.'/resources/views/livewire/servers.blade.php');
    $check(str_contains((string) file_get_contents($root.'/src/Livewire/Servers.php'), "'tokenCommand' => 'sudo cipi api token create --name=gui") && str_contains($srvView, "'title' => 'cipi@your-server'") && ! str_contains($srvView, '(as root)'), 'the token card: sudo cipi, typed as the cipi user');

    require_once $root.'/src/Support/BackupS3.php';
    $S = \CipiGui\Support\BackupS3::class;
    $check($S::errors('offsite', 'acme-offsite', 'AKIAEXAMPLE', 'sEcReT/+=xyz', 'eu-central-1', '', true) === [] && $S::errors(null, 'acme-backups', '', '', 'fsn1', 'https://fsn1.your-objectstorage.com', false) === [], 'an S3 bucket: a new one needs its keys, a change keeps them when left empty');
    $check(array_keys($S::errors('local', 'Bad Bucket', 'AK IA', "x'y", 'eu central', 'ftp://x', true)) === ['s3Name', 's3Bucket', 's3Key', 's3Secret', 's3Region', 's3Endpoint'] && array_keys($S::errors('offsite', 'b1', 'k', 's', 'auto', '', true, ['local', 'offsite'])) === ['s3Name'] && $S::errors('s3', 'b1', 'k', 's', 'auto', '', true, ['local']) === [], 'each field refused as the server would; a name that is taken; s3 is a name like any other');
    $check(array_keys($S::errors(null, 'b1', "AK\nIA", "s\\", 'auto', 'https://<account-id>.r2.cloudflarestorage.com', false)) === ['s3Key', 's3Secret', 's3Endpoint'], 'a key with a line break, a secret with a backslash, an endpoint still to fill in: refused');
    $check($S::providerOf('') === 'aws' && $S::providerOf('https://nbg1.your-objectstorage.com') === 'hetzner' && $S::providerOf('https://abc.r2.cloudflarestorage.com') === 'r2' && $S::providerOf('https://minio.example.com') === 'other' && array_keys($S::PROVIDERS)[0] === 'aws', 'the provider of an endpoint, for a bucket being changed');
    $s3v = (string) file_get_contents($root.'/resources/views/partials/server-backups-s3-form.blade.php');
    $mb = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesBackups.php');
    $bv = (string) file_get_contents($root.'/resources/views/partials/server-backups.blade.php');
    $check(str_contains($s3v, 'type="password" wire:model="s3Secret"') && str_contains($s3v, 'autocomplete="new-password"') && substr_count($mb, "\$this->s3Secret = '';") >= 3, 'the secret: a password field, cleared after every save and every refusal');
    $check((bool) preg_match('/#\[Locked\]\s+public \?string \$s3Editing = null;/', $mb) && (bool) preg_match('/#\[Locked\]\s+public \?string \$backupKeyShown = null;/', $mb), 'which bucket is edited, and the key shown: not set from the browser');
    $s3Section = substr($mb, strpos($mb, '// ── S3 buckets'), (int) strpos($mb, '// ── SFTP destinations') - (int) strpos($mb, '// ── S3 buckets'));
    $check(substr_count($s3Section, 'if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)') >= 5 && str_contains($s3Section, "if (! \$this->backupAllowed('', allowAll: true))"), 'every S3, setup, key and retention action needs Manage');
    $check(! preg_match('/Log::|logger\(|report\(/', $s3Section) && ! str_contains($s3Section, 'session('), 'the secret is never logged nor put in the session');
    $check(substr_count($bv, "@include('cipi-gui::partials.server-backups-s3-form')") === 1 && substr_count($bv, "@include('cipi-gui::partials.server-backups-sftp-form')") === 1 && str_contains($bv, 'wire:click="setUpBackups"') && str_contains($bv, 'data-backup-only-local') && ! str_contains($bv, "openS3Form('s3')") && ! str_contains($bv, 'Run <code>cipi backup configure</code> on the server once'), 'a server without backups is set up here, on the server; then S3 buckets and SFTP servers, and a word while backups are only here');
    $check(str_contains($mb, '$this->client()->configureBackups();') && ! str_contains($mb, 'sftpSetup') && ! str_contains($mb, "s3Editing === 's3'") && str_contains($mb, "\$this->destUse = \$name === '' ? \$this->profilesOnlyLocal() : [];") && str_contains($mb, "\$this->destUse = \$dest === null ? \$this->profilesOnlyLocal() : [];"), 'the setup takes nothing; no default bucket; a new S3 bucket or SFTP server ticks the profiles that keep their runs here only');
    $usev = (string) file_get_contents($root.'/resources/views/partials/server-backups-use.blade.php');
    $check(str_contains($usev, 'wire:model="destUse"') && str_contains((string) file_get_contents($root.'/resources/views/partials/server-backups-s3-form.blade.php'), "@include('cipi-gui::partials.server-backups-use')") && str_contains((string) file_get_contents($root.'/resources/views/partials/server-backups-sftp-form.blade.php'), "@include('cipi-gui::partials.server-backups-use')"), 'both forms ask which profiles to send there');
    $check(! str_contains($bv.$s3v, 'default bucket') && str_contains($bv, "@elseif(\$dType === 's3')<span class=\"badge badge-mono\">S3</span>") && ! str_contains($bv, "empty(\$dest['default'])"), 'no default bucket in the tab: an S3 badge like the SFTP one, s3 removable like any other');
    $check(str_contains($bv, 'data-backup-s3-add') && str_contains($bv, 'data-backup-s3-edit') && str_contains($bv, 'data-backup-s3-remove') && str_contains($bv, 'data-backup-key-show') && str_contains($bv, 'data-backup-key-rotate') && str_contains($bv, 'wire:click="pruneBackups(true)"') && str_contains($bv, 'wire:click="pruneBackups(false)"'), 'the tab: S3 buckets added, changed and removed; the key shown and rotated; the retention previewed and applied');
    $check(str_contains($bv, 'data-confirm="Show the backup encryption key?') && str_contains($bv, 'data-confirm="Make a new encryption key?') && str_contains($bv, 'data-confirm="Apply every profile') , 'showing the key, rotating it and applying the retention are confirmed');
    $check(! str_contains($bv, 'which the panel never handles') && ! str_contains($bv, "'s3://'.(\$dest['bucket'] ?? '') }}</span></span></label>"), 'no "S3 on the server only" left; a profile\'s Where names an SFTP server as one');
    $api = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($api, "\$this->post('/backups/destinations', ['type' => 's3'] + \$payload)") && str_contains($api, "\$this->put('/backups/config', [])") && str_contains($api, "\$this->get('/backups/key')") && str_contains($api, "\$this->post('/backups/key/rotate')") && str_contains($api, "\$this->post('/backups/prune'"), 'the client: S3 destinations, the setup, the key, the retention');
    $check(! str_contains($api, "'/backups/fetch'") && ! str_contains($mb, 'fetch'), 'downloading a run stays on the server');
    $uv = (string) file_get_contents($root.'/resources/views/partials/server-updates.blade.php');
    $up = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesUpdatePolicy.php');
    $check(str_contains($uv, "array_key_exists('signed_releases', \$up)") && str_contains($uv, 'data-updates-unsigned') && str_contains($uv, '@disabled(! $canManage || (! $upSigned && empty($up[\'verify\'])))') && str_contains($up, 'Signed releases are not available at the moment'), 'signed releases: not available yet — said, the box cannot be ticked, a save is refused before it is sent');
    $demo = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demo, "\$sub === '/config' && \$method === 'PUT'") && str_contains($demo, "case 'backup-prune':") && str_contains($demo, "'signed_releases' => \$shipped !== []") && str_contains($demo, '$shipped = [];'), 'the demo API: the setup, S3 buckets, the key, the retention; no signed release');
    foreach ([$s3v, $bv, $uv] as $v) {
        $check(! preg_match('/\b(Cipi|API|cipi\/api|cipi\/gui) \d+\.\d+/', $v), 'no version is named in the view');
    }
    $sfv = (string) file_get_contents($root.'/resources/views/partials/server-backups-sftp-form.blade.php');
    $check(substr_count($sfv, '@if(') + substr_count($sfv, '@if (') === substr_count($sfv, '@endif') && substr_count($sfv, '<div') === substr_count($sfv, '</div>') && str_contains($sfv, "data-backup-sftp-form=\"{{ \$sftpEditing ? 'edit' : 'new' }}\""), 'the SFTP form: balanced');
    $check(substr_count($s3v, '@if(') + substr_count($s3v, '@if (') === substr_count($s3v, '@endif') && substr_count($s3v, '<div') === substr_count($s3v, '</div>') && substr_count($bv, '@if(') + substr_count($bv, '@if (') === substr_count($bv, '@endif') && substr_count($bv, '<div') === substr_count($bv, '</div>'), 'server-backups and the S3 form: balanced');
    preg_match_all('/<x-cipi::icon name="([a-z-]+)"/', $s3v.$bv.$uv, $ic);
    $check(array_filter(array_unique($ic[1]), fn ($n) => ! str_contains($iconsSrc, "'{$n}' =>")) === [], 'every icon of the S3 form exists');

    echo "--- 4.12.0: the page cache in memory, the WordPress object cache, a Laravel app's Valkey from its page\n";
    require_once $root.'/src/Support/ObjectCache.php';
    $OC = \CipiGui\Support\ObjectCache::class;
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = (string) file_get_contents($root.'/resources/views/livewire/app-detail.blade.php');
    $api = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $theme = (string) file_get_contents($root.'/src/Support/Theme.php');
    $changelog = (string) file_get_contents($root.'/CHANGELOG.md');
    $check(preg_match("/VERSION = '(\d+\.\d+\.\d+)'/", $theme, $tv412) === 1 && version_compare($tv412[1], '4.12.0', '>=') && preg_match("/API = '(\d+\.\d+)'/", $theme, $ta412) === 1 && version_compare($ta412[1], '1.50', '>=') && str_contains($changelog, '## [4.12.0]'), 'version 4.12.0 or later, for API 1.50 or later');
    // where the pages are kept: the server's own numbers
    $check($PC::tmpfsMb('256m') === 320 && $PC::tmpfsMb('64m') === 96 && $PC::tmpfsMb('1g') === 1280 && $PC::tmpfsMb('16m') === 48 && $PC::tmpfsMb('nope') === 0, 'the tmpfs of a cache in memory: its size and a quarter more, 32 MB at least — as the server counts it');
    $check($PC::storageValid('disk') && $PC::storageValid('memory') && ! $PC::storageValid('ram') && ! $PC::storageValid(''), 'storage: disk or memory');
    $check(str_contains($ad, 'if ($this->pageCacheHasStorage()) {') && str_contains($ad, "\$payload['storage'] = \$this->cacheStorage;") && str_contains($ad, "return is_array(\$this->pageCache) && array_key_exists('storage', \$this->pageCache);"), 'storage is sent only to a server that says where its pages are (an older one would not know the field)');
    $check(str_contains($adv, 'data-page-cache-storage') && str_contains($adv, 'wire:model.live="cacheStorage"') && str_contains($adv, '@if($pcHasStorage)') && str_contains($adv, 'data-page-cache-memory-over') && str_contains($adv, 'data-page-cache-memory-missing') && str_contains($adv, "{{ \$pcInMemory ? 'In memory' : 'On disk' }}"),
        'the Cache tab: on disk or in memory, the RAM it takes and what is left, memory asked and not mounted said');
    // the object cache: the form's values are the server's rules
    $check($OC::memoryNormalize('64m') === '64mb' && $OC::memoryNormalize('1G') === '1gb' && $OC::memoryNormalize('256MB') === '256mb' && $OC::memoryNormalize('15mb') === null && $OC::memoryNormalize('9gb') === null && $OC::memoryNormalize('64mb;x') === null && $OC::memoryNormalize('') === null, 'object cache memory: 16 MB to 8 GB, as Valkey writes it');
    $check($OC::memoryLabel('64mb') === '64 MB' && $OC::memoryLabel('1gb') === '1 GB' && $OC::hitRatio(94.7) === '94.7%' && $OC::hitRatio(90) === '90%' && $OC::hitRatio(null) === '—', 'object cache: memory and reads found for people');
    $base = ['supported' => true, 'wordpress' => true, 'enabled' => true, 'instance' => 'running', 'config' => ['state' => 'on'], 'dropin' => 'redis-cache'];
    $check($OC::state($base) === 'ready' && $OC::state(['dropin' => 'none'] + $base) === 'plugin' && $OC::state(['dropin' => 'object-cache-pro'] + $base) === 'other-dropin' && $OC::state(['config' => ['state' => 'none']] + $base) === 'config'
        && $OC::state(['instance' => 'stopped'] + $base) === 'stopped' && $OC::state(['enabled' => false, 'config' => ['state' => 'disabled']] + $base) === 'disabled' && $OC::state(['enabled' => false, 'config' => ['state' => 'none']] + $base) === 'off'
        && $OC::state(['wordpress' => false] + $base) === 'not-wordpress' && $OC::state(['supported' => false] + $base) === 'unsupported' && $OC::state(null) === 'unsupported', 'object cache: ready, one step in WordPress, another drop-in, wp-config.php changed, stopped, off, off with the drop-in still there');
    $check(str_contains($api, '"/apps/{$app}/cache/object"') && str_contains($api, '"/apps/{$app}/cache/object/flush"') && str_contains($api, 'public function setObjectCache(string $app, array $payload): array'), 'the client: the object cache, its change, its flush');
    $check(preg_match('/public function saveObjectCache\(\): void\s*\{\s*if \(! \$this->allowed\(\'edit\'\)\)/', $ad) === 1 && preg_match('/public function disableObjectCache\(\): void\s*\{\s*if \(! \$this->allowed\(\'edit\'\)\)/', $ad) === 1
        && preg_match('/public function flushObjectCache\(\): void\s*\{\s*if \(! \$this->allowed\(\(\$this->can\[\'deploy\'\] \?\? false\) \? \'deploy\' : \'edit\'\)\)/', $ad) === 1, 'object cache: on and off with Edit, emptied by whoever may empty the page cache');
    $check(str_contains($ad, 'ObjectCache::memoryNormalize($this->objectCacheMemory)') && str_contains($ad, "\$this->objectCacheRefused = self::plainCliText(\$e->getMessage());"), 'object cache: the memory checked before it is sent; a refusal shown in its card, nothing changed');
    $check(str_contains($adv, "@if(\$kind === 'custom')") && str_contains($adv, 'data-object-cache') && str_contains($adv, 'wire:submit="saveObjectCache"') && str_contains($adv, 'wire:click="flushObjectCache"') && str_contains($adv, 'wire:click="disableObjectCache"') && str_contains($adv, 'data-object-cache-next-step') && str_contains($adv, 'Settings → Redis → <strong>Enable Object Cache</strong>') && str_contains($adv, 'data-object-cache-conflict') && str_contains($adv, 'data-object-cache-cleanup'),
        'a custom app: the object cache card — on, its memory, empty it, off; the one step left in WordPress; a WP_REDIS_ constant of its own; the line left while the drop-in is there');
    $check(! str_contains($adv, 'WP_REDIS_PASSWORD') && ! preg_match('/\[\'password\'\]|\["password"\]/', $adv), 'no password in the card: it stays in wp-config.php, on the server');
    // a Laravel app's Valkey, from its own page
    $check(str_contains($adv, "@elseif(\$isLaravel)") && str_contains($adv, 'data-app-valkey') && str_contains($adv, 'wire:click="isolateAppValkey"') && str_contains($adv, 'wire:click="shareAppValkey"') && str_contains($adv, 'wire:click="restartAppValkey"') && str_contains($adv, 'data-confirm="Give {{ $app[\'app\'] }} its own Valkey instance?'),
        'a Laravel app: its Valkey on its page — own or shared, Give it a Valkey of its own (asked first), restart, share again');
    $check(substr_count($ad, "if (! \$this->serverAllowed(Access::MANAGE, (int) (\$this->serverId ?? 0)) || (\$this->appValkey['uses'] ?? null) !== ") === 3 && str_contains($ad, "\$this->startJob(\"Valkey of its own for {\$this->appName}\", fn (CipiApiClient \$api) => \$api->valkeyIsolate(\$this->appName));")
        && str_contains($ad, 'return Access::canManageServer($this->panelUser(), (int) ($this->serverId ?? 0));'), 'a Valkey instance is the server\'s: isolate, share and restart need Manage on the server, as on its Services tab; isolate is a job');
    $check(str_contains($ad, "'cache' => [\$this->loadPageCache(), \$this->loadCacheExtras()],   // a deploy empties it; a Valkey job changes it"), 'after a job, the Cache tab is read again — the Valkey of the app with it');
    // What people read: not the comments of the template, not its @php blocks.
    $advText = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/@php.*?@endphp/s'], '', $adv);
    $check(! preg_match('/\b(Cipi|API|cipi\/api|cipi\/gui) \d+\.\d+/', $advText), 'app-detail: no version of Cipi or of its API in its text');
    preg_match_all('/<x-cipi::icon name="([a-z-]+)"/', $adv, $ic412);
    $check(array_filter(array_unique($ic412[1]), fn ($n) => ! str_contains($iconsSrc, "'{$n}' =>")) === [], 'every icon of the app page exists');
    $check(substr_count($adv, '<div') === substr_count($adv, '</div>') && substr_count($adv, '@switch(') === substr_count($adv, '@endswitch'), 'app-detail: balanced');
    $demo = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demo, "case \$sub === '/cache/object' && \$method === 'GET':") && str_contains($demo, "case \$sub === '/cache/object/flush' && \$method === 'POST':") && str_contains($demo, "'storage' => (string) \$cache['storage']") && preg_match('/function objectCacheView\(.*?\n\}\n/s', $demo, $ocv) === 1 && ! str_contains($ocv[0], 'password'), 'the demo API: storage, the object cache — no password in it');

    echo "--- 4.13.0: HTTP/2 and HTTP/3 on the Firewall tab\n";
    $F = \CipiGui\Support\Firewall::class;
    $off = ['nginx' => ['version' => '1.31.9', 'security' => 'patched', 'floor' => '1.31.9'],
        'http2' => ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => []],
        'http3' => ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => [], 'https_vhosts' => 3, 'vhosts' => 0, 'without' => [], 'udp' => 'closed', 'held_by' => []]];
    $check($F::protocols([]) === null && $F::protocols(['protocols' => null]) === null && $F::protocols(['protocols' => 'on']) === null, 'a server that says nothing of them: null (the card says to update it)');
    $p = $F::protocols(['protocols' => $off]);
    $check($p['blocked'] === null && $p['nginx'] === '1.31.9' && $p['http2'] === ['enabled' => false, 'available' => true, 'reason' => null, 'elsewhere' => [], 'can_enable' => true]
        && $p['http3']['can_enable'] === true && $p['http3']['port'] === 'closed' && $p['http3']['holders'] === [] && $p['http3']['https_vhosts'] === 3, 'both off on a patched nginx: each may be turned on');
    $on = $off; $on['http2']['enabled'] = true; $on['http3'] = ['enabled' => true, 'available' => true, 'https_vhosts' => '3', 'vhosts' => '2', 'without' => ['old', 7, ''], 'udp' => 'open', 'held_by' => []];
    $p = $F::protocols(['protocols' => $on]);
    $check($p['http2']['enabled'] && ! $p['http2']['can_enable'] && $p['http3']['enabled'] && ! $p['http3']['can_enable'] && $p['http3']['port'] === 'open' && $p['http3']['vhosts'] === 2 && $p['http3']['without'] === ['old'], 'both on: 443/udp open, the vhosts counted, the apps left out named');
    $held = $on; $held['http3']['udp'] = 'closed'; $held['http3']['held_by'] = ['cloudflare', 'TAILSCALE', 'evil', 5];
    $p = $F::protocols(['protocols' => $held]);
    $check($p['http3']['port'] === 'held' && $p['http3']['holders'] === ['Cloudflare', 'Tailscale'], 'a Zero Trust lock keeps 443/udp closed: held, by whom — and only the three it can be');
    $closed = $on; $closed['http3']['udp'] = 'closed';
    $nofw = $on; $nofw['http3']['udp'] = 'no-firewall';
    $odd = $on; $odd['http3']['udp'] = 'wide-open';
    $check($F::protocols(['protocols' => $closed])['http3']['port'] === 'closed' && $F::protocols(['protocols' => $nofw])['http3']['port'] === 'unfiltered' && $F::protocols(['protocols' => $odd])['http3']['port'] === 'closed', 'on with the port closed and nobody holding it: closed; no firewall active: unfiltered; an unknown value is not open');
    $vuln = $off; $vuln['nginx'] = ['version' => '1.31.8', 'security' => 'vulnerable', 'floor' => '1.31.9'];
    $p = $F::protocols(['protocols' => $vuln]);
    $check(str_contains((string) $p['blocked'], 'nginx 1.31.8 lacks the latest security fixes (1.31.9 has them)') && ! $p['http2']['can_enable'] && ! $p['http3']['can_enable'], 'an nginx below its floor: neither is offered, and the card says why');
    $distro = $off; $distro['nginx'] = ['version' => '1.24.0', 'security' => 'distro', 'floor' => '1.31.9'];
    $distro['http2'] = ['enabled' => false, 'available' => false, 'reason' => 'nginx 1.24.0 has no http2 directive (1.25.1 and later do) — nginx.org mainline has it: cipi nginx upgrade'];
    $p = $F::protocols(['protocols' => $distro]);
    $check(str_contains((string) $p['blocked'], "Ubuntu's archive") && ! $p['http2']['available'] && str_contains((string) $p['http2']['reason'], 'no http2 directive') && ! $p['http2']['can_enable'], 'the Ubuntu archive\'s nginx: not offered, the server\'s reason kept');
    $own = $off; $own['http3']['elsewhere'] = ['/etc/nginx/sites-enabled/own']; $own['http2']['elsewhere'] = ['/etc/nginx/sites-enabled/legacy'];
    $p = $F::protocols(['protocols' => $own]);
    $check(! $p['http3']['can_enable'] && $p['http3']['elsewhere'] === ['/etc/nginx/sites-enabled/own'] && $p['http2']['can_enable'], 'QUIC already set up by hand: HTTP/3 is not offered (the server would refuse); HTTP/2 elsewhere is only named');
    $un = $on; $un['nginx']['autoupdate'] = false;
    $quiet = $off; $quiet['nginx']['autoupdate'] = false;
    $check($F::protocols(['protocols' => $un])['unattended'] === true && $F::protocols(['protocols' => $quiet])['unattended'] === false && $F::protocols(['protocols' => $on])['unattended'] === false,
        'nginx\'s nightly update off: said while one of the two is on — not while both are off, nor on a server that does not say');
    $check($F::managedLabel('http3') === 'HTTP/3' && $F::managedLabel('zero-trust') === 'Zero Trust', 'the rule of 443/udp is HTTP/3\'s');

    $fwView = (string) file_get_contents($root.'/resources/views/livewire/firewall.blade.php');
    $fwComp = (string) file_get_contents($root.'/src/Livewire/Firewall.php');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $card = substr($fwView, (int) strpos($fwView, '{{-- ── HTTP/2 and HTTP/3'), (int) strpos($fwView, '{{-- ── CrowdSec') - (int) strpos($fwView, '{{-- ── HTTP/2 and HTTP/3'));
    $check(str_contains($card, 'data-firewall-protocols') && str_contains($card, 'data-protocol="http2"') && str_contains($card, 'data-protocol="http3"')
        && str_contains($card, "wire:click=\"setProtocol('http2', true)\"") && str_contains($card, "wire:click=\"setProtocol('http2', false)\"")
        && str_contains($card, "wire:click=\"setProtocol('http3', true)\"") && str_contains($card, "wire:click=\"setProtocol('http3', false)\""), 'Firewall tab: the HTTP/2 and HTTP/3 card — each on and off');
    $check(str_contains($card, 'data-protocols-unsupported') && str_contains($card, 'data-protocols-blocked') && str_contains($card, 'data-protocol-held') && str_contains($card, 'data-protocol-closed') && str_contains($card, 'data-protocol-unavailable') && str_contains($card, 'data-protocols-unattended'),
        '…a word for an older server, an nginx to update first, a port a lock holds, a port left closed, an nginx that cannot, an nginx nobody updates at night');
    $check(substr_count($card, "@if(\$h2['enabled'])") >= 2 && str_contains($card, "@elseif(\$h2['can_enable'])") && str_contains($card, "@elseif(\$h3['can_enable'])") && substr_count($card, 'data-confirm="Turn HTTP/') === 4, '…Turn on only where the server says it may be; every on and off asks first');
    $cardText = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/@php.*?@endphp/s'], '', $card);
    $check(! preg_match('/\b(Cipi|API|cipi\/api|cipi\/gui) \d+\.\d+/', $cardText) && ! preg_match('/[^o] cipi (nginx|self-update|autoupdate)/', $cardText), '…no version of Cipi or of its API in its text; every command with sudo');
    $check(substr_count($card, '<div') === substr_count($card, '</div>') && substr_count($card, '@if(') === substr_count($card, '@endif') && substr_count($card, '<li') === substr_count($card, '</li>'), '…balanced');
    $check(str_contains($fwView, "@if((\$rule['managed_by'] ?? '') === 'http3')") && strpos($fwView, "=== 'http3')") < strpos($fwView, "@elseif(! empty(\$rule['protected']))"), 'the rules table: 443/udp reads HTTP/3, not "Kept open"');
    $check(preg_match('/public function setProtocol\(string \$protocol, bool \$on\): void\s*\{\s*if \(! \$this->serverAllowed\(Access::MANAGE, \(int\) \$this->serverId\)\) \{\s*return;/', $fwComp) === 1
        && str_contains($fwComp, "if (\$state === null || ! in_array(\$protocol, ['http2', 'http3'], true)) {") && str_contains($fwComp, "! \$state[\$protocol]['can_enable']") && str_contains($fwComp, "if (! \$on && ! \$state[\$protocol]['enabled']) {"),
        'the component: Manage, one of the two, on only when the server says it may be, off only when it is on');
    $check(str_contains($fwComp, "'protocols' => F::protocols(\$this->firewall),") && str_contains($fwComp, '$api->firewallProtocol($protocol, $on)'), '…the card is drawn from what the server last said');
    $check(str_contains($client, "public function firewallProtocol(string \$protocol, bool \$on): array") && str_contains($client, "\$this->firewallChange(\$on ? 'put' : 'delete', '/firewall/'.\$protocol, [])") && str_contains($client, "if (! in_array(\$protocol, ['http2', 'http3'], true)) {"), 'the client: PUT|DELETE /firewall/http2 and /firewall/http3, and nothing else');
    $demo = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demo, "'protocols' => [") && str_contains($demo, 'function demoFirewallProtocols(array &$fw, array $s): void') && str_contains($demo, "if (\$action === '/http2' || \$action === '/http3') {") && str_contains($demo, '|/real-ip/refresh|/http2|/http3)?'), 'demo API: protocols, on and off, 443/udp as its own rule');
    $check(str_contains((string) file_get_contents($root.'/dev/screenshots.mjs'), "'firewall-protocols', 'firewall-protocols-light'") , 'screenshots: firewall-protocols');
    $theme = (string) file_get_contents($root.'/src/Support/Theme.php');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.13.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.13.0]'), 'version 4.13.0+ (changelog 4.13.0)');

    echo "--- 4.13.1: an empty log, or none yet, is not a server to update\n";
    $lv = (string) file_get_contents($root.'/src/Livewire/LogViewer.php');
    $lvv = (string) file_get_contents($root.'/resources/views/livewire/log-viewer.blade.php');
    $term = (string) file_get_contents($root.'/resources/views/partials/terminal.blade.php');
    $check(! str_contains($lv, 'self-update') && ! str_contains($lv, 'not returned by the server API'), 'the log viewer never tells to update the server itself: the server\'s warnings do, when it did not answer');
    $check(str_contains($lv, "if (\$this->files === [] && \$this->warnings === []) {") && str_contains($lv, '$this->hint = $this->noFileHint($this->logType);'), 'no file and no warning: the hint says when that log appears');
    $check(! preg_match('/if \(\$lines === \[\]\) \{\s*continue;/', $lv) && str_contains($lv, "\$file['empty'] = \$lines === [] && (int) (\$file['total_lines'] ?? 0) === 0;"), 'a file with no lines is kept, marked empty when it has none at all');
    $check(str_contains($lvv, "'emptyText' => (\$file['empty'] ?? false)") && str_contains($lvv, 'No older lines in this file.') && str_contains($term, "{{ \$emptyText ?? 'No output.' }}"), 'the view: an empty file says so, a page older than the file says so; the terminal keeps "No output." for the rest');
    $check(str_contains($lv, "'php' => 'No PHP-FPM log for this app yet: PHP writes php-fpm-error.log at the first error a request raises.") && str_contains($lv, "'laravel' => 'No Laravel log for this app yet: Laravel writes storage/logs/laravel.log at its first entry.'"), 'the hints for PHP-FPM and Laravel say when each file is written');
    $check(! preg_match('/\b(Cipi|API) [0-9]+\.[0-9]+/', $lv.$lvv), 'no Cipi or API version in the texts');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.13.1', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.13.1]'), 'version 4.13.1+ (changelog 4.13.1)');
    echo "--- 4.14.0: WordPress, Symfony and Laravel Rust in the create form\n";
    $appsC = (string) file_get_contents($root.'/src/Livewire/Apps.php');
    $appsV = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $traitC = (string) file_get_contents($root.'/src/Livewire/Concerns/InteractsWithCipiServer.php');
    $check(str_contains($appsC, "public const FRAMEWORK_KINDS = ['wordpress' => 'wordpress', 'symfony' => 'symfony', 'rust' => 'laravel-rust', 'go' => 'laravel-go'];") && str_contains($appsC, "in_array(\$kind, ['laravel', 'wordpress', 'symfony', 'rust', 'go', 'node', 'custom'], true)")
        && str_contains($appsC, 'if (isset(self::FRAMEWORK_KINDS[$this->appKind])) {'), 'the create form knows six kinds; three are a framework of their own and take their own path');
    $check(str_contains($appsC, "'framework' => \$framework, 'repository' => \$this->repository") && str_contains($appsC, "'repository' => ['required', 'string', 'max:512'],")
        && str_contains($appsC, "'repository.required' => 'A Git repository is required: each deploy is a release of it. A site uploaded over SFTP is a Custom PHP app.'"), 'the three are sent with framework and a repository, which is required and says where SFTP-only goes');
    $check(str_contains($appsC, "public const WORDPRESS_LAYOUTS = ['classic' => '', 'bedrock' => 'web', 'radicle' => 'public'];") && str_contains($appsC, "\$payload['docroot'] = \$layoutDocroot;") && str_contains($appsC, "\$payload['no_db'] = true;") && str_contains($appsC, "\$payload['queue'] = false;") && str_contains($appsC, "\$payload['scheduler'] = false;")
        && ! str_contains($appsC, "\$payload['queue'] = true"), 'WordPress layouts: classic at the root, Bedrock docroot web, Radicle docroot public; no_db, and queue and scheduler only when turned off');
    $check(str_contains($appsV, "'wordpress' => ['WordPress',") && str_contains($appsV, "'symfony' => ['Symfony',") && str_contains($appsV, "'rust' => ['Laravel Rust',") && str_contains($appsV, 'data-create-repo-required')
        && str_contains($appsV, 'data-create-wp-layout') && str_contains($appsV, '<option value="radicle">Radicle (roots.io)</option>') && str_contains($appsV, 'data-create-no-db') && str_contains($appsV, 'data-create-rust-beta') && str_contains($appsV, 'wire:model="rustQueue"') && str_contains($appsV, 'wire:model="rustScheduler"'), 'the view: the three types, the repository note, the WordPress layout (Radicle among them), No database, the beta note, the two switches');
    $check(str_contains($appsV, "'custom' => ['Custom PHP', 'Any PHP or static site — Git or SFTP only, your docroot']"), 'Custom PHP is what is left for SFTP-only sites, and no longer names WordPress');
    $check(str_contains($traitC, "protected const APP_FRAMEWORKS = ['wordpress' => 'WordPress', 'symfony' => 'Symfony', 'laravel-rust' => 'Laravel Rust', 'laravel-go' => 'Laravel Go'];") && str_contains($traitC, 'return self::APP_FRAMEWORKS[$framework];')
        && (bool) preg_match('/protected function appKind\(array \$app\): string\s*\{\s*return match \(true\) \{\s*\$this->isNodeApp\(\$app\) => \'node\',\s*\$this->isCustomApp\(\$app\) => \'custom\',\s*default => \'laravel\',/', $traitC), 'the label is the framework; appKind() still answers node, custom or laravel, so every tab is where it was');
    $check(! preg_match('/\b(Cipi|API) [0-9]+\.[0-9]+/', $appsV), 'no Cipi or API version in the create form');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.14.0', '>=') && (bool) preg_match("/API = '1\.(5[2-9]|[6-9][0-9])'/", $theme) && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.14.0]'), 'version 4.14.0 or later, for API 1.52 or later; 4.14.0 is in the changelog');

    echo "--- Symfony's environment and workers, Inertia SSR, the Rust toolchain, names under a wildcard\n";
    $appsC2 = (string) file_get_contents($root.'/src/Livewire/Apps.php');
    $appsV2 = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $check(str_contains($appsC2, '$wantsEngine = $engines !== [] && ! $isWordPress && ! $this->noDb;') && str_contains($appsC2, "in_array(\$this->appKind, ['wordpress', 'symfony', 'rust', 'go'], true)")
        && str_contains($appsV2, "@if(in_array(\$appKind, ['wordpress', 'symfony', 'rust', 'go'], true))"), 'a Symfony app has its database unless told not to: the engine is chosen, No database is offered');
    $check(str_contains($appsC2, "\$payload['worker'] = true;") && str_contains($appsC2, "\$payload['ssr'] = true;") && str_contains($appsC2, 'public bool $symfonyWorker = false;') && str_contains($appsC2, 'public bool $rustSsr = false;')
        && str_contains($appsC2, '$this->symfonyWorker = false;') && str_contains($appsC2, '$this->rustSsr = false;'), 'worker, scheduler and ssr are off unless ticked, sent only for their type, and do not follow to another type');
    $check(str_contains($appsV2, 'data-create-symfony-workers') && str_contains($appsV2, 'wire:model="symfonyWorker"') && str_contains($appsV2, 'wire:model="symfonyScheduler"') && str_contains($appsV2, 'data-create-rust-ssr')
        && str_contains($appsV2, 'One app per server can have it'), 'the view: the two Symfony switches, SSR for Laravel Rust with its one-per-server note');
    $api2 = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($api2, "\$this->get('/rust')['data']") && str_contains($api2, "\$this->post('/rust/'.rawurlencode(\$action));") && str_contains($api2, '"/apps/{$app}/rust/clean"')
        && str_contains($api2, "\$this->get('/nginx/wildcards')['data']") && str_contains($api2, "\$this->post('/nginx/wildcards/sync')['data']"), 'the client: the Rust toolchain and the wildcard report');
    $sm2 = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $smV2 = (string) file_get_contents($root.'/resources/views/livewire/server-manage.blade.php');
    $check((bool) preg_match('/#\[Locked\]\s+public \?array \$rustStatus = null;/', $sm2) && str_contains($sm2, "\$labels = ['install' => 'Install Rust', 'update' => 'Update Rust', 'prune' => 'Remove unused Rust toolchains'];")
        && str_contains($sm2, "! isset(\$labels[\$action]) || ! \$this->serverAllowed(Access::MANAGE") && str_contains($sm2, "in_array(\$app, \$known, true)")
        && ! str_contains($sm2, "'remove' => 'Remove Rust'"), 'the server page: Rust read from the server (locked), three jobs for a manager, a cache removed only for an app the server listed; nothing removes Rust');
    $check(str_contains($smV2, 'data-rust-toolchain') && str_contains($smV2, '@if($rustStatus !== null)') && str_contains($smV2, "wire:click=\"rustAction('update')\"") && str_contains($smV2, 'wire:click="cleanRust(@js($rustApp[\'app\']))"')
        && str_contains($smV2, 'Inertia SSR') && ! str_contains($smV2, 'badge-warning'), 'its card: shown once the server reports it, the toolchain, pinned ones, each app with what runs beside it');
    $fwC = (string) file_get_contents($root.'/src/Livewire/Firewall.php');
    $fwV = (string) file_get_contents($root.'/resources/views/livewire/firewall.blade.php');
    $check((bool) preg_match('/#\[Locked\]\s+public \?array \$wildcards = null;/', $fwC) && str_contains($fwC, '$this->wildcards = $this->client()->nginxWildcards();') && str_contains($fwC, 'public function syncWildcards(): void')
        && str_contains($fwC, '$this->wildcards === null || ! $this->serverAllowed(Access::MANAGE'), 'the firewall page reads the names held under a wildcard on its own request; writing the guard again needs Manage');
    $check(str_contains($fwV, 'data-firewall-wildcards') && str_contains($fwV, '@if($wildcards !== null)') && str_contains($fwV, 'data-wildcards-none') && str_contains($fwV, 'Install its certificate')
        && str_contains($fwV, "'server' => \$serverId]"), 'its card: nothing on a server that does not report it, "None held" as the normal state, each name with the way out');

    $syncT = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesSync.php');
    require_once $root.'/src/Support/Sync.php';
    $check(str_contains($syncT, "'kind' => match (\$this->appFramework(\$app)) { 'laravel-rust' => 'rust', 'laravel-go' => 'go', default => \$this->appKind(\$app) },")
        && \CipiGui\Support\Sync::movable([['app' => 'fast', 'kind' => 'rust'], ['app' => 'web', 'kind' => 'node'], ['app' => 'blog', 'kind' => 'custom'], ['app' => 'shop', 'kind' => 'laravel']]) === ['fast', 'blog', 'shop'],
        'a transfer moves a Laravel Rust app with the others; a plain Node app is still left out');

    echo "--- 4.14.0: a server's and an app's sections in a grouped column\n";
    $secNav = (string) file_get_contents($root.'/resources/views/partials/section-nav.blade.php');
    $secDrawer = (string) file_get_contents($root.'/resources/views/partials/section-nav-drawer.blade.php');
    $css = (string) file_get_contents($root.'/resources/css/cipi-gui.css');
    $smV = (string) file_get_contents($root.'/resources/views/livewire/server-manage.blade.php');
    $adV = (string) file_get_contents($root.'/resources/views/livewire/app-detail.blade.php');
    $check(! str_contains($smV, 'class="tabs"') && ! str_contains($adV, 'class="tabs"'), 'no sideways row of tabs on the server and app pages');
    $check(substr_count($smV, "@include('cipi-gui::partials.section-nav', \$sectionNav)") === 1 && substr_count($smV, "@include('cipi-gui::partials.section-nav-drawer', \$sectionNav)") === 1
        && substr_count($adV, "@include('cipi-gui::partials.section-nav', \$sectionNav)") === 1 && substr_count($adV, "@include('cipi-gui::partials.section-nav-drawer', \$sectionNav)") === 1, 'both pages: the column and the drawer, from the sectionNav their component hands over');
    $check(str_contains($secNav, "'section-nav-column' => ! \$drawer") && ! str_contains($secNav, 'lg:block') && str_contains($secNav, "wire:click=\"setTab('{{ \$tab }}')\"") && str_contains($secNav, 'reveal()'), 'the column is the stylesheet\'s to show, a section is a setTab, the current one scrolled into view');
    $check(! str_contains($secDrawer, 'lg:hidden') && str_contains($secDrawer, '<x-cipi::drawer show="open">') && str_contains((string) file_get_contents($root.'/resources/views/partials/mobile-nav.blade.php'), '<x-cipi::drawer show="mobileNavOpen"'), 'where the column has no room a drawer, the same component as the main menu on phones');
    $check(str_contains($css, '@media (min-width: 1024px) and (hover: hover), (min-width: 1280px) {') && str_contains($css, '.section-nav-column { display: none;') && str_contains($css, '.section-nav-column { display: block; }') && str_contains($css, '.section-nav-toggle { display: none; }'),
        'the column from 1024px next to the rail, from 1280px next to the whole sidebar where nothing hovers; the drawer everywhere else');
    $check(str_contains($css, '@media (min-width: 1024px) and (hover: hover) {') && str_contains($css, '.cipi-gui-shell:has(.section-nav-column) .cipi-gui-sidebar { width: calc(4.125rem + 1px); }')
        && str_contains($css, '.cipi-gui-shell:has(.section-nav-column) .cipi-gui-sidebar:is(:hover, :has(:focus-visible)) .sidebar-inner { width: 18.625rem;')
        && str_contains($css, '.cipi-gui-shell:has(.section-nav-column) .cipi-gui-sidebar:not(:hover, :has(:focus-visible)) :is(.brand-name, .brand-tag, .nav-link > .truncate, .sidebar-footer) { opacity: 0; }'),
        'next to the column the sidebar is a rail of icons; pointed at or reached with the keyboard it opens over the column, names and all');
    $navV = (string) file_get_contents($root.'/resources/views/livewire/nav.blade.php');
    $check(str_contains($navV, '<nav class="flex-1 overflow-y-auto px-3 pb-4">') && ! preg_match('/\.cipi-gui-sidebar nav \{[^}]*\boverflow(-y)?:/', $css) && ! str_contains($css, 'data-tip') && ! str_contains($navV, 'data-tip'),
        'the rail scrolls like the sidebar it is: nothing takes the list\'s scrolling away, and there is no tooltip that would need it to');
    $check(str_contains((string) file_get_contents($root.'/src/Support/Sections.php'), "\$grouped['More'] = \$rest;"), 'a tab in no group is listed under More');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.14.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.14.0]'), 'version 4.14.0+ (changelog 4.14.0)');

    echo "--- 4.14.1: the database engine of a new Laravel Rust app\n";
    $appsC = (string) file_get_contents($root.'/src/Livewire/Apps.php');
    $appsV = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $check(str_contains($appsC, "if (in_array(\$this->appKind, self::COMPILED_KINDS, true) && \$this->hasPostgres()) {\n            return 'pgsql';")
        && substr_count($appsC, '$this->engine = $this->preferredEngine();') === 5 && ! str_contains($appsC, '$this->engine = $this->defaultEngine();'),
        'the form starts a Laravel Rust app from PostgreSQL where the server has it — wherever it picks an engine by itself');
    $check(str_contains($appsC, "in_array(\$this->appKind, self::COMPILED_KINDS, true) !== in_array(\$previous, self::COMPILED_KINDS, true)"), 'the engine a type starts from is set when the form moves to or from Laravel Rust, and a choice within a type stays');
    $check(str_contains($appsV, '<x-cipi::alert type="info" data-create-rust-driver>') && str_contains($appsV, "@elseif(\$rustEngine !== '' && \$rustEngine !== 'pgsql')") && str_contains($appsV, 'the deploy adds <code>database-mysql</code> to the build itself: nothing to change in the repository')
        && ! str_contains($appsV, 'which stops without it') && ! str_contains($appsV, 'must enable the one of the engine below'),
        'an engine that is not PostgreSQL: the form says the deploy adds its driver to the build — a note, no longer a warning about a deploy that stops');
    $check(str_contains($appsV, '<select id="app-db-engine" wire:model.live="engine">') && str_contains($appsV, "\$rustEngine = \$noDb ? '' :"), 'the note follows the engine chosen, and goes with No database');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.14.1', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.14.1]'), 'version 4.14.1+ (changelog 4.14.1)');

    echo "--- 4.14.2: what the Copy and MD buttons of a terminal copy, and the clock of a job\n";
    $termV = (string) file_get_contents($root.'/resources/views/partials/terminal.blade.php');
    $ovV = (string) file_get_contents($root.'/resources/views/partials/job-overlay.blade.php');
    $themeV = (string) file_get_contents($root.'/resources/views/partials/theme-init.blade.php');
    $check(str_contains($termV, '<div class="terminal" data-terminal data-copy="{{ $terminalCopy }}"{!! $terminalKeyAttribute !!}>') && ! str_contains($termV, 'Js::from') && ! str_contains($termV, 'raw:') && ! str_contains($termV, 'md:'),
        'the text a terminal hands to its buttons is an attribute, drawn again with every update — not Alpine state set up once');
    $check(str_contains($termV, 'data-terminal-copy="text" x-data="{ copied: false }"') && str_contains($termV, 'x-on:click="window.cipiCopy(window.cipiTerminalText($el)).then(')
        && str_contains($termV, 'data-terminal-copy="markdown" x-data') && str_contains($termV, 'x-on:click="window.cipiCopy(window.cipiCodeBlock(window.cipiTerminalText($el)))"'),
        'each button asks the terminal it is in when it is pressed, and keeps its own "Copied"');
    $check(str_contains($themeV, "window.cipiTerminalText = function (el) {") && str_contains($themeV, "el.closest('[data-terminal]')") && str_contains($themeV, "terminal.getAttribute('data-copy')")
        && str_contains($themeV, 'window.cipiCodeBlock = function (text) {') && str_contains($themeV, "while (text.indexOf(fence) !== -1) fence += '`';"),
        'the two helpers are with cipiCopy, on every page; a Markdown block has a fence longer than any in the text');
    $check(str_contains($ovV, '<div data-job-live wire:key="job-terminal-live">') && str_contains($ovV, "'terminalKey' => 'job-terminal-output'") && str_contains($ovV, "'terminalKey' => 'job-terminal-result'")
        && str_contains($ovV, '<div class="terminal" wire:key="job-terminal-waiting">') && str_contains($termV, "\$terminalKeyAttribute = is_string(\$terminalKey ?? null) && \$terminalKey !== '' ? ' wire:key=\"'.e(\$terminalKey).'\"' : '';"),
        'the overlay: the wait, the live output, the final output and the result each have a key — one is never patched into the next');
    $check(str_contains($ovV, 'data-job-clock') && str_contains($ovV, "data-end=\"{{ \$activeJobFinishedAt ? (int) \$activeJobFinishedAt : '' }}\"") && str_contains($ovV, 'if (this.$el.dataset.end) clearInterval(this.timer)')
        && str_contains($ovV, 'destroy() { clearInterval(this.timer) }') && str_contains($ovV, '$el.dataset.end ? Number($el.dataset.end) : now') && ! str_contains($ovV, 'end: {{'),
        'the clock of a job reads its end from the page at every tick, and stops with the job or with the overlay');
    // The rule behind both: what the server may draw differently later is not put into x-data, which
    // Livewire 3 reads once. Every x-data that still takes something from the server is listed here
    // with why it may: a new one has to be looked at before it joins the list.
    $allowed = [
        'app-detail.blade.php: x-data="{ open: {{ $banner[' => 'a default the visitor then owns',
        'app-detail.blade.php: x-data="{ reveal: {{ $secret ?' => 'a row keyed by its place and its name',
        'app-detail.blade.php: x-data="{ start: Date.now() - {{ (int) $banner[' => 'the start of a clock, kept from the first render',
        'databases.blade.php: x-data="cipiDumpUpload({' => 'keyed by server and database: its limits are theirs',
        'passkey-list.blade.php: x-data="{ busy: false,' => 'two routes',
        'secret.blade.php: x-data="{ show: {{ $masked ?' => 'the same wherever it is used',
    ];
    $fed = [];
    foreach ($views as $path => $src) {
        if (preg_match_all('/x-data="[^"]*(\{\{|@js\(|Js::from)[^"]*"/', $src, $m)) {
            foreach ($m[0] as $hit) { $fed[] = basename($path).': '.preg_replace('/\s+/', ' ', substr($hit, 0, 70)); }
        }
    }
    $unknown = array_values(array_filter($fed, fn ($hit) => ! array_filter(array_keys($allowed), fn ($prefix) => str_starts_with($hit, $prefix))));
    $check($unknown === [] && count($fed) === count($allowed), 'no other x-data is fed by the server than the '.count($allowed).' looked at ('.implode(' | ', $unknown ?: ['none new']).')');
    // The same family, for inputs: Livewire reads a changed wire:click again, but an input whose
    // wire:model changes in place keeps writing to the property it was bound to first — unless it
    // has a key or an id, and is then drawn new. Every input bound to a name built in the view has
    // one, on itself or on the row it is in.
    $bound = 0; $loose = [];
    foreach ($views as $path => $src) {
        $lines = explode("\n", $src);
        foreach ($lines as $n => $line) {
            if (! preg_match('/wire:model[.a-z0-9]*="[^"]*\{\{[^"]*"/', $line, $m)) { continue; }
            $bound++;
            $static = str_contains($m[0], '{{ N::URGENT }}') || str_contains($m[0], '"{{ $prop }}"');                 // a constant; a fixed list of switches
            $envRow = str_contains($m[0], 'envRows.{{ $index }}.value') && str_contains($src, 'wire:key="env-{{ $index }}-{{ $key }}"');   // the row has the key, twenty lines up
            $near = implode("\n", array_slice($lines, max(0, $n - 10), 11));
            if (! $static && ! $envRow && ! preg_match('/\bid="/', $line) && ! str_contains($near, 'wire:key=')) { $loose[] = basename($path).':'.($n + 1); }
        }
    }
    $check($bound >= 20 && $loose === [], "the {$bound} inputs bound to a name built in the view each have a key or an id (".implode(', ', $loose ?: ['none without']).')');
    echo "--- 4.14.2: the branch of a new app, and a deploy of a branch that is not there\n";
    $appsC2 = (string) file_get_contents($root.'/src/Livewire/Apps.php');
    $appsV2 = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $check(str_contains($appsC2, "public string \$branch = '';") && ! str_contains($appsC2, "\$this->branch ?: 'main'") && substr_count($appsC2, '$this->branchPayload()') === 3
        && str_contains($appsC2, "return \$branch === '' ? [] : ['branch' => \$branch];") && ! str_contains($appsC2, "'branch' => ['required'"),
        'the create form sends a branch only when one was typed: the three kinds of request alike');
    $check(str_contains($appsV2, 'data-create-branch') && str_contains($appsV2, 'Empty: <code>main</code> when the repository has it, otherwise its default branch.') && ! str_contains($appsV2, 'wire:model="branch" placeholder="main"'),
        'the field says what empty means, and no longer suggests main');
    require_once $root.'/src/Services/JobOutputParser.php';
    $jp = new \CipiGui\Services\JobOutputParser;
    // The report: the deploy of an app on "main" whose repository has 0.x alone.
    $h = $jp->deployHints("[localhost] run cd /home/rust/.dep/repo && (/usr/bin/git archive main | tar -x -f - -C /home/rust/releases/1 2>&1)\n[localhost] err fatal: not a valid object name: main\n[localhost] tar: This does not look like a tar archive\n[ERROR] Deploy failed (exit 2)");
    $check(count($h) === 3 && str_starts_with($h[0], 'The repository has no branch “main”. Choose one it has under Overview → Configuration') && $h[2] === 'Nothing was published.', 'a deploy of a branch that is not there: said as that, with where to change it');
    $check(str_starts_with($jp->deployHints("fatal: couldn't find remote ref refs/heads/release")[0], 'The repository has no branch “release”.') && str_starts_with($jp->deployHints('fatal: Remote branch 0.y not found in upstream origin')[0], 'The repository has no branch “0.y”.'), "git's other two wordings");
    $h = $jp->deployHints("git@github.com: Permission denied (publickey).\nfatal: Could not read from remote repository.");
    $check(str_starts_with($h[0], "The Git host refused this app's deploy key") && str_contains($h[0], 'sudo cipi deploy <app> --key') && str_contains($h[1], 'https://'), 'a deploy the Git host refused: the key to add, and the https:// address of a public repository');
    $check(str_starts_with($jp->deployHints('the build failed')[0], 'Verify the app has a Git repository configured') && str_contains($jp->deployHints('[cipi-api] Stopped after 3600s')[0], 'The API closes a job'), 'every other failure keeps its hints');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.14.2', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.14.2]'), 'version 4.14.2+ (changelog 4.14.2)');

    echo "--- 4.14.3: a Laravel Rust app and the driver of its database\n";
    $rustStop = "task rust:driver\n[rusttest]  RuntimeException  in deploy.php on line 143:\n\n  The database of this app is MariaDB (DATABASE_URL in ~/shared/.env) and the binary of this repository would have no\n"
        ."  driver for it: laravel-rust is built with database-postgres, and MariaDB needs database-mysql. Stopped before the build\n\n"
        ."\e[0;31m[ERROR]\e[0m Stopped unexpectedly at deploy.sh:502 in _deploy_run() (exit 255): deploy_log_tee \"\$lf\"\n        Nothing after it ran. Please report it: https://github.com/cipi-sh/cipi/issues\n"
        ."\e[0;31m[ERROR]\e[0m Deploy failed (exit 255)\n";
    $check($jp->extractError($rustStop) === "This build has no driver for the app's database: MariaDB needs the database-mysql feature of laravel-rust.", 'the report: the error of the job is the driver the build lacks — not "Stopped unexpectedly at deploy.sh:502", nor "Deploy failed (exit 255)"');
    $h = $jp->deployHints($rustStop);
    $check(count($h) === 3 && str_contains($h[0], 'An up-to-date Cipi adds it to the build by itself: run sudo cipi self-update on the server') && str_contains($h[1], "the feature in the repository's Cargo.toml, a PostgreSQL database, or no DATABASE_URL") && ! str_contains(implode(' ', $h), 'deploy key'),
        '…with hints of its own: the update that adds the driver, and the ways out where it cannot be added');
    $check($jp->deployHints("task rust:migrate\nerr database connection `postgres` uses an unsupported or disabled driver") === $h, 'a build that went through without the driver (a recipe with no check) gets the same hints');
    $check($jp->extractError("task deploy:update_code\n[ERROR] Stopped unexpectedly at deploy.sh:502 in _deploy_run() (exit 1): deploy_log_tee \"\$lf\"\n        Nothing after it ran.\n[ERROR] Deploy failed (exit 1)") === 'Deploy failed (exit 1)',
        'a failed deploy on a Cipi that reports it as a stop of its own first: the error is the line after');
    $check(str_starts_with($jp->extractError("[ERROR] Stopped unexpectedly at db.sh:3 in db_command() (exit 1): false\n[ERROR] Later"), 'Stopped unexpectedly at db.sh:3')
        && str_starts_with($jp->extractError('[ERROR] Stopped unexpectedly at deploy.sh:502 in _deploy_run() (exit 1): x'), 'Stopped unexpectedly at deploy.sh:502'), 'a stop that is one stays the error: another file, or nothing said after it');
    $check($jp->extractError("[ERROR] First\n[ERROR] Second") === 'First', 'every other output: the first error, as before');
    $check(str_contains($appsV, 'and a deploy adds the one of another engine to the build.</x-cipi::alert>'), 'the note on the beta says it too');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.14.3', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.14.3]'), 'version 4.14.3+ (changelog 4.14.3)');
    echo "--- 4.15.0: filters as menus, Integrations under Connections, tables that fit\n";
    $read = fn (string $path) => (string) file_get_contents($root.'/'.$path);
    $menu = $read('resources/views/components/filter-menu.blade.php');
    $check(str_contains($menu, 'role="listbox"') && str_contains($menu, 'role="option"') && str_contains($menu, 'wire:click="{{ $action }}({{ \Illuminate\Support\Js::from($option[\'value\']) }})"')
        && str_contains($menu, ':aria-expanded="open"') && str_contains($menu, 'x-on:keydown.arrow-down.prevent') && str_contains($menu, 'x-on:keydown.escape.stop'), 'a filter is a menu: a list of options, each one a click on the component, the keyboard through it');
    $check(str_contains($menu, "'searchFrom' => 8") && str_contains($menu, '$searchable = count($options) > $searchFrom;') && str_contains($menu, 'x-model="q"') && str_contains($menu, 'x-show="shows($el)"') && str_contains($menu, 'Nothing by that name.'),
        'more than eight options: a field finds one by its name or its host, in the browser');
    $dbV = $read('resources/views/livewire/databases.blade.php');
    $check(substr_count($appsV, '<x-cipi::filter-menu') === 2 && str_contains($appsV, 'name="Type" :options="$typeOptions"') && substr_count($dbV, '<x-cipi::filter-menu') === 2 && ! str_contains($appsV, 'segmented') && ! str_contains($dbV, 'segmented'),
        'Apps and Databases: Server and Type (Engine) are two menus, no row of pills');
    $concern = $read('src/Livewire/Concerns/InteractsWithCipiServer.php');
    $check(str_contains($concern, "public const APP_TYPES = ['laravel' => 'Laravel', 'laravel-rust' => 'Laravel Rust', 'laravel-go' => 'Laravel Go', 'symfony' => 'Symfony', 'wordpress' => 'WordPress', 'node' => 'Node', 'custom' => 'Custom PHP'];")
        && str_contains($concern, 'return $this->appFramework($app) ?? $this->appKind($app);') && str_contains($read('src/Livewire/Apps.php'), '$this->kindFilter = isset(self::APP_TYPES[$kind]) ? $kind : \'all\';'),
        'six types, each its own: what an app was made as, else what the server runs it as — and appKind() is still what decides what it can do');

    $settingsV = $read('resources/views/livewire/settings.blade.php');
    $integrationsV = $read('resources/views/livewire/integrations.blade.php');
    $check(! str_contains($settingsV, 'cipi-gui.connector-accounts') && str_contains($settingsV, 'data-settings-integrations') && str_contains($integrationsV, "@livewire('cipi-gui.connector-accounts', ['category' => \$category]")
        && str_contains($read('routes/web.php'), "Route::get('/integrations', Integrations::class)->name('cipi-gui.integrations');"), 'the integrations left Settings for a page of their own (admins), whole or a group at a time');
    $navC = $read('src/Livewire/Nav.php');
    // 4.17.0: the sidebar has one entry for both, Connections; Integrations is reached from its section column.
    $check(str_contains($navC, "'cipi-gui.servers', 'servers', 'Connections'") && str_contains($read('src/Support/Icons.php'), "'puzzle' => "), 'the sidebar: Connections, and Integrations has an icon of its own');
    $sectionNav = $read('resources/views/partials/section-nav.blade.php');
    $serversV = $read('resources/views/livewire/servers.blade.php');
    $check(str_contains($sectionNav, '$links ??= [];') && str_contains($sectionNav, 'data-section-link="{{ $tab }}"') && str_contains($serversV, "@include('cipi-gui::partials.section-nav', \$sectionNav)")
        && str_contains($integrationsV, "@include('cipi-gui::partials.section-nav', \$sectionNav)") && str_contains($read('src/Support/ConnectionsNav.php'), "'Integrations' => [self::ALL => 'All integrations'] + \$categories"),
        'Connections and Integrations share a section column: its entries are links, the servers and each group of integrations');
    $infraV = $read('resources/views/livewire/infrastructure.blade.php');
    $check(str_contains($infraV, "@include('cipi-gui::partials.section-nav', \$sectionNav)") && ! str_contains($infraV, 'class="tabs"') && str_contains($infraV, 'action="useAccount" :all="false"')
        && str_contains($read('src/Livewire/Infrastructure.php'), 'public function setTab(string $tab): void'), "an integration's page: its lists in the section column instead of two rows of tabs, its accounts in a menu");

    $css = $read('resources/css/cipi-gui.css');
    $check(str_contains($css, '.table-scroll { container: tbl / inline-size; position: relative; }') && preg_match_all('/@container tbl \(max-width: (\d+\.99)rem\)/', $css, $cq) === 4 && $cq[1] === ['69.99', '57.99', '45.99', '33.99']
        && substr_count($css, '.table-scroll:not(.measured) .at-') === 3 && str_contains($css, ':is(.at-xl, .at-lg, .at-md, .at-sm) { display: none !important; }'),
        'a table answers to the room it has, not to the screen: four widths, the first three until it is measured, the same next to a section column and on a phone');
    $check(str_contains($css, 'table.table-stack > thead { display: none; }') && str_contains($css, 'td[data-label]::before { content: attr(data-label);') && str_contains($css, '.table-scroll > table:is(.table-fit, .table-stack) { min-width: 0; }'),
        'under the narrowest one a .table-stack is a list of blocks, each value with its label; neither kind asks for a width to scroll');
    $bare = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/views', \FilesystemIterator::SKIP_DOTS)) as $f) {
        preg_match_all('/<table\b[^>]*>/', (string) file_get_contents($f->getPathname()), $tm);
        foreach ($tm[0] as $tag) {
            if (! preg_match('/table-(fit|stack)|data-table-scrolls/', $tag)) {
                $bare[] = $f->getFilename();
            }
        }
    }
    $check($bare === [], 'every table fits, stacks, or says it scrolls on purpose ('.implode(', ', $bare ?: ['none bare']).')');
    $menuScript = $read('resources/views/partials/menu-script.blade.php');
    $tableScript = $read('resources/views/partials/table-script.blade.php');
    $check(str_contains($read('resources/views/layouts/app.blade.php'), "@include('cipi-gui::partials.table-script')") && str_contains($tableScript, "const DROPS = ['drop-1', 'drop-2', 'drop-3', 'drop-4'];") && str_contains($tableScript, "scroller.classList.add('is-wide')") && str_contains($tableScript, 'observer.takeRecords();') && str_contains($tableScript, "scroller.classList.add('measured')") && str_contains($tableScript, 'const NARROWEST = 33.99;')
        && str_contains($css, '.table-scroll:is(.drop-1, .drop-2, .drop-3, .drop-4) .at-xl { display: none !important; }') && str_contains($css, '.table-scroll.drop-4 .at-sm { display: none !important; }')
        && str_contains($css, '.table-scroll.is-wide:not(.overflow-y-auto):has(> table:is(.table-fit, .table-stack)) { overflow-x: auto; }'),
        'a table is measured: every column it has room for, the next set dropped until it fits — few narrow columns stay where many wide ones could not — and a scroll in its card only when none is left');
    $appDetailV = $read('resources/views/livewire/app-detail.blade.php');
    $check(str_contains($appDetailV, '<div class="below-xl text-2xs text-subtle whitespace-nowrap mt-1" data-audit-compact><span class="below-lg">') && str_contains($css, 'table.table-stack.stack-all :is(.below-xl, .below-lg, .below-md, .below-sm) { display: none; }')
        && str_contains($appsV, 'data-app-compact') && str_contains($dbV, 'data-db-compact'), 'what a column that left said is said by a cell that stays: the origin and the author of a deploy under its event, the type and the server of an app under its name — and not twice once the row is a block');
    $check(str_contains($read('resources/views/partials/sidebar.blade.php'), 'class="cipi-gui-sidebar hidden lg:flex"') && str_contains($read('resources/views/partials/mobile-nav.blade.php'), 'class="lg:hidden"')
        && str_contains($read('resources/views/livewire/header.blade.php'), 'btn btn-ghost btn-icon lg:hidden'), 'the sidebar is a drawer under 1024px, not 768px: a tablet upright has the whole screen for the page');
    $check(str_contains($css, '.server-card { container: servercard / inline-size; }') && str_contains($css, '@container servercard (min-width: 30rem) { .server-card-metrics { grid-template-columns: repeat(4, minmax(0, 1fr)); } }')
        && str_contains($css, '.filter-bar > .filter-menu > .filter-menu-panel { left: 0; right: 0; top: auto;'), 'a server card of the dashboard has four figures in a row where it is wide enough itself; on a phone the choices of a filter are as wide as the bar');
    $check(str_contains($read('resources/views/layouts/app.blade.php'), "@include('cipi-gui::partials.menu-script')") && str_contains($menuScript, "menu.classList.add('drop-up')") && str_contains($menuScript, "'--menu-shift'")
        && str_contains($css, '.drop-up { top: auto; bottom: calc(100% + 0.375rem); }'), 'a menu stays on the screen: upward from a last row, moved in from a side, as tall as the room there is');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.15.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.15.0]'), 'version 4.15.0+ (changelog 4.15.0)');
    echo "--- 4.16.0: each type of app has its commands, its log, its .env and deploy options; the server's domain, webhooks, previews\n";
    $ad = (string) file_get_contents($root.'/src/Livewire/AppDetail.php');
    $adv = (string) file_get_contents($root.'/resources/views/livewire/app-detail.blade.php');
    $traitC = (string) file_get_contents($root.'/src/Livewire/Concerns/InteractsWithCipiServer.php');
    $client = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $lv = (string) file_get_contents($root.'/src/Livewire/LogViewer.php');
    $lvv = (string) file_get_contents($root.'/resources/views/livewire/log-viewer.blade.php');
    $presetV = (string) file_get_contents($root.'/resources/views/partials/preset-list.blade.php');
    // Commands: a list for each type of app.
    Panel::$store = [];
    $check(array_keys(Presets::RUN_KINDS) === ['laravel', 'wordpress', 'symfony', 'laravel-rust', 'laravel-go', 'node', 'custom'] && Presets::runKind('laravel') === 'run' && Presets::runKind('wordpress') === 'run-wordpress'
        && Presets::runKind('symfony') === 'run-symfony' && Presets::runKind('laravel-rust') === 'run-laravel-rust' && Presets::runKind('unknown') === 'run', 'each type of app has its list of commands; Laravel keeps the one the panel always had');
    $check(str_starts_with(Presets::get('run-wordpress')[0], 'wp ') && count(array_filter(Presets::get('run-wordpress'), fn ($c) => str_starts_with($c, 'wp '))) >= 6
        && str_starts_with(Presets::get('run-symfony')[0], 'php bin/console ') && in_array('npm ci', Presets::get('run-node'), true) && in_array('git status', Presets::get('run-custom'), true),
        'WordPress is offered WP-CLI, Symfony its console, Node npm, a custom app git');
    $outside = [];
    foreach (['run', 'run-wordpress', 'run-symfony', 'run-laravel-rust', 'run-node'] as $k) {
        foreach (Presets::DEFAULTS[$k] as $c) {
            if (preg_match('/^git |(^| )(current|shared|logs|htdocs)(\/| |$)/', $c)) { $outside[] = "{$k}: {$c}"; }
        }
    }
    $check($outside === [], 'what runs in a release names nothing of the home above it, and no git — a release is an archive'.($outside ? ': '.implode('; ', $outside) : ''));
    Presets::add('run-wordpress', 'wp plugin update --all');
    $check(in_array('wp plugin update --all', Presets::get('run-wordpress'), true) && Presets::isCustom('run-wordpress') && ! Presets::isCustom('run') && Presets::get('run') === Presets::DEFAULTS['run']
        && isset(Panel::$store['run_wordpress_presets']) && ! isset(Panel::$store['run_presets']), 'a list is edited on its own: WordPress\'s is stored apart, Laravel\'s is untouched');
    Panel::$store = [];
    $check(Presets::label('run-symfony') === 'Symfony' && Presets::placeholder('run-wordpress') === 'wp plugin update --all' && Presets::isRunKind('run-node') && ! Presets::isRunKind('artisan'), 'a list says whose it is, and its box an example of its own');
    $check(str_contains($ad, "return Presets::runKind(\$this->appType(\$this->app ?? []));") && str_contains($ad, "(\$kind !== Presets::ARTISAN && \$kind !== \$this->runPresetKind())")
        && str_contains($adv, "['kind' => \$runKind, 'presets' => \$runPresets, 'use' => 'useRunPreset'") && str_contains($presetV, 'Presets::placeholder($kind)') && str_contains($presetV, 'each type of app has its own'),
        'the Commands tab shows and edits the list of the app\'s type — no other from that page');
    $check(str_contains($adv, 'data-run-type="{{ $appType }}"') && str_contains($adv, 'WP-CLI (<code>wp</code>)') && str_contains($adv, 'the console (<code>php bin/console</code>)') && str_contains($adv, 'data-run-wpcli'),
        'the tab says what the app\'s commands are, and where WP-CLI comes from');
    $check(str_contains($traitC, "return \$this->appFramework(\$app) ?? \$this->appKind(\$app);") && str_contains($traitC, "return \$this->appType(\$app) !== 'custom';"), 'appType(): the framework where there is one, else laravel, node or custom');
    // Logs.
    $check(str_contains($lv, "'symfony' => ['all', 'symfony', 'nginx', 'php', 'worker', 'deploy']") && str_contains($lv, "'wordpress' => ['all', 'wordpress', 'nginx', 'php', 'deploy']") && str_contains($lv, "'node' => ['all', 'node', 'nginx', 'deploy']")
        && str_contains($lv, "'laravel-rust' => ['all', 'rust', 'nginx', 'worker', 'deploy']") && str_contains($lv, "'custom' => ['all', 'nginx', 'php', 'deploy']"), 'the log tabs of each type of app, its own log first — no Laravel tab on a Symfony app');
    $check(str_contains($lv, "\$own = \$data['app_log'] ?? null;") && str_contains($lv, 'return $this->ownLog ?? (self::OWN_LOG[$this->appType] ?? null);') && str_contains($lvv, 'data-log-own') && str_contains($lvv, '{{ $this->logLabel($type) }}')
        && str_contains($adv, "'appType' => \$appType,"), 'the server says which log is the app\'s own; the tabs are named for people (Workers, PHP-FPM, WordPress)');
    $check(str_contains($lv, "'symfony' => 'No Symfony log for this app yet") && str_contains($lv, 'WP_DEBUG_LOG=/home/') && str_contains($lv, "'node' => 'No Node log for this app yet"), 'no file yet: when Symfony, WordPress and a Node process write theirs');
    $check(! preg_match('/\b(Cipi|API) [0-9]+\.[0-9]+/', $lv.$lvv), 'no Cipi or API version in the log viewer');
    // .env and deploy options.
    $check(str_contains($ad, "if (\$this->appHasEnvFile(\$app) && \$can('env')) {\n            \$tabs['env'] = 'Environment';") && ! str_contains($ad, "if (\$isLaravel && \$can('env'))")
        && str_contains($ad, "if (! \$this->appHasEnvFile(\$this->app ?? [])) {\n            \$this->envUnsupported = true;"), 'Environment: for every app with a .env — WordPress, Symfony, Node and Laravel Rust as well as Laravel');
    $check(str_contains($adv, 'data-env-type="{{ $appType }}"') && str_contains($adv, "@case('wordpress') read by <code>wp-config.php</code> at every request") && str_contains($adv, "@case('symfony') changes apply on the next deploy or <code>cache:clear</code>."),
        '…and it says when a change applies, for each type');
    $check(str_contains($ad, "if (in_array(\$type, ['symfony', 'laravel-rust', 'laravel-go'], true)) {\n            \$payload['migrate'] = \$this->dcMigrate;") && str_contains($ad, "if (in_array(\$type, ['wordpress', 'symfony'], true)) {\n            \$payload['node_build'] = \$this->dcNodeBuild;")
        && str_contains($adv, 'data-dc-migrate') && str_contains($adv, 'data-dc-node-build') && str_contains($adv, "\$dcHasMigrate = in_array(\$appType, ['symfony', 'laravel-rust', 'laravel-go'], true);"),
        'deploy options per type: migrations for Symfony and Laravel Rust, the asset build for WordPress and Symfony — nothing the recipe does not take');
    // The webhook.
    $wh = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesWebhook.php');
    $check(str_contains($wh, "unset(\$data['token']);\n        \$this->webhook = \$data;") && (bool) preg_match('/#\[Locked\]\s+public \?string \$webhookSecret = null;/', $wh) && (bool) preg_match('/#\[Locked\]\s+public \?array \$webhook = null;/', $wh)
        && str_contains($wh, "if (\$this->webhookSecret !== null) {\n            \$this->webhookSecret = null;"), 'the webhook secret is on the page only while somebody asked to see it, and never set by the browser');
    $check(substr_count($wh, "if (! \$this->allowed('edit')) {") === 4 && str_contains($ad, "if ((string) (\$this->app['repository'] ?? '') !== '' && \$this->allowed('edit')) {\n            \$this->loadWebhook();"), 'reading, showing, switching and rotating all need the edit ability on the app');
    $check(str_contains($adv, 'data-webhook-auto') && str_contains($adv, 'Deploy automatically on push') && str_contains($adv, 'wire:click="rotateWebhookSecret"') && str_contains($adv, 'data-webhook-none')
        && str_contains($adv, 'data-webhook-unavailable') && str_contains($adv, 'wire:click="recreateWebhook(false)"'), 'the card: automatic deploys on or off, a new secret, the URL — and what the panel could always do on a server that cannot say more');
    $check(str_contains($wh, "'server' => [") && str_contains($wh, 'nothing to install in the app') && str_contains($wh, 'It comes first wherever it is installed.'), 'who answers a push is said: the app\'s package where it is, Cipi otherwise');
    // A public repository that is not ours.
    $appsC = (string) file_get_contents($root.'/src/Livewire/Apps.php');
    $appsV = (string) file_get_contents($root.'/resources/views/livewire/apps.blade.php');
    $check(str_contains($appsC, "return \$this->publicRepo && trim(\$this->repository) !== '' ? ['public' => true] : [];") && substr_count($appsC, '$this->publicRepoPayload()') === 3 && str_contains($appsV, 'data-create-public-repo')
        && str_contains($appsV, 'pushes cannot deploy this app'), 'create: a public repository that is not yours — said only when ticked, for every type with a repository');
    $check(str_contains($ad, "\$payload['public'] = \$this->editPublic;") && str_contains($adv, 'data-public-repo') && str_contains($adv, "data-deploy-intro=\"{{ \$app['public_repository'] ? 'public' : (\$app['webhook_auto'] ? 'auto' : 'manual') }}\"")
        && str_contains($traitC, "\$app['webhook_auto'] = ! array_key_exists('webhook_auto', \$app) || \$this->appFlagIsTrue(\$app['webhook_auto']);"), 'edit: the same; the Deploy card says whether pushes deploy — a server that does not say means they do');
    // Previews.
    $pv = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesPreviews.php');
    $check(str_contains($ad, "'Deploy' => ['deploy', 'previews', 'yml', 'sbom', 'env', 'authjson'],") && str_contains($ad, "return \$this->appType(\$app) !== 'custom'\n            && (string) (\$app['repository'] ?? '') !== ''\n            && \$this->appPreviewOf(\$app) === null;"),
        'Previews: a section of every app deployed from a repository — not of a custom app, not of a preview');
    $check(substr_count($pv, 'if (! $this->canManagePreviews()) {') === 3 && str_contains($pv, "return Access::canManageServer(\$this->panelUser(), (int) (\$this->serverId ?? 0));")
        && str_contains($pv, "if (! in_array(\$name, array_column(\$this->previews, 'name'), true)) {\n            return;") && (bool) preg_match('/#\[Locked\]\s+public array \$previews = \[\];/', $pv),
        'creating, keeping and deleting a preview is for who manages the server; only a preview the server listed can be deleted');
    $check(str_contains($pv, "'previewBranch' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\\/-]*\$/', 'not_regex:/\\.\\./']") && str_contains($pv, 'That is the branch this app itself deploys')
        && str_contains($pv, "if (\$this->appType(\$this->app ?? []) !== 'laravel') {\n            \$modes['none'] = 'No database';"), 'the form: a branch name, not the app\'s own; "no database" not for a Laravel app');
    $check(str_contains($adv, 'data-previews-no-domain') && str_contains($adv, "'tab' => 'domain'") && str_contains($adv, 'data-preview-refused') && str_contains($adv, '<code>cipi-preview.yml</code>') && str_contains($adv, 'data-preview-of'),
        'the section: where the server\'s domain is set when there is none, a refusal in the server\'s words, cipi-preview.yml, and a preview says whose it is');
    // The server's domain.
    $sdT = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesServerDomain.php');
    $sdV = (string) file_get_contents($root.'/resources/views/partials/server-domain.blade.php');
    $sm = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    require $root.'/src/Services/Access.php';
    require $root.'/src/Services/CipiApiClient.php';
    require $root.'/src/Livewire/Concerns/ManagesServerDomain.php';
    $sdProbe = new class { use \CipiGui\Livewire\Concerns\ManagesServerDomain; };
    $check($sdProbe::serverDomainWildcard(' *.Example.com ') === '*.example.com' && $sdProbe::serverDomainWildcard('cipi.example.com.') === '*.cipi.example.com' && $sdProbe::serverDomainWildcard('*') === null
        && $sdProbe::serverDomainWildcard('*.*.example.com') === null && $sdProbe::serverDomainWildcard('x.com; rm -rf /') === null && $sdProbe::serverDomainWildcard('localhost') === null,
        'the server\'s domain: a wildcard, with or without its "*.", a third level too — what is not a domain never leaves the panel');
    $check(str_contains($sm, "'domain' => 'Domain',") && str_contains($sm, "'General' => ['overview', 'domain', 'metrics', 'health', 'monitor'],") && str_contains($sm, "'domain' => fn () => \$this->loadServerDomain(),")
        && substr_count($sdT, 'if (! $this->serverAllowed(Access::MANAGE, (int) $this->serverId)) {') === 3 && str_contains($sdT, '$this->dispatchJob('), 'Server → Domain: read by who sees the server, changed by who manages it — as a job, followed live');
    $check(str_contains($sdV, 'https://webhooks.{{ $sdExample }}/&lt;app&gt;') && str_contains($sdV, 'without the <code>cipi/agent</code> package') && str_contains($sdV, 'its own webhook comes first') && str_contains($sdV, 'api.{{ $sdExample }}')
        && str_contains($sdV, 'data-server-domain-nocert') && str_contains($sdV, 'data-server-domain-refused'), 'the section says what the domain is for: webhooks without the package, previews, a name for the API — and a missing certificate');
    $check(str_contains($client, "\$this->put('/server/domain', \$payload)") && str_contains($client, "\$this->delete('/server/domain')") && str_contains($client, 'post("/apps/{$app}/webhook/rotate")') && str_contains($client, 'put("/apps/{$app}/webhook/auto", [\'auto\' => $auto])')
        && str_contains($client, 'post("/apps/{$app}/previews", $payload)') && str_contains($client, 'delete("/previews/{$preview}")') && str_contains($client, 'get("/apps/{$name}/run-commands")'), 'the client: the routes of the server\'s domain, the webhook, previews and an app\'s commands');
    // What a person reads: Blade comments are the maintainers'.
    $advText = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $adv);
    $newViews = $sdV.$presetV.$lvv.implode("\n", array_filter(explode("\n", $advText), fn ($l) => str_contains($l, 'webhook') || str_contains($l, 'preview')));
    $check(! preg_match('/\b(Cipi|API) ?(≥|>=)? ?v?[0-9]+\.[0-9]+/u', $newViews) && ! preg_match('/[0-9]+\.[0-9]+\.[0-9]+/', $sdV), 'no Cipi or API version in what the new sections say');
    foreach ([$sdV, $presetV, $lvv] as $v) { $bal = substr_count($v, '@if(') + substr_count($v, '@if (') === substr_count($v, '@endif'); if (! $bal) { break; } }
    $check($bal && substr_count($adv, '@if(') + substr_count($adv, '@if (') === substr_count($adv, '@endif') && substr_count($adv, '@switch(') === substr_count($adv, '@endswitch') && substr_count($adv, '@foreach(') === substr_count($adv, '@endforeach')
        && substr_count($sdV, '@foreach(') === substr_count($sdV, '@endforeach') && substr_count($adv, '@unless(') === substr_count($adv, '@endunless') && substr_count($sdV, '@unless(') === substr_count($sdV, '@endunless'), 'every @if, @switch, @foreach and @unless of the new views is closed');
    $demoApi = (string) file_get_contents($root.'/dev/demo/api/index.php');
    $check(str_contains($demoApi, "\$r('/server/domain(/sync)?')") && str_contains($demoApi, "case \$sub === '/webhook/rotate' && \$method === 'POST':") && str_contains($demoApi, "case 'preview-create':") && str_contains($demoApi, "'app_log' =>"), 'the demo API answers the new routes');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.16.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.16.0]'), 'version 4.16.0+ (changelog 4.16.0)');

    echo "--- 4.17.0: the previews of a branch under their app, and one entry of the sidebar for Connections\n";
    require $root.'/src/Support/AppGroups.php';
    $G = \CipiGui\Support\AppGroups::class;
    $ga = fn (string $name, int $server = 1, ?string $of = null, string $branch = 'main') => ['app' => $name, 'server_id' => $server, 'preview_of' => $of, 'branch' => $branch];
    $list = [$ga('blog'), $ga('shop'), $ga('shopfixcart', 1, 'shop', 'fix/cart'), $ga('shopfeatx', 1, 'shop', 'feature/x'), $ga('shop', 2), $ga('zeta', 1, 'gone', 'wip')];
    $groups = $G::of($list);
    $shape = fn (array $groups) => array_map(fn (array $g) => $g['app']['server_id'].':'.$g['app']['app'].($g['previews'] ? '['.implode(',', array_column($g['previews'], 'app')).']' : ''), $groups);
    $check($shape($groups) === ['1:blog', '1:shop[shopfeatx,shopfixcart]', '2:shop', '1:zeta'],
        'previews go under their app, by branch: apps keep their order, a shop on another server has none, a preview whose app is not in the list is a row of its own');
    $check($G::previewCount($groups) === 2 && count($groups) === 4, 'apps are what is counted: four, and two previews under one of them');
    $rows = $G::rows($groups);
    $check(array_column($rows, 'app') === ['blog', 'shop', 'shopfeatx', 'shopfixcart', 'shop', 'zeta']
        && array_column($rows, 'nested') === [false, false, true, true, false, false]
        && array_column($rows, 'nested_last') === [false, false, false, true, false, false]
        && array_column($rows, 'has_nested') === [false, true, false, false, false, false],
        'the rows of the list: an app, then its previews — marked, the last one too, and the app that has some');
    $check($G::rows($G::of([['app' => 'x', 'server_id' => 1, 'preview_of' => null, 'nested' => true, 'has_nested' => true]]))[0]['nested'] === false, 'what a server answers cannot mark a row');
    $has = fn (string $needle) => fn (array $app) => str_contains($app['app'].' '.($app['preview_of'] !== null ? $app['branch'] : ''), $needle);
    $check($shape($G::matching($groups, $has('blog'))) === ['1:blog']
        && $shape($G::matching($groups, $has('feature/x'))) === ['1:shop[shopfeatx]']
        && $shape($G::matching($groups, $has('shop'))) === ['1:shop[shopfeatx,shopfixcart]', '2:shop']
        && $G::matching($groups, $has('nothing')) === [],
        'a search: an app that matches keeps its previews, a preview that matches is shown under its app, alone');
    $check($shape($G::of([$ga('a', 1, 'b'), $ga('b', 1, 'c'), $ga('c')])) === ['1:a', '1:c[b]'] && $shape($G::of([$ga('a', 1, 'b'), $ga('b', 1, 'a')])) === ['1:a', '1:b'] && $shape($G::of([$ga('a', 1, 'a')])) === ['1:a'] && $G::of([]) === [],
        'one level: the preview of a preview, two apps that name each other and an app that names itself are rows of their own');

    $appsC = $read('src/Livewire/Apps.php');
    $appsV = $read('resources/views/livewire/apps.blade.php');
    $check(str_contains($appsC, '$groups = AppGroups::of($this->apps);') && str_contains($appsC, "'visibleApps' => AppGroups::rows(\$visible),") && str_contains($appsC, "\$counts = ['all' => count(\$scoped)]")
        && str_contains($appsC, "'count' => count(\$groups)]") && str_contains($appsC, "(\$app['preview_of'] ?? null) !== null ? (\$app['branch'] ?? '') : '',"),
        'Apps: the list is groups — counted, narrowed to a server and to a type by the app; a preview is found by its branch too');
    $check(str_contains($appsV, "@class(['row-has-nested' => \$app['has_nested'], 'row-nested' => \$nested, 'row-nested-last' => \$app['nested_last']])") && str_contains($appsV, 'data-app-nested="{{ $app[\'preview_of\'] }}"')
        && str_contains($appsV, '<span class="tree-elbow" aria-hidden="true"></span>') && str_contains($appsV, 'class="row-link row-link-branch"') && str_contains($appsV, "'card-nested' => \$nested"),
        'the list: a preview is a row under its app — called by its branch, on a line from the app — and a card under its app\'s on a phone');
    $check(substr_count($appsV, '@unless($nested)') === 3 && str_contains($appsV, '{{ $visibleCount }} of {{ $scopedCount }} apps') && str_contains($appsV, 'data-apps-previews'),
        'under its app a preview does not say its type and its server again; the count is of apps, with the previews beside it');
    $check(substr_count($appsV, '@if(') + substr_count($appsV, '@if (') === substr_count($appsV, '@endif') && substr_count($appsV, '@unless(') === substr_count($appsV, '@endunless') && substr_count($appsV, '@foreach(') === substr_count($appsV, '@endforeach'),
        'every @if, @unless and @foreach of the list is closed');
    $check(str_contains($css, 'tr:is(.row-has-nested, .row-nested:not(.row-nested-last)) > td { border-bottom-color: transparent; }') && str_contains($css, '.tree-elbow::before {') && str_contains($css, 'a.card.card-nested {'),
        'the stylesheet: an app and its previews are one block, joined by a line');

    $navC = $read('src/Livewire/Nav.php');
    $check(! str_contains($navC, "\$this->link('cipi-gui.integrations'") && str_contains($navC, "\$this->link('cipi-gui.servers', 'servers', 'Connections', ['cipi-gui.servers', 'cipi-gui.integrations']);")
        && str_contains($navC, "'active' => Str::is(\$match ?? \$route, \$this->routeName),"),
        'the sidebar: one entry for what the panel is connected to — Connections, the current one on the Integrations page too');
    $check(str_contains($read('src/Support/ConnectionsNav.php'), "'Connections' => [self::SERVERS => 'Servers'],") && str_contains($read('src/Support/ConnectionsNav.php'), "'Integrations' => [self::ALL => 'All integrations'] + \$categories")
        && str_contains($read('resources/views/livewire/integrations.blade.php'), '<a href="{{ route(\'cipi-gui.servers\') }}">Connections</a>') && str_contains($read('routes/web.php'), "->name('cipi-gui.integrations');"),
        'Integrations keeps its page and its place in the section column of Connections, and says where it is');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $theme, $vm) ? $vm[1] : '0'), '4.17.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.17.0]'), 'version 4.17.0+ (changelog 4.17.0)');
    echo "--- 4.18.0: a certificate of your own for an app, next to the Let's Encrypt one\n";
    require $root.'/src/Livewire/Concerns/ManagesCustomCertificate.php';
    $certHost = new class { use \CipiGui\Livewire\Concerns\ManagesCustomCertificate; };
    $CH = $certHost::class;
    $pemCert = "-----BEGIN CERTIFICATE-----\r\nMIIBleaf\r\n-----END CERTIFICATE-----\r\n";
    $pemChain = "-----BEGIN CERTIFICATE-----\nMIIBintermediate\n-----END CERTIFICATE-----\n";
    $pemKey = "-----BEGIN PRIVATE KEY-----\nMIIEsecret\n-----END PRIVATE KEY-----\n";
    $pemRsa = "-----BEGIN RSA PRIVATE KEY-----\nMIIEold\n-----END RSA PRIVATE KEY-----\n";
    $check($CH::customCertTextError($pemCert, $pemKey) === null && $CH::customCertTextError($pemCert.$pemChain, $pemRsa) === null && $CH::customCertTextError($pemCert, $pemKey, $pemChain) === null && $CH::customCertTextError($pemCert, $pemKey, "  \n") === null,
        'a certificate and its key, a full chain, an RSA key in the old format, the chain apart, an empty chain: nothing to say');
    $field = fn (?array $e): ?string => $e[0] ?? null;
    $check($field($CH::customCertTextError('', $pemKey)) === 'customCertPem' && $field($CH::customCertTextError('MIIBnotpem', $pemKey)) === 'customCertPem' && $field($CH::customCertTextError($pemKey, $pemKey)) === 'customCertPem'
        && str_contains($CH::customCertTextError('MIIBnotpem', $pemKey)[1], '.p12'), 'what is not a PEM certificate is told under the certificate, with what to do with a .p12');
    $check($field($CH::customCertTextError($pemCert.$pemKey, $pemKey)) === 'customCertPem' && str_contains($CH::customCertTextError($pemCert.$pemKey, $pemKey)[1], 'its own field'), 'a key pasted with the certificate is told there');
    $check($field($CH::customCertTextError($pemCert, '')) === 'customCertKey' && $field($CH::customCertTextError($pemCert, 'secret')) === 'customCertKey' && $field($CH::customCertTextError($pemCert, $pemCert)) === 'customCertKey'
        && str_contains($CH::customCertTextError($pemCert, $pemKey.$pemRsa)[1], 'more than one key'), 'no key, what is not a key, a certificate in its place, two keys: told under the key');
    $check(str_contains($CH::customCertTextError($pemCert, "-----BEGIN ENCRYPTED PRIVATE KEY-----\nx\n-----END ENCRYPTED PRIVATE KEY-----\n")[1], 'passphrase')
        && str_contains($CH::customCertTextError($pemCert, "-----BEGIN RSA PRIVATE KEY-----\nProc-Type: 4,ENCRYPTED\nDEK-Info: AES-256-CBC,00\n\nx\n-----END RSA PRIVATE KEY-----\n")[1], 'openssl pkey'), 'a key with a passphrase is refused in both formats, with the command that removes it');
    $check($field($CH::customCertTextError($pemCert, $pemKey, $pemKey)) === 'customCertChain' && $field($CH::customCertTextError($pemCert, $pemKey, 'hello')) === 'customCertChain', 'the chain takes certificates only');
    $check(str_contains($CH::customCertTextError($pemCert.str_repeat('A', $CH::CUSTOM_CERT_MAX_BYTES), $pemKey)[1], 'More than 256 KB'), 'more than the server reads is refused before it is sent');
    $said = implode(' ', array_map(fn ($e) => $e[1] ?? '', [$CH::customCertTextError($pemCert, $pemKey.$pemRsa), $CH::customCertTextError($pemCert.$pemKey, $pemKey), $CH::customCertTextError($pemCert, $pemKey, $pemKey)]));
    $check(! str_contains($said, 'MIIEsecret') && ! str_contains($said, 'MIIEold'), 'a reason never quotes the key');
    $check($CH::customCertExpiry(['days_left' => 200, 'expires_at' => '2027-06-22T12:00:00Z']) === ['text' => 'Expires in 200 days (22 Jun 2027)', 'variant' => 'green']
        && $CH::customCertExpiry(['days_left' => 30, 'expires_at' => '2027-01-03T12:00:00Z'])['variant'] === 'amber' && $CH::customCertExpiry(['days_left' => 1, 'not_after' => 'Dec  5 12:00:00 2026 GMT'])['text'] === 'Expires in 1 day (Dec  5 12:00:00 2026 GMT)',
        'the expiry in words: green while there is time, amber in the last 30 days, the date the server gave');
    $check($CH::customCertExpiry(['days_left' => 0])['variant'] === 'red' && $CH::customCertExpiry(['days_left' => -3]) === ['text' => 'Expired 3 days ago', 'variant' => 'red'] && $CH::customCertExpiry([]) === ['text' => 'Expiry unknown', 'variant' => 'neutral']
        && $CH::customCertExpiry(['days_left' => -1, 'expires_at' => '2026-12-03T00:00:00Z'])['text'] === 'Expired 1 day ago (3 Dec 2026)', 'an expired certificate is red, and a server that does not say when is not guessed');
    $concern = $read('src/Livewire/Concerns/ManagesCustomCertificate.php');
    $detailView = $read('resources/views/livewire/app-detail.blade.php');
    $check(! preg_match('/public\s+(\??string|array)\s+\$customCertKey\b/', $concern) && str_contains($concern, 'public function installCustomCert(string $privateKey = \'\'): void')
        && ! str_contains($detailView, 'wire:model="customCertKey"') && str_contains($detailView, '<textarea id="custom-cert-key" x-ref="key"') && str_contains($detailView, '$wire.installCustomCert($refs.key.value).finally(() => { if ($refs.key) { $refs.key.value = \'\' } })'),
        'the private key is the argument of the one call that installs it — never a property the page keeps — and its field is emptied when the call answers');
    $check(substr_count($concern, "if (! \$this->allowed('edit')) {") >= 5 && str_contains($concern, '#[Locked]' . "\n" . '    public ?array $customCert = null;') && str_contains($concern, '$e->getStatusCode() === 422')
        && str_contains($concern, '$this->customCertError = self::versionless(self::plainCliText($e->getMessage()));'), 'every action asks for the edit ability; what the server said is locked; its refusal is shown in its words, in the form');
    $gclient = $read('src/Services/CipiApiClient.php');
    $check(str_contains($gclient, 'return $this->post("/apps/{$app}/ssl", $replaceCustom ? [\'replace_custom\' => true] : []);') && str_contains($gclient, '$this->get("/apps/{$app}/ssl/custom")')
        && str_contains($gclient, '$this->put("/apps/{$app}/ssl/custom", $payload)') && str_contains($gclient, '$this->delete("/apps/{$app}/ssl/custom")'), 'the API client: the certificate read, installed and removed; replace_custom only when asked');
    $appDetail = $read('src/Livewire/AppDetail.php');
    $check(str_contains($appDetail, 'use ManagesCustomCertificate;') && substr_count($appDetail, "'domains' => [\$this->loadWwwStatus(), \$this->loadCustomCert()],") === 2 && str_contains($appDetail, 'if ($this->customCertServed()) {')
        && str_contains($concern, 'fn (CipiApiClient $api) => $api->installSsl($this->appName, true)'), 'Domains & SSL loads it with the tab and again after a job; "Issue / renew" leaves an app served with its own certificate alone, "Replace" says so to the server');
    $check(str_contains($detailView, 'data-ssl-card="{{ $this->customCertServed() ? \'custom\' : \'letsencrypt\' }}"') && str_contains($detailView, 'wire:click="replaceCustomCertWithLetsEncrypt" data-confirm=') && str_contains($detailView, 'wire:click="removeCustomCert" data-confirm=')
        && str_contains($detailView, 'data-custom-cert-unavailable') && str_contains($detailView, 'data-custom-cert-expiry='), 'the card: what is served, the expiry, the next one, Remove and Replace behind a confirmation, and a server that cannot say');
    $between = substr($detailView, (int) strpos($detailView, 'data-custom-cert='), 9000);
    $check(! preg_match('/Cipi \d+\.\d+|cipi\/api \d|API \d+\.\d+/', $between) && ! preg_match('/\d+\.\d+\.\d+/', $concern), 'no version of Cipi or of its API in what the card says');
    $demo = $read('dev/demo/api/index.php');
    $check(str_contains($demo, "case \$sub === '/ssl/custom' && \$method === 'PUT':") && str_contains($demo, "case \$sub === '/ssl/custom' && \$method === 'DELETE':") && str_contains($demo, 'function customCertView(') && ! str_contains($demo, "\$a['custom_cert']['key']")
        && ! preg_match('/custom_cert\'\]\s*=\s*\[[^\]]*private_key/s', $demo), 'the demo API answers the three routes and the 409, and keeps no key');
    echo "--- 4.18.0: Laravel Go apps\n";
    $appsC18 = $read('src/Livewire/Apps.php'); $appsV18 = $read('resources/views/livewire/apps.blade.php'); $smC18 = $read('src/Livewire/ServerManage.php'); $smV18 = $read('resources/views/livewire/server-manage.blade.php');
    $check(str_contains($appsC18, "public const COMPILED_KINDS = ['rust', 'go'];") && str_contains($appsC18, "\$payload['go_main'] = \$this->goMain;") && str_contains($appsC18, "'not_regex:/\\.\\./'")
        && str_contains($appsC18, "if (\$this->appKind !== 'go') {\n            \$this->goMain = '';"), 'the create form: Laravel Go is a compiled kind like Laravel Rust; its main package is checked, sent only when it is not the root, and does not follow to another type');
    $check(str_contains($appsV18, "'go' => ['Laravel Go', 'Beta — go build on deploy, blue/green, database, worker, scheduler'],") && str_contains($appsV18, 'data-create-go-beta') && str_contains($appsV18, 'data-create-go-driver') && str_contains($appsV18, 'data-create-go-main')
        && str_contains($appsV18, 'wire:model="goMain"') && str_contains($appsV18, 'data-create-rust-beta') && str_contains($appsV18, 'data-create-rust-driver'), 'the view: Laravel Go in the type picker with its own notes and the main package; Laravel Rust keeps its own');
    $check(\CipiGui\Support\Presets::runKind('laravel-go') === 'run-laravel-go' && \CipiGui\Support\Presets::DEFAULTS['run-laravel-go'] === \CipiGui\Support\Presets::DEFAULTS['run-laravel-rust'] && \CipiGui\Support\Presets::LABELS['run-laravel-go'] === 'Laravel Go', 'a Laravel Go app has its list of commands');
    $lv18 = $read('src/Livewire/LogViewer.php');
    $check(str_contains($lv18, "'laravel-go' => ['all', 'go', 'nginx', 'worker', 'deploy'],") && str_contains($lv18, "'laravel-rust' => 'rust', 'laravel-go' => 'go'];"), 'its own log is go, first among its logs');
    $check(str_contains($smC18, "\$this->goStatus = array_key_exists('installed', \$go) ? \$go : null;") && str_contains($smC18, "\$labels = ['install' => 'Install Go', 'update' => 'Update Go'];") && str_contains($smC18, "\$known = array_column((array) (\$this->goStatus['apps'] ?? []), 'app');")
        && substr_count($smC18, 'public function goAction(string $action): void') === 1 && ! str_contains($smC18, "'remove' => 'Remove Go'"), 'Server → Node: Go is read (an answer that says nothing is no card), installed and updated as jobs, a cache removed for an app the page lists — and never removed from here');
    $check(str_contains($smV18, 'data-go-toolchain') && str_contains($smV18, 'data-go-built="{{ $goBuilt ?? \'none\' }}"') && str_contains($smV18, 'wire:click="cleanGo(@js($goApp[\'app\']))" data-confirm=') && str_contains($smV18, "wire:click=\"goAction('update')\" data-confirm=")
        && ! preg_match('/Cipi \d+\.\d+|cipi\/api \d/', substr($smV18, (int) strpos($smV18, 'data-go-toolchain'), 6000)), 'the Go card: the Go each app runs on, Update and Clean behind a confirmation, and no version of Cipi in what it says');
    $gcl18 = $read('src/Services/CipiApiClient.php');
    $check(str_contains($gcl18, "\$this->get('/go')['data']") && str_contains($gcl18, "return \$this->post('/go/'.rawurlencode(\$action));") && str_contains($gcl18, 'return $this->post("/apps/{$app}/go/clean");'), 'the API client: GET /go, POST /go/{install|update}, POST /apps/{app}/go/clean');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm18) ? $vm18[1] : '0'), '4.18.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.18.0]'), 'version 4.18.0+ (changelog 4.18.0)');
    echo "--- 4.18.1: sign-in throttling and a code that is good once (issue #34)\n";
    $at = $read('src/Services/AuthThrottle.php'); $lc = $read('src/Http/Controllers/Auth/LoginController.php'); $tc = $read('src/Http/Controllers/Auth/TwoFactorController.php'); $tf = $read('src/Services/TwoFactorService.php'); $rt = $read('routes/web.php');
    $check(str_contains($lc, 'AuthThrottle::ensureLoginAllowed($request);') && strpos($lc, 'ensureLoginAllowed') < strpos($lc, 'Auth::attempt') && str_contains($lc, 'AuthThrottle::loginFailed($request);') && str_contains($lc, 'AuthThrottle::loginSucceeded($request);'), 'the password: checked before it is tried, counted when wrong, cleared when right');
    $check(str_contains($tc, 'AuthThrottle::ensureTwoFactorAllowed($request, $user);') && strpos($tc, 'ensureTwoFactorAllowed') < strpos($tc, '$twoFactor->verify(') && str_contains($tc, 'AuthThrottle::twoFactorFailed($user);') && str_contains($tc, 'AuthThrottle::twoFactorSucceeded($user);'), 'the 2FA code: checked before it is tried, counted when wrong, cleared when right');
    $check(str_contains($at, "'cipi-gui:2fa:'.\$user->getAuthIdentifier()") && str_contains($at, "'cipi-gui:login:'") && str_contains($at, "'cipi-gui:login-ip:'") && str_contains($at, '->status(429)') && str_contains($at, 'event(new Lockout($request))'), 'the counters: email+address, address alone, and the account for the code; a lockout answers 429');
    $check(str_contains($rt, "middleware('throttle:cipi-gui-invite')->name('cipi-gui.invite')") && str_contains($rt, "middleware('throttle:cipi-gui-invite')->name('cipi-gui.invite.accept')") && str_contains($read('src/CipiGuiServiceProvider.php'), "RateLimiter::for('cipi-gui-invite'"), 'the invite page and its form share a per-address limit');
    $check(str_contains($rt, "middleware('throttle:10,1')->name('cipi-gui.passkeys.login')") && str_contains($rt, "middleware('throttle:10,1')->name('cipi-gui.2fa.passkey')"), 'the passkey routes keep their limits');
    $cfg = $read('config/cipi-gui.php');
    $check(str_contains($cfg, "'throttle' => [") && str_contains($cfg, "'login_attempts' => (int) env('CIPI_GUI_THROTTLE_LOGIN', 5)") && str_contains($cfg, "'two_factor_attempts' => (int) env('CIPI_GUI_THROTTLE_2FA', 5)") && str_contains($cfg, "'lockout_seconds' => (int) env('CIPI_GUI_THROTTLE_LOCKOUT', 300)"), 'the limits are config, with defaults of 5, 5 and five minutes');
    $mig = $read('database/migrations/2026_12_05_000000_add_two_factor_last_step_to_users_table.php');
    $check(str_contains($mig, "Schema::hasColumn('users', 'two_factor_last_step')") && str_contains($mig, 'unsignedBigInteger') && str_contains($mig, 'dropColumn'), 'the migration adds one nullable column, only when it is missing, and can be undone');
    $check(str_contains($tf, 'verifyKeyNewer($secret, $code, $last)') && str_contains($tf, '->update([self::LAST_STEP => $step]) === 1') && str_contains($tf, 'return (bool) $this->google2fa->verifyKey($secret, $code);') && str_contains($tf, 'self::LAST_STEP => null'), 'a code is accepted if newer than the last, moved forward atomically, the old check stays without the column, and turning 2FA off forgets the step');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm181) ? $vm181[1] : '0'), '4.18.1', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.18.1]'), 'version 4.18.1+ (changelog 4.18.1)');
    echo "--- 4.19.0: shared directories, the deploy switch, Health, Clone app, the commit of the last deploy\n";
    $ad19 = $read('src/Livewire/AppDetail.php'); $adV19 = $read('resources/views/livewire/app-detail.blade.php'); $st19 = $read('resources/views/partials/app-status.blade.php');
    $cl19 = $read('src/Livewire/Concerns/ManagesClone.php'); $as19 = $read('src/Livewire/Concerns/ManagesAppStatus.php'); $isrv19 = $read('src/Livewire/Concerns/InteractsWithCipiServer.php');
    $api19 = $read('src/Services/CipiApiClient.php'); $apps19 = $read('src/Livewire/Apps.php'); $appsV19 = $read('resources/views/livewire/apps.blade.php');
    $check(str_contains($api19, 'return $this->post("/apps/{$name}/clone", $payload);') && str_contains($api19, '$this->get("/apps/{$name}/status")[\'data\']'), 'the API client: POST /apps/{app}/clone, GET /apps/{app}/status');
    $check(str_contains($isrv19, "\$app['shared_dirs_known'] = is_array(\$shared);") && str_contains($isrv19, "\$app['switch'] = in_array(\$switch, ['bluegreen', 'recreate'], true) ? \$switch : null;"),
        'an app says its shared directories and its switch; a server that does not say them leaves both unknown — the page then does not offer them');
    $check(str_contains($ad19, "return \$this->appType(\$app) !== 'custom' && (\$app['shared_dirs_known'] ?? false) === true;") && str_contains($ad19, "&& (\$app['switch'] ?? null) !== null;")
        && str_contains($ad19, "\$payload['shared_dirs'] = \$dirs;") && str_contains($ad19, "\$payload['switch'] = \$this->editSwitch;") && str_contains($ad19, "if (\$dirs !== \$this->app['shared_dirs']) {"),
        'Configuration: the shared directories (not for a custom app) and the switch (an app with a server of its own) are sent only when they change');
    $check(str_contains($adV19, 'data-edit-shared-dirs') && str_contains($adV19, 'data-edit-switch') && str_contains($adV19, 'data-shared-dirs') && str_contains($adV19, '<option value="recreate">Stop, then start'),
        'the form and the details card show them');
    $check(str_contains($ad19, "'General' => ['overview', 'health', 'metrics', 'logs'],") && str_contains($ad19, "\$tabs['health'] = 'Health';") && str_contains($ad19, "'health' => \$this->loadAppStatus(),")
        && str_contains($adV19, "@include('cipi-gui::partials.app-status')"), 'Health is a section of every app, read when it opens');
    $check(str_contains($as19, '$this->client()->appStatus($this->appName)') && str_contains($as19, "in_array(\$e->getStatusCode(), [404, 405, 501, 503], true) => 'The health of an app needs an up-to-date Cipi on this server")
        && str_contains($st19, 'data-status-checks') && str_contains($st19, 'data-status-scheduler') && str_contains($st19, 'data-status-processes') && str_contains($st19, 'data-status-databases') && str_contains($st19, 'data-status-valkey')
        && str_contains($st19, 'wire:click="loadAppStatus"'), 'Health: checks first, then the scheduler, the processes, the databases and the Valkey; an older server is told to update');
    $check(str_contains($cl19, "in_array(\$this->appType(\$app), ['laravel', 'custom'], true)") && str_contains($cl19, '$this->appPreviewOf($app) === null') && str_contains($cl19, 'Access::canManageServer($this->panelUser()')
        && str_contains($cl19, "'branch' => \$isCustom ? '' : \$this->cloneBranch,") && str_contains($cl19, "\$payload['with_db'] = \$this->cloneWithDb;") && str_contains($cl19, "if (\$this->cloneDomain === strtolower((string) (\$this->app['domain'] ?? ''))) {"),
        'Clone app: a Laravel or a custom app, not a preview, for who manages the server; no branch for a custom app; not on its own domain');
    $check(str_contains($adV19, 'wire:click="openClone"') && str_contains($adV19, '@if($showCloneModal)') && str_contains($adV19, 'wire:submit="cloneApp"') && str_contains($adV19, 'wire:model="cloneWithDb"'), 'the Actions menu opens it; the dialog takes the domain, the name, the environment, the branch and the data');
    $check(str_contains($apps19, "'subject' => is_string(\$run['subject'] ?? null) && trim(\$run['subject']) !== '' ? mb_substr(trim(\$run['subject']), 0, 200) : null,") && str_contains($apps19, "preg_match('/^[0-9a-f]{7,40}\$/', \$run['commit'])")
        && str_contains($appsV19, 'data-last-deploy-subject'), 'Apps: the last deploy says the title of the commit that went live, the whole line in its tooltip');
    $check(str_contains($apps19, 'protected function sharedSwitchPayload(): ?array') && substr_count($apps19, '$extra = $this->sharedSwitchPayload()') === 2 && str_contains($apps19, "if (\$this->createHasOwnServer() && \$this->createSwitch === 'recreate') {")
        && str_contains($appsV19, 'data-create-shared-dirs') && str_contains($appsV19, 'data-create-switch'), 'the create form: shared directories for every type but custom, the switch for an app with a server of its own — sent only when set');
    $new19 = $st19.$cl19.$as19.substr($adV19, (int) strpos($adV19, '@if($showCloneModal)'), 5000);
    $check(! preg_match('/Cipi \d+\.\d+|cipi\/api \d|API \d\.\d+/', $new19), 'no version of Cipi in what the new parts say');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm19) ? $vm19[1] : '0'), '4.19.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.19.0]'), 'version 4.19.0+ (changelog 4.19.0)');
    echo "--- 4.21.0: PHP functions disabled for one app\n";
    $ad21 = $read('src/Livewire/AppDetail.php');
    $cl21 = $read('src/Services/CipiApiClient.php');
    $v21 = $read('resources/views/livewire/app-detail.blade.php');
    $card21 = substr($v21, (int) strpos($v21, 'data-disable-functions'), 4000);
    $check(str_contains($cl21, 'return $this->get("/apps/{$name}/disable-functions")[\'data\'] ?? [];') && str_contains($cl21, 'return $this->post("/apps/{$name}/disable-functions", [\'functions\' => array_values($functions)]);')
        && ! preg_match('/(delete|put)\("\/apps\/\{\$name\}\/disable-functions/', $cl21), 'the client reads and adds; nothing takes a function off');
    $check(str_contains($ad21, "'access' => [\$this->loadBasicAuth(), \$this->loadDisableFunctions()],") && str_contains($ad21, "'access' => \$this->loadDisableFunctions(),"), 'the Access tab loads the list, and reads it again when the job ends');
    $check(str_contains($ad21, "if (! \$this->allowed('edit')) {") && str_contains($ad21, "preg_match('/^[a-z_][a-z0-9_]{0,63}\$/', \$name)") && str_contains($ad21, "\$this->startJob('Disable PHP functions'"), 'adding needs edit, takes function names alone, and is a job');
    $check(str_contains($card21, "@if(\$can['edit'] ?? false)") && str_contains($card21, 'wire:submit="addDisableFunctions"') && str_contains($card21, 'wire:click="addDisableFunctions(true)"') && str_contains($card21, 'sudo cipi ini disable remove'), 'the card: a form for who edits, the webhook pools\' list in one click, and where a function is enabled again');
    $check(str_contains($card21, 'data-confirm="Disable these functions') && str_contains($card21, 'proc_open is what Symfony Process'), 'both buttons ask first, and say what proc_open runs');
    $check(! preg_match('/Cipi \d+\.\d+|cipi\/api \d|API \d\.\d+/', $card21), 'no version of Cipi in what the card says');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm21) ? $vm21[1] : '0'), '4.21.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.21.0]'), 'version 4.21.0+ (changelog 4.21.0)');
    echo "--- 4.22.0: the SBOM of an app, the audit trail of the API, who is signed in\n";
    $ad22 = $read('src/Livewire/AppDetail.php');
    $cl22 = $read('src/Services/CipiApiClient.php');
    $sb22 = $read('src/Livewire/Concerns/ManagesSbom.php');
    $at22 = $read('src/Livewire/Concerns/ManagesAuditTrail.php');
    $sm22 = $read('src/Livewire/ServerManage.php');
    $sbv22 = (string) file_get_contents($root.'/resources/views/partials/app-sbom.blade.php');
    $smv22 = $read('resources/views/livewire/server-manage.blade.php');
    $check(str_contains($cl22, "\$actor = self::actor();") && str_contains($cl22, "\$request->withHeaders(['X-Cipi-Actor' => \$actor])") && str_contains($cl22, "preg_replace('/[\\x00-\\x1F\\x7F]/', '', \$email)") && str_contains($cl22, 'mb_substr($email, 0, 190)'),
        'every call says who is signed in (X-Cipi-Actor): one line, at most 190 characters, nothing outside a request');
    $check(str_contains($cl22, '$this->get("/apps/{$name}/sbom", array_filter([\'format\' => $format') && str_contains($cl22, "return \$this->get('/audit-log', array_filter(\$filters") && str_contains($cl22, "\$this->get('/audit-log/verify', [], 120)['data']")
        && ! preg_match('/(post|put|delete)\(\'\/audit-log/', $cl22), 'the client reads the SBOM and the trail; nothing writes or deletes a record');
    $check(str_contains($ad22, "\$tabs['sbom'] = 'SBOM';") && str_contains($ad22, "'sbom' => \$this->loadSbom(),") && substr_count($ad22, "'sbom' => \$this->loadSbom(),") === 2 && str_contains($ad22, 'use ManagesSbom;'),
        'App → SBOM: a section of its own (who may view the app), read when opened and again after a deploy');
    $check(str_contains($sb22, "in_array(\$format, ['cyclonedx', 'spdx'], true) || ! \$this->allowed('view')") && str_contains($sb22, 'response()->streamDownload(') && str_contains($sb22, "'.cdx.json'") && str_contains($sb22, "'.spdx.json'"),
        'the document handed over as a file: CycloneDX or SPDX, to who may view the app');
    $check(str_contains($sbv22, 'wire:model.live="sbomDev"') && str_contains($sbv22, "wire:click=\"downloadSbom('cyclonedx')\"") && str_contains($sbv22, "wire:click=\"downloadSbom('spdx')\"") && str_contains($sbv22, 'sudo cipi app sbom') && ! preg_match('/Cipi \d+\.\d+|cipi\/api \d|API \d\.\d+/', $sbv22),
        'the section: development dependencies, the two downloads, the command for the server — and no version of Cipi');
    // Server → Certificates (Cipi 5.33.0): the CAs of a private network.
    $smC = (string) file_get_contents($root.'/src/Livewire/ServerManage.php');
    $tcC = (string) file_get_contents($root.'/src/Livewire/Concerns/ManagesCertificateAuthorities.php');
    $vC = (string) file_get_contents($root.'/resources/views/partials/server-certificates.blade.php');
    $apiC = (string) file_get_contents($root.'/src/Services/CipiApiClient.php');
    $check(str_contains($smC, "'certificates' => 'Certificates',") && str_contains($smC, "'certificates' => fn () => \$this->loadCertificateAuthorities(),") && str_contains($smC, 'use ManagesCertificateAuthorities;'),
        'Server → Certificates, under Security, read when opened');
    $check(str_contains($apiC, "\$this->get('/ssl/trust')") && str_contains($apiC, "\$this->post('/ssl/trust', \$payload)") && str_contains($apiC, "\$this->delete('/ssl/trust/'.rawurlencode(\$name))")
        && str_contains($apiC, "\$this->put('/ssl/acme', \$payload)") && str_contains($apiC, "\$this->delete('/ssl/acme')"), 'the client: /ssl/trust and /ssl/acme');
    require_once $root.'/src/Livewire/Concerns/ManagesCertificateAuthorities.php';
    $mgr = new class { use \CipiGui\Livewire\Concerns\ManagesCertificateAuthorities; };
    $pem = "-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----\n";
    $check($mgr::caPemError($pem) === null && str_contains((string) $mgr::caPemError($pem.$pem), '2 certificates')
        && str_contains((string) $mgr::caPemError($pem."-----BEGIN PRIVATE KEY-----\nx\n-----END PRIVATE KEY-----\n"), 'private key') && str_contains((string) $mgr::caPemError('hello'), 'PEM'),
        'a pasted CA: one certificate, never a key — told before anything is sent');
    $check(str_contains($tcC, "\$this->acmeEabHmac = '';") && ! str_contains($vC, 'acmeCa[\'eab_hmac\']') && str_contains($vC, 'type="password" wire:model="acmeEabHmac"') && str_contains($vC, 'autocomplete="new-password"'),
        'the HMAC key: typed in a password field, emptied after a save, never read back');
    $check(str_contains($vC, 'data-confirm="Stop trusting') && str_contains($vC, 'data-confirm="Ask new certificates of Let') && str_contains($vC, "@if(\$canManage)") && ! preg_match('/Cipi \d+\.\d+|cipi\/api \d|API \d\.\d+/', $vC),
        'the section: removing asks first, changes need Manage, and no version of Cipi');
    $check(str_contains($sm22, "'audit' => 'Audit trail',") && str_contains($sm22, "'Security' => ['ssh', 'firewall', 'certificates', 'zt', 'ip', 'audit'],") && str_contains($sm22, "'audit' => fn () => \$this->loadAuditTrail(),") && str_contains($sm22, 'use ManagesAuditTrail;'),
        'Server → Audit trail, under Security');
    $check(str_contains($at22, "'per_page' => 50,") && str_contains($at22, "'auditApp' => ['nullable', 'regex:/^([a-z][a-z0-9]{2,31})?\$/']") && str_contains($at22, 'public function verifyAuditTrail(): void') && ! str_contains($at22, 'delete'),
        'the trail: filtered, paged, its chain verified — read-only');
    $check(str_contains($smv22, 'wire:click="verifyAuditTrail"') && str_contains($smv22, 'data-audit-chain=') && str_contains($smv22, '/var/log/cipi/audit.log') && str_contains($smv22, "(ability <code>audit-view</code>"),
        'the view: the chain, root\'s copy on the server, and the ability a token needs');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm22) ? $vm22[1] : '0'), '4.22.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.22.0]'), 'version 4.22.0+ (changelog 4.22.0)');
    echo "--- 4.23.0: the audit trail — changes made over SSH, where the person is, a row of filters that lines up\n";
    $cl23 = $read('src/Services/CipiApiClient.php');
    $at23 = $read('src/Livewire/Concerns/ManagesAuditTrail.php');
    $smv23 = $read('resources/views/livewire/server-manage.blade.php');
    $form23 = (string) (preg_match('/<form wire:submit="filterAuditTrail".*?<\/form>/s', $smv23, $fm23) ? $fm23[0] : '');
    $check(str_contains($cl23, "\$request->withHeaders(['X-Cipi-Actor-Ip' => \$ip])") && str_contains($cl23, 'if (app()->runningInConsole()) {') && str_contains($cl23, 'filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null')
        && strpos($cl23, "'X-Cipi-Actor-Ip'") > strpos($cl23, "\$actor = self::actor();"),
        'with who is signed in, where the browser is (X-Cipi-Actor-Ip): one IP address, never from a job or a command');
    $check(str_contains($at23, "'source' => \$this->auditSource,") && str_contains($at23, "'include_audit_reads' => \$this->auditShowReads ? 1 : 0,") && str_contains($at23, "public bool \$auditShowReads = false;")
        && str_contains($at23, "'auditSource' => 'required|in:all,api,server',") && str_contains($at23, 'in:api.request,api.read,mcp.call,auth.denied,cli.action'),
        'the list asks for both sources by default, and leaves out who opened this page unless asked');
    $check($form23 !== '' && str_contains($form23, '<button type="submit" class="btn btn-primary field-action">Show</button>') && str_contains($form23, '<label class="check field-action"><input type="checkbox" wire:model="auditShowReads">')
        && substr_count($form23, '<label for="audit-') === 4 && ! str_contains($form23, 'btn-sm') && ! str_contains($form23, 'items-end'),
        'the row of filters: a label over each field, Show on the line of the inputs (field-action)');
    $check(str_contains($form23, '<option value="server">the server (sudo cipi)</option>') && str_contains($form23, '<option value="cli.action">changes on the server</option>'), 'filters: where (everywhere, the panel, the server) and the server\'s changes');
    $check(str_contains($smv23, "\$isServer = (\$r['source'] ?? 'api') === 'server';") && str_contains($smv23, 'data-audit-source=') && str_contains($smv23, "\$this->auditOriginBadge(\$r['origin'] ?? null)")
        && str_contains($smv23, "key {{ \$r['key'] }}") && str_contains($smv23, "{{ \$r['command'] }}"),
        'a change made on the server: who logged in, the SSH key, the address, what and the command');
    $check(str_contains($smv23, "@elseif(\$actorIp !== '' && \$actorIp !== \$seenIp)") && str_contains($smv23, 'via {{ $seenIp }}'), 'a panel record: the browser\'s address, via the address the API saw');
    $check(str_contains($smv23, "\$chains[] = ['The server', \$auditChain['server'], 'sudo cipi audit verify'];") && str_contains($smv23, "@elseif(\$chain === 'unavailable')"), 'Verify: both chains, the server\'s when the API has it');
    $aud23 = ($ai23 = strrpos($smv23, "@elseif(\$activeTab === 'audit')")) !== false ? substr($smv23, $ai23, (int) strpos($smv23, "@elseif(\$activeTab === 'ip')", $ai23) - $ai23) : '';
    $check($aud23 !== '' && str_contains($aud23, 'data-audit-server-missing') && str_contains($aud23, 'sudo cipi self-update && sudo cipi api update') && ! preg_match('/\b(Cipi|API) [0-9]+\.[0-9]+/', $aud23),
        'an older server says why the SSH changes are missing, and what to run — naming no version');
    $check(str_contains($at23, "'ssh' => ['SSH', 'badge-amber'],") && str_contains($at23, "'cli.action' => ['on the server', 'badge-accent'],"), 'badges: SSH, cron, timer, the panel; a change on the server');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm23) ? $vm23[1] : '0'), '4.23.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.23.0]'), 'version 4.23.0+ (changelog 4.23.0)');
    echo "--- 4.23.0: AWS — mail through SES and files on S3 for an app, from the panel\n";
    require_once $root.'/src/Support/AwsData.php';
    require_once $root.'/src/Livewire/Concerns/ManagesAppAws.php';
    $aws = new class { use \CipiGui\Livewire\Concerns\ManagesAppAws; };
    $A = $aws::class;
    $check($A::awsDomainOk('example.com') && $A::awsDomainOk('mail.example.co.uk') && ! $A::awsDomainOk('example') && ! $A::awsDomainOk("example.com';id") && ! $A::awsDomainOk('-x.com') && ! $A::awsDomainOk('Example.com'),
        'the domain: a domain name, lower case (the form lower-cases it first)');
    $check($A::awsPrefixes('avatars/, media/public/ avatars/') === ['avatars/', 'media/public/'] && $A::awsPrefixes('') === [] && $A::awsPrefixes('none') === [],
        'public prefixes: split on commas and spaces, once each, in order; nothing or none: private');
    $check(is_string($A::awsPrefixes('avatars')) && is_string($A::awsPrefixes('/abs/')) && is_string($A::awsPrefixes('a/../b/')) && is_string($A::awsPrefixes('a//b/')) && is_string($A::awsPrefixes('Media/'))
        && $A::awsPrefixes(implode(',', array_map(fn ($c) => $c.'/', range('a', 'k')))) === 'At most 10 public prefixes.', 'a prefix that is not one is said, and at most 10, as the server takes them');
    $cl23a = $read('src/Services/CipiApiClient.php');
    $awsCalls = (string) (preg_match('/\/\/ ── AWS: SES and S3.*?public function appAwsRotateKey.*?\n    \}/s', $cl23a, $acm) ? $acm[0] : '');
    $check($awsCalls !== '' && str_contains($awsCalls, "\$this->get('/aws')") && str_contains($awsCalls, "\$this->get('/aws/policy')") && str_contains($awsCalls, "\$this->post('/aws/install')")
        && str_contains($awsCalls, '$this->delete("/apps/{$name}/aws/mail")') && str_contains($awsCalls, '$this->delete("/apps/{$name}/aws/storage")') && str_contains($awsCalls, '$this->post("/apps/{$name}/aws/storage/sync"')
        && substr_count($awsCalls, '$this->delete(') === 2 && ! preg_match('/destroy|uninstall/i', preg_replace('/^\s*\/\/.*$/m', '', $awsCalls)),
        'the client: the server, the policies, the set-up, an app\'s state and checks, mail and files on and off, the copy, the key — the only DELETEs turn things off; nothing destroys');
    $sm23a = $read('src/Livewire/ServerManage.php');
    $sa23 = $read('src/Livewire/Concerns/ManagesServerAws.php');
    $check(str_contains($sm23a, "'aws' => 'AWS',") && str_contains($sm23a, "'Stack' => ['php', 'node', 'engines', 'services', 'search', 'packages', 'aws'") && str_contains($sm23a, "'aws' => fn () => \$this->loadAws(),") && str_contains($sm23a, 'use ManagesServerAws;'),
        'Server → AWS, under Stack');
    $check(str_contains($sa23, "if (! \$this->serverAllowed(Access::MANAGE, (int) \$this->serverId)) {") && str_contains($sa23, "\$this->startJob('Set up AWS'") && ! str_contains($sa23, 'uninstall()'),
        'setting AWS up needs Manage on the server and is a job; nothing removes it');
    $ad23a = $read('src/Livewire/AppDetail.php');
    $aa23 = $read('src/Livewire/Concerns/ManagesAppAws.php');
    $check(str_contains($ad23a, "\$tabs['aws'] = 'AWS';") && str_contains($ad23a, "in_array(\$this->appType(\$app), ['laravel', 'symfony', 'wordpress', 'custom'], true)") && str_contains($ad23a, "'Services' => ['aws'")
        && substr_count($ad23a, "'aws' => \$this->loadAppAws(),") === 2 && str_contains($ad23a, 'use ManagesAppAws;'),
        'App → AWS: for Laravel, Symfony, WordPress (and a custom app, which the server tells), read when opened and again when a job ends');
    $actions = ['awsMailOn', 'awsMailOff', 'awsStorageOn', 'awsStorageOff', 'awsSync', 'awsRotateKey'];
    $guarded = true;
    foreach ($actions as $act) {
        $body = (string) (preg_match('/public function '.$act.'\(\): void\s*\{(.*?)\n    \}/s', $aa23, $bm) ? $bm[1] : '');
        $guarded = $guarded && str_contains($body, "if (! \$this->allowed('edit')) {") && str_contains($body, '$this->startJob(');
    }
    $check($guarded && ! preg_match('/function \w*(destroy|delete|remove|uninstall)\w*\(/i', $aa23), 'every change needs edit on the app and is a job; nothing deletes an identity or a bucket');
    $av23 = (string) file_get_contents($root.'/resources/views/partials/app-aws.blade.php');
    $sv23 = (string) file_get_contents($root.'/resources/views/partials/server-aws.blade.php');
    $buttons = 0; $confirmed = 0;
    foreach ([$av23, $sv23] as $v) {
        preg_match_all('/<button[^>]*wire:click="(aws\w+|installAws)"[^>]*>|<button type="submit"[^>]*>/', $v, $bm23);
        foreach ($bm23[0] as $b) { $buttons++; $confirmed += str_contains($b, 'data-confirm=') ? 1 : 0; }
    }
    $check($buttons >= 7 && $buttons === $confirmed, "every button that changes something asks first ({$confirmed} of {$buttons})");
    $check(str_contains($av23, "@if(\$aaEdit)") && str_contains($av23, 'wire:submit="awsMailOn"') && str_contains($av23, 'wire:submit="awsStorageOn"') && str_contains($av23, 'wire:submit="awsSync"') && str_contains($av23, 'wire:click="checkAppAws"')
        && str_contains($av23, 'data-app-aws-dkim') && str_contains($av23, 'data-app-aws-sandbox') && str_contains($av23, "route('cipi-gui.server-manage', ['serverId' => \$serverId, 'tab' => 'aws'])"),
        'the section: forms for who edits, the DKIM records, the sandbox, the checks, and the way to Server → AWS when it is not set up');
    $check(str_contains($av23, 'sudo cipi aws mail {{ $appName }} destroy') && str_contains($sv23, 'sudo cipi aws uninstall') && ! preg_match('/wire:click="[^"]*(destroy|uninstall)/i', $av23.$sv23),
        'deleting is said as the command for the server, never a button');
    $check(! preg_match('/\b(Cipi|API|cipi\/api) v?[0-9]+\.[0-9]+/', $av23.$sv23.preg_replace('/^\s*(\*|\/\/).*$/m', '', $aa23.$sa23)), 'no version of Cipi or of its API in what the panel says');
    $check(str_contains($sv23, 'wire:click="loadAwsPolicy"') && str_contains($sv23, '<x-cipi::copy :value="$this->awsPolicyJson($pDoc)"') && str_contains($sv23, "@if(\$canManage)") && str_contains($sv23, 'data-aws-guard='),
        'Server → AWS: the two policies to copy, the set-up for who manages the server, who may use the role');

    echo "--- 4.24.0: Lambda — a Laravel app on AWS Lambda too (offload, primary), from the panel\n";
    require_once $root.'/src/Livewire/Concerns/ManagesAppServerless.php';
    require_once $root.'/src/Livewire/Concerns/ManagesServerServerless.php';
    $slsT = new class {
        use \CipiGui\Livewire\Concerns\ManagesAppServerless;
        public string $appName = 'shop';
        public array $abilities = ['view', 'edit', 'deploy', 'logs'];
        public array $jobs = [];
        public array $errs = [];
        protected function allowed(string $a): bool { return in_array($a, $this->abilities, true); }
        protected function startJob(string $label, callable $request): bool { $this->jobs[] = [$label, (new \ReflectionFunction(\Closure::fromCallable($request)))->getClosureUsedVariables()]; return true; }
        protected function resetErrorBag($f = null): void { $this->errs = []; }
        protected function addError(string $f, string $m): void { $this->errs[$f] = $m; }
    };
    $S = $slsT::class;
    $check($S::slsPrefixOk('/pdf/') && $S::slsPrefixOk('/api/reports/') && $S::slsPrefixOk('/v1.2/x_y~z/') && ! $S::slsPrefixOk('/') && ! $S::slsPrefixOk('/pdf') && ! $S::slsPrefixOk('pdf/')
        && ! $S::slsPrefixOk('/a/../b/') && ! $S::slsPrefixOk('/a//b/') && ! $S::slsPrefixOk('/a%2f/') && ! $S::slsPrefixOk("/a';id/") && ! $S::slsPrefixOk('/a b/') && ! $S::slsPrefixOk('/a;b/'),
        'a Lambda route: starts and ends with /, not / alone, no .., //, % or quote — what the server takes');
    $check($S::slsPrefixes('/pdf/, /exports/ /pdf/', 10) === ['/pdf/', '/exports/'] && $S::slsPrefixes('', 10) === [] && is_string($S::slsPrefixes('/a/,/b/,/c/,/d/,/e/', 4)) && is_string($S::slsPrefixes('/pdf', 10)),
        'prefixes: split on commas and spaces, once each, in order; at most the limit');
    $off = $S::slsSettings('offload', '/pdf/, /exports/', '1024', '30', '10', 'build', '/x/', 'origin.example.com');
    $check($off === ['mode' => 'offload', 'memory' => 1024, 'timeout' => 30, 'concurrency' => 10, 'routes' => ['/pdf/', '/exports/']],
        'offload: the routes and the sizes — what is for primary is not sent');
    $pri = $S::slsSettings('primary', '/pdf/', '2048', '28', '20', 'build, favicon.ico', '/exports/', 'Origin.Example.com');
    $check($pri === ['mode' => 'primary', 'memory' => 2048, 'timeout' => 28, 'concurrency' => 20, 'assets' => ['build', 'favicon.ico'], 'routes_vps' => ['/exports/'], 'origin' => 'origin.example.com'],
        'primary: assets, the prefixes kept on the server, the origin (lower case) — no routes');
    $priEmpty = $S::slsSettings('primary', '', '1024', '28', '10', '', '', '');
    $check(($priEmpty['routes_vps'] ?? null) === [] && ! array_key_exists('assets', $priEmpty) && ! array_key_exists('origin', $priEmpty),
        'primary: the prefixes kept on the server always sent — emptied means none; assets and origin left out keep what the server finds');
    $e1 = $S::slsSettings('primary', '', '1024', '30', '10', '', '', '');
    $e2 = $S::slsSettings('offload', '', '64', '901', '0', '', '', '');
    $e3 = $S::slsSettings('primary', '', '1024', '28', '10', '../etc', '/.well-known/x/', 'not a host');
    $check(isset($e1['errors']['slsTimeout']) && str_contains($e1['errors']['slsTimeout'], '28')
        && isset($e2['errors']['slsRoutes'], $e2['errors']['slsMemory'], $e2['errors']['slsTimeout'], $e2['errors']['slsConcurrency'])
        && isset($e3['errors']['slsAssets'], $e3['errors']['slsRoutesVps'], $e3['errors']['slsOrigin']) && isset($S::slsSettings('both', '', '1', '1', '1', '', '', '')['errors']['slsMode']),
        'what the server would refuse is said by the field: 28 s in primary, the sizes, no routes in offload, assets, prefixes, the origin');
    $check($S::slsSinceOk('15m') && $S::slsSinceOk('1h') && $S::slsSinceOk('7d') && ! $S::slsSinceOk('1y') && ! $S::slsSinceOk("1h';id") && ! $S::slsSinceOk(''), 'logs since: a number and s, m, h, d or w');

    $slsT->slsMode = 'offload'; $slsT->slsRoutes = '/pdf/'; $slsT->slsMemory = '1024'; $slsT->slsTimeout = '30'; $slsT->slsConcurrency = '10';
    $slsT->enableServerless();
    $check(count($slsT->jobs) === 1 && $slsT->jobs[0][0] === 'Lambda on (offload)' && ($slsT->jobs[0][1]['settings']['routes'] ?? null) === ['/pdf/'] && $slsT->errs === [],
        'turning Lambda on is a job with the settings of the form');
    $slsT->jobs = []; $slsT->slsRoutes = '/pdf';
    $slsT->enableServerless();
    $check($slsT->jobs === [] && isset($slsT->errs['slsRoutes']), 'a route that is not one: no job, the error under the field');
    $slsT->slsMode = 'offload'; $slsT->slsTimeout = '60'; $slsT->updatedSlsMode('primary');
    $check($slsT->slsTimeout === '28', 'switching to primary brings the timeout within 28 seconds');
    $slsT->jobs = []; $slsT->abilities = ['view'];
    foreach (['enableServerless', 'disableServerless', 'deployServerless', 'syncServerlessEnv', 'cutoverServerless', 'failbackServerless'] as $act) { $slsT->{$act}(); }
    $check($slsT->jobs === [], 'who may only view changes nothing: every change asks the app\'s ability first');
    $slsT->abilities = ['view', 'deploy'];
    $slsT->deployServerless(); $slsT->syncServerlessEnv(); $slsT->enableServerless(); $slsT->cutoverServerless();
    $check(array_column($slsT->jobs, 0) === ['Deploy on Lambda', 'Environment to Lambda'], 'deploy and the environment: Deploy; settings, on, off, cutover and failback: Edit');

    $as24 = $read('src/Livewire/Concerns/ManagesAppServerless.php');
    $guards = ['enableServerless' => 'edit', 'disableServerless' => 'edit', 'cutoverServerless' => 'edit', 'failbackServerless' => 'edit', 'deployServerless' => 'deploy', 'syncServerlessEnv' => 'deploy', 'readServerlessLogs' => 'logs'];
    $gOk = true;
    foreach ($guards as $fn => $ab) {
        $body = (string) (preg_match('/public function '.$fn.'\(\): void\s*\{(.*?)\n    \}/s', $as24, $bm) ? $bm[1] : '');
        $gOk = $gOk && str_contains($body, "if (! \$this->allowed('{$ab}')) {");
    }
    $check($gOk && ! preg_match('/function \w*(uninstall|run)\w*\(/i', $as24), 'each action asks its ability; nothing runs artisan on Lambda or removes Lambda from the server');

    $cl24 = $read('src/Services/CipiApiClient.php');
    $slsCalls = (string) (preg_match('/\/\/ ── Lambda: a Laravel app on AWS Lambda.*?public function appServerlessFailback.*?\n    \}/s', $cl24, $scm) ? $scm[0] : '');
    $check($slsCalls !== '' && str_contains($slsCalls, "\$this->get('/serverless', [], 60)") && str_contains($slsCalls, "\$this->post('/serverless/setup'")
        && str_contains($slsCalls, '$this->get("/apps/{$name}/serverless", [], 60)') && str_contains($slsCalls, '$this->get("/apps/{$name}/serverless/doctor"') && str_contains($slsCalls, '$this->get("/apps/{$name}/serverless/logs"')
        && str_contains($slsCalls, '$this->get("/apps/{$name}/serverless/eject"') && str_contains($slsCalls, '$this->post("/apps/{$name}/serverless", $settings)') && str_contains($slsCalls, '$this->delete("/apps/{$name}/serverless")')
        && str_contains($slsCalls, '$this->post("/apps/{$name}/serverless/deploy"') && str_contains($slsCalls, '$this->post("/apps/{$name}/serverless/env/sync")')
        && str_contains($slsCalls, '$this->post("/apps/{$name}/serverless/cutover")') && str_contains($slsCalls, '$this->post("/apps/{$name}/serverless/failback")')
        && substr_count($slsCalls, '$this->delete(') === 1 && ! preg_match('/uninstall|\/run\b/i', preg_replace('/^\s*\/\/.*$/m', '', $slsCalls)),
        'the client: the server and its set-up, an app\'s state, checks, logs and serverless.yml, on/settings, off, deploy, environment, cutover, failback — nothing runs artisan or uninstalls');

    $sm24 = $read('src/Livewire/ServerManage.php');
    $ss24 = $read('src/Livewire/Concerns/ManagesServerServerless.php');
    $check(str_contains($sm24, "'serverless' => 'Lambda',") && str_contains($sm24, "'Stack' => ['php', 'node', 'engines', 'services', 'search', 'packages', 'aws', 'serverless'],")
        && str_contains($sm24, "'serverless' => fn () => [\$this->loadAws(), \$this->loadServerless()],") && str_contains($sm24, 'use ManagesServerServerless;'),
        'Server → Lambda, under Stack, next to AWS — which it reads too, to say when AWS comes first');
    $check(str_contains($ss24, "if (! \$this->serverAllowed(Access::MANAGE, (int) \$this->serverId)) {") && str_contains($ss24, "\$this->startJob('Set up Lambda'") && str_contains($ss24, "in_array(\$this->slsNat, ['instance', 'gateway'], true)")
        && ! preg_match('/uninstall\(/', $ss24), 'setting Lambda up needs Manage on the server, a NAT of the two, and is a job; nothing removes it');
    $ad24 = $read('src/Livewire/AppDetail.php');
    $check(str_contains($ad24, "\$tabs['serverless'] = 'Lambda';") && str_contains($ad24, "if (\$isLaravel && \$can('view')) {") && str_contains($ad24, "'Services' => ['aws', 'serverless'],")
        && substr_count($ad24, "'serverless' => \$this->loadAppServerless(),") === 3 && str_contains($ad24, 'use ManagesAppServerless;'),
        'App → Lambda: for Laravel apps, read when opened, when a job ends and when a deploy ends');

    $av24 = (string) file_get_contents($root.'/resources/views/partials/app-serverless.blade.php');
    $sv24 = (string) file_get_contents($root.'/resources/views/partials/server-serverless.blade.php');
    $btn24 = 0; $conf24 = 0;
    foreach ([$av24, $sv24] as $v) {
        preg_match_all('/<button[^>]*wire:click="(\w*[Ss]erverless\w*)"[^>]*>|<button type="submit"[^>]*>/', $v, $bm24, PREG_SET_ORDER);
        foreach ($bm24 as $m) {
            if (in_array($m[1] ?? '', ['loadServerless', 'loadAppServerless', 'checkAppServerless', 'ejectServerless'], true) || str_contains($m[0], 'readServerlessLogs')) { continue; }
            $btn24++; $conf24 += str_contains($m[0], 'data-confirm=') ? 1 : 0;
        }
    }
    $check($btn24 >= 8 && $btn24 === $conf24, "every button that changes something asks first ({$conf24} of {$btn24})");
    $check(str_contains($av24, '@if($asEdit)') && str_contains($av24, '@if($asDeploy)') && str_contains($av24, '@if($asOn && $asLogs)') && str_contains($av24, 'data-app-serverless-cert') && str_contains($av24, 'data-app-serverless-drift')
        && str_contains($av24, "route('cipi-gui.server-manage', ['serverId' => \$serverId, 'tab' => 'serverless'])") && str_contains($av24, '@disabled($jobRunning || $asLive)'),
        'the section: forms by ability, the certificate records, a release that did not reach Lambda, the way to Server → Lambda, no turning off while cut over');
    $check(str_contains($av24, 'sudo cipi serverless run {{ $appName }}') && str_contains($sv24, 'sudo cipi serverless uninstall') && ! preg_match('/wire:click="[^"]*(uninstall|Run)/', $av24.$sv24),
        'artisan on Lambda and removing it from the server: said as the command for the server, never a button');
    $check(! preg_match('/\b(Cipi|API|cipi\/api|Bref) v?[0-9]+\.[0-9]+/', $av24.$sv24.preg_replace('/^\s*(\*|\/\/).*$/m', '', $as24.$ss24)), 'no version of Cipi or of its API in what the panel says');
    $sa24 = (string) file_get_contents($root.'/resources/views/partials/server-aws.blade.php');
    $check(str_contains($sa24, "if (! empty(\$awsPolicy['server_lambda_policy'])) {") && str_contains($sa24, "\$awsPolicy['server_lambda_policy_name'] ?? \$awLambda") && str_contains($sa24, '<code>{{ $awLambda }}</code>') && ! str_contains($sa24, 'two policies'),
        'Server → AWS: the third policy, for Lambda, when the server gives it; the steps say where it goes');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm24) ? $vm24[1] : '0'), '4.24.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.24.0]'), 'version 4.24.0+ (changelog 4.24.0)');

    echo "--- 4.24.0: one ban lifted at a time (recidive, sshd, CrowdSec), with what is left of each\n";
    $FWb = \CipiGui\Support\Firewall::class;
    $fw59 = ['fail2ban' => ['jails' => [
        ['jail' => 'sshd', 'banned' => ['203.0.113.7', '198.51.100.20'], 'repeat_offenders' => false, 'bans' => [['ip' => '203.0.113.7', 'left' => 82800, 'permanent' => false], ['ip' => '198.51.100.20', 'left' => 600]]],
        ['jail' => 'recidive', 'banned' => ['203.0.113.7', '11.2.3.45'], 'repeat_offenders' => true, 'bans' => [['ip' => '203.0.113.7', 'left' => 601200], ['ip' => '11.2.3.45', 'left' => null, 'permanent' => true]]],
    ]], 'crowdsec' => ['decisions' => [['ip' => '203.0.113.7', 'reason' => 'crowdsecurity/ssh-bf', 'duration' => '3h59m']]]];
    $b59 = $FWb::bans($fw59);
    $r7 = $b59[0];
    $check($r7['ip'] === '203.0.113.7' && $r7['by'] === ['fail2ban · sshd', 'fail2ban · recidive', 'CrowdSec']
        && array_column($r7['sources'], 'from') === ['sshd', 'recidive', 'crowdsec'] && array_column($r7['sources'], 'left') === ['23h left', '6d 23h left', '3h59m left']
        && $r7['sources'][1]['repeat'] === true && $r7['sources'][1]['label'] === 'recidive · repeat offenders' && $r7['sources'][0]['label'] === 'sshd · failed SSH logins'
        && array_unique(array_column($r7['sources'], 'liftable')) === [true],
        'bans: each source of an address — the jail for people, what is left, recidive marked, each one liftable');
    $r45 = array_values(array_filter($b59, fn ($r) => $r['ip'] === '11.2.3.45'))[0];
    $check($r45['sources'][0]['left'] === 'for good' && $FWb::banLeft(30) === '30s left' && $FWb::banLeft(3660) === '1h 1m left' && $FWb::banLeft(86400) === '1d left' && $FWb::banLeft(null) === '' && $FWb::banLeft('x') === '',
        'what is left: for good, seconds, hours and minutes, days; nothing when the server does not say');
    $old58 = $FWb::bans(['fail2ban' => ['jails' => [['jail' => 'sshd', 'banned' => ['203.0.113.7']], ['jail' => 'recidive', 'banned' => ['203.0.113.7']]]]]);
    $check(! $FWb::liftsOneBan(['fail2ban' => ['jails' => [['jail' => 'sshd', 'banned' => []]]]]) && $FWb::liftsOneBan($fw59)
        && array_unique(array_column($old58[0]['sources'], 'liftable')) === [false] && $old58[0]['sources'][1]['repeat'] === true,
        'an older API (no bans per jail) would lift every ban for one: no source is liftable alone there');
    $fwc24 = $read('src/Livewire/Firewall.php');
    $unbanBody = (string) (preg_match('/public function unban\(string \$ip, \?string \$from = null\): void\s*\{(.*?)\n    \}/s', $fwc24, $um) ? $um[1] : '');
    $check($unbanBody !== '' && str_contains($unbanBody, "if (! \$this->serverAllowed(Access::MANAGE") && str_contains($unbanBody, "in_array(\$ip, array_column(F::bans(\$this->firewall), 'ip'), true)")
        && str_contains($unbanBody, "! (\$source['liftable'] ?? false)") && str_contains($unbanBody, '$api->firewallUnban($ip, $from)'),
        'lifting one source: Manage, an address the page lists, a source the page lists for it, on a server that can');
    $check(str_contains($client, "public function firewallUnban(string \$ip, ?string \$from = null): array") && str_contains($client, "['ip' => \$ip, 'from' => \$from]"),
        'the client: DELETE /firewall/bans with from, left out when null');
    $fwv24 = (string) file_get_contents($root.'/resources/views/livewire/firewall.blade.php');
    $check(str_contains($fwv24, "@if(\$canManage && \$src['liftable'] && count(\$ban['sources']) > 1)") && str_contains($fwv24, "wire:click=\"unban(@js(\$ban['ip']), @js(\$src['from']))\" data-confirm=\"Lift the {{ \$src['label'] }} ban of {{ \$ban['ip'] }}? Its other bans stay.\"")
        && str_contains($fwv24, "wire:click=\"unban(@js(\$ban['ip']))\" data-confirm=") && str_contains($fwv24, "'Lift all' : 'Lift'") && ! str_contains($fwv24, '>Unban<'),
        'the page: × on one source when there are several (asks first), Lift or Lift all for every ban (asks first)');
    $css24 = (string) file_get_contents($root.'/resources/css/cipi-gui.css');
    $check(str_contains($css24, '.list-decimal { list-style: decimal; }') && str_contains($css24, '.pl-5 { padding-left: 1.25rem; }') && str_contains($css24, '.gap-y-3 { row-gap: 0.75rem; }') && str_contains($css24, '.h-32 { height: 8rem; }') && str_contains($css24, '.leading-none { line-height: 1; }'),
        'the utilities the views name: numbered steps show their numbers again (the base takes the marker off ol)');

    echo "--- 4.25.0: AWS — an app's database on RDS, its cache on ElastiCache, its jobs on SQS, from the panel\n";
    require_once $root.'/src/Support/AwsData.php';
    $D = \CipiGui\Support\AwsData::class;
    $check($D::dbOptions(false, false, ' DB.T4G.Micro ', '20', 'copy', false) === ['dedicated' => false, 'class' => 'db.t4g.micro', 'storage' => 20, 'copy' => true]
        && $D::dbOptions(false, true, 'db.m7g.large', '100', 'none', true) === ['dedicated' => true, 'class' => 'db.m7g.large', 'storage' => 100, 'copy' => false],
        'the database on RDS: an instance created now gets its kind, class and storage; not copying sends copy false — and no force, with nothing to copy');
    $check($D::dbOptions(true, true, 'anything', 'x', 'replace', false) === ['copy' => true, 'replace' => true] && $D::dbOptions(true, false, '', '', 'copy', true) === ['copy' => true, 'force' => true],
        'an app that has an instance keeps it: kind, class and storage are not sent; replace copies over what RDS holds; force when asked');
    $e1 = $D::dbOptions(false, false, 'm5.large', '10', 'copy', false);
    $e2 = $D::dbOptions(false, false, "db.t4g.micro';id", '6001', 'move', false);
    $check(isset($e1['errors']['awsDbClass'], $e1['errors']['awsDbStorage']) && isset($e2['errors']['awsDbClass'], $e2['errors']['awsDbStorage'], $e2['errors']['awsDbCopy'])
        && ! isset($D::dbOptions(false, false, 'db.t4g.micro', '6000', 'copy', false)['errors']),
        'what the server would refuse is said by the field: the class (db.*), storage 20 to 6000 GB, how to copy');
    $check($D::cacheOptions(false, false, 'cache.t4g.small', true) === ['dedicated' => false, 'class' => 'cache.t4g.small', 'sessions' => true]
        && $D::cacheOptions(true, true, 'x', null) === [] && $D::cacheOptions(true, false, '', false) === ['sessions' => false]
        && isset($D::cacheOptions(false, false, 'db.t4g.micro', null)['errors']['awsCacheClass']),
        'the cache: kind and node type for an instance created now, sessions only when asked (Laravel), a node type that is not one refused');
    $check($D::queueList('default, PDF  default,mail_out') === ['default', 'pdf', 'mail_out'] && is_string($D::queueList('')) && is_string($D::queueList('-x'))
        && is_string($D::queueList(str_repeat('a', 37))) && is_string($D::queueList("q';id")) && is_string($D::queueList(implode(',', range('a', 'k'))))
        && $D::queueList(implode(',', range('a', 'j'))) === range('a', 'j'),
        'queues: once each, in order, lower case; 1 to 10 names of up to 36 letters, digits, - and _');
    $check($D::engineLabel('mariadb', '11.4.5') === 'MariaDB 11.4.5' && $D::engineLabel('postgres', '17.2') === 'PostgreSQL 17.2' && $D::engineLabel('valkey', null) === 'Valkey' && $D::engineLabel(null, null) === '',
        'an engine in words: MariaDB, MySQL, PostgreSQL, Valkey');

    $dataT = new class {
        use \CipiGui\Livewire\Concerns\ManagesAppAws;
        public string $appName = 'shop';
        public array $abilities = ['view', 'edit'];
        public array $jobs = [];
        public array $errs = [];
        protected function allowed(string $a): bool { return in_array($a, $this->abilities, true); }
        protected function startJob(string $label, callable $request): bool { $this->jobs[] = [$label, (new \ReflectionFunction(\Closure::fromCallable($request)))->getClosureUsedVariables()]; return true; }
        protected function resetErrorBag($f = null): void { $this->errs = []; }
        protected function addError(string $f, string $m): void { $this->errs[$f] = $m; }
    };
    $dataT->appAws = ['target' => 'laravel', 'database' => null, 'cache' => null, 'queues' => null];
    $dataT->awsDbDedicated = true; $dataT->awsDbForce = true;
    $dataT->awsDatabaseOn();
    $check(count($dataT->jobs) === 1 && $dataT->jobs[0][0] === 'Database on RDS' && $dataT->jobs[0][1]['options'] === ['dedicated' => true, 'class' => 'db.t4g.micro', 'storage' => 20, 'copy' => true],
        'moving the database is a job with the form; a Laravel app is put in maintenance by the server, so force is never sent for it');
    $dataT->jobs = []; $dataT->appAws['target'] = 'symfony'; $dataT->awsDbForce = true; $dataT->awsDbCopy = 'copy';
    $dataT->awsDatabaseOn();
    $check(($dataT->jobs[0][1]['options']['force'] ?? null) === true && $dataT->awsDbForce === false && $dataT->awsDbCopy === 'copy', 'a Symfony or WordPress app: force when ticked, and the form starts over');
    $dataT->jobs = []; $dataT->awsDbStorage = '5';
    $dataT->awsDatabaseOn();
    $check($dataT->jobs === [] && isset($dataT->errs['awsDbStorage']), 'storage out of range: no job, the error under the field');
    $dataT->awsDbStorage = '20'; $dataT->jobs = []; $dataT->appAws['target'] = 'laravel'; $dataT->awsCacheSessions = true;
    $dataT->awsCacheOn();
    $dataT->appAws['target'] = 'symfony';
    $dataT->awsCacheOn();
    $check(array_column($dataT->jobs, 0) === ['Cache on ElastiCache', 'Cache on ElastiCache'] && ($dataT->jobs[0][1]['options']['sessions'] ?? null) === true && ! array_key_exists('sessions', $dataT->jobs[1][1]['options']),
        'the cache: sessions for Laravel only');
    $dataT->jobs = []; $dataT->awsQueueNames = 'default, pdf';
    $dataT->awsQueuesOn();
    $dataT->awsQueueNames = 'Bad Name!';
    $dataT->awsQueuesOn();
    $check(count($dataT->jobs) === 1 && $dataT->jobs[0][1]['names'] === ['default', 'pdf'] && isset($dataT->errs['awsQueueNames']), 'the queues: the names of the form, a bad one said under the field');
    $dataT->jobs = []; $dataT->abilities = ['view'];
    foreach (['awsDatabaseOn', 'awsDatabaseOff', 'awsCacheOn', 'awsCacheOff', 'awsQueuesOn', 'awsQueuesOff'] as $act) { $dataT->{$act}(); }
    $check($dataT->jobs === [], 'who may only view changes nothing: every change asks Edit first');
    $dataT->abilities = ['view', 'edit'];
    $dataT->awsDatabaseOff(); $dataT->awsCacheOff(); $dataT->awsQueuesOff();
    $check(array_column($dataT->jobs, 0) === ['Database back on the server', 'Cache back on the server', 'Jobs back on the app\'s queue'], 'turning each one off is a job');

    $dataT2 = new class {
        use \CipiGui\Livewire\Concerns\ManagesAppAws;
        public string $appName = 'shop';
        public array $data = [];
        protected function client(): object { return new class($this->data) { public function __construct(private array $d) {} public function appAws(string $n): array { return $this->d; } }; }
    };
    $dataT2->data = ['target' => 'laravel', 'database' => ['instance' => 'cipi-shop-1a2b', 'shared' => false, 'class' => 'db.t4g.small'], 'cache' => ['instance' => 'x', 'shared' => true, 'class' => 'cache.t4g.micro', 'sessions' => true], 'queues' => ['names' => ['default', 'pdf']]];
    $dataT2->loadAppAws();
    $check($dataT2->awsDbDedicated === true && $dataT2->awsDbClass === 'db.t4g.small' && $dataT2->awsCacheDedicated === false && $dataT2->awsCacheSessions === true && $dataT2->awsQueueNames === 'default, pdf',
        'the forms start from what the app has: its instances, the sessions, its queues');

    $cl25 = $read('src/Services/CipiApiClient.php');
    $dataCalls = (string) (preg_match('/\/\/ ── AWS: an app\'s database on RDS.*?public function appAwsQueuesOff.*?\n    \}/s', $cl25, $dcm) ? $dcm[0] : '');
    $check($dataCalls !== '' && str_contains($dataCalls, "\$this->get('/aws/instances', [], 60)") && str_contains($dataCalls, '$this->post("/apps/{$name}/aws/database", $options)')
        && str_contains($dataCalls, '$this->request(\'delete\', "/apps/{$name}/aws/database", data: [\'yes\' => true])') && str_contains($dataCalls, '$this->post("/apps/{$name}/aws/cache", $options)')
        && str_contains($dataCalls, '$this->delete("/apps/{$name}/aws/cache")') && str_contains($dataCalls, '$this->post("/apps/{$name}/aws/queues", [\'names\' => array_values($names)])')
        && str_contains($dataCalls, '$this->delete("/apps/{$name}/aws/queues")') && ! preg_match('/destroy/i', preg_replace('/^\s*(\/\/|\/?\*).*$/m', '', $dataCalls)),
        'the client: the instances, each on and off — the database off says yes, as the API asks; nothing deletes');
    $aa25 = $read('src/Livewire/Concerns/ManagesAppAws.php');
    $gOk25 = true;
    foreach (['awsDatabaseOn', 'awsDatabaseOff', 'awsCacheOn', 'awsCacheOff', 'awsQueuesOn', 'awsQueuesOff'] as $fn) {
        $body = (string) (preg_match('/public function '.$fn.'\(\): void\s*\{(.*?)\n    \}/s', $aa25, $bm) ? $bm[1] : '');
        $gOk25 = $gOk25 && str_contains($body, "if (! \$this->allowed('edit')) {");
    }
    $check($gOk25 && ! preg_match('/function \w*(destroy|Destroy)\w*\(/', $aa25), 'each action asks Edit; nothing deletes');
    $ad25 = $read('src/Livewire/AppDetail.php');
    $check(str_contains($ad25, "if (\$this->activeTab === 'aws') {") && substr_count($ad25, "\$this->loadAppAws();") >= 1, 'a job that failed part way: App → AWS is read again, to show where it stopped');

    $av25 = (string) file_get_contents($root.'/resources/views/partials/app-aws.blade.php');
    $sv25 = (string) file_get_contents($root.'/resources/views/partials/server-aws.blade.php');
    preg_match_all('/<button[^>]*wire:click="aws(Database|Cache|Queues)\w*"[^>]*>|<button type="submit"[^>]*>/', $av25, $bm25, PREG_SET_ORDER);
    $conf25 = count(array_filter($bm25, fn ($m) => str_contains($m[0], 'data-confirm=')));
    $check(count($bm25) >= 9 && count($bm25) === $conf25, 'every button that changes something asks first ('.$conf25.' of '.count($bm25).')');
    $check(str_contains($av25, "\$aaData = is_array(\$aa) && array_key_exists('database', \$aa);") && str_contains($av25, '@if($aaData)') && str_contains($av25, '@if($aaJobs)')
        && str_contains($av25, "\$aaJobs = in_array(\$aaTarget, ['laravel', 'symfony'], true);") && str_contains($av25, 'data-app-aws-data-unavailable'),
        'the sections show on a server that knows them (an older one says what to run); cache and jobs for Laravel and Symfony, the database for WordPress too');
    $check(str_contains($av25, 'wire:submit="awsDatabaseOn"') && str_contains($av25, 'wire:click="awsDatabaseOff"') && str_contains($av25, 'wire:submit="awsCacheOn"') && str_contains($av25, 'wire:click="awsCacheOff"')
        && str_contains($av25, 'wire:submit="awsQueuesOn"') && str_contains($av25, 'wire:click="awsQueuesOff"') && str_contains($av25, 'data-app-aws-database-pending') && str_contains($av25, 'data-app-aws-queues-table')
        && str_contains($av25, 'value="replace"') && str_contains($av25, 'data-app-aws-database-force'),
        'the forms: on and off for each, the database waiting for its instance, the queues with their jobs, copy over, copy without maintenance');
    $check(str_contains($av25, 'sudo cipi aws database {{ $appName }} destroy --confirm={{ $appName }}') && str_contains($av25, 'sudo cipi aws queues {{ $appName }} destroy')
        && str_contains($sv25, 'sudo cipi aws instances destroy &lt;id&gt; --confirm=&lt;id&gt;') && ! preg_match('/wire:click="[^"]*(destroy|Destroy)/', $av25.$sv25),
        'deleting a database, a cache, queues or an instance: said as the command for the server, never a button');
    $check(str_contains($sv25, "if (! empty(\$awsPolicy['server_data_policy'])) {") && str_contains($sv25, "\$awsPolicy['server_data_policy_name'] ?? \$awDataPolicy") && str_contains($sv25, '<code>{{ $awDataPolicy }}</code>')
        && str_contains($sv25, 'data-aws-instances') && str_contains($sv25, 'data-aws-app-data') && str_contains($sv25, "\$awData = array_key_exists('instances', \$aw);"),
        'Server → AWS: the fourth policy when the server gives it, the step that says where it goes, the instances and the apps on each');
    $check(! preg_match('/\b(Cipi|API|cipi\/api) v?[0-9]+\.[0-9]+/', $av25.$sv25.preg_replace('/^\s*(\*|\/\/).*$/m', '', $aa25.$read('src/Support/AwsData.php'))), 'no version of Cipi or of its API in what the panel says');
    echo "--- 4.25.0: CrowdSec without its rescue listener (cipi-sh/cipi#627)\n";
    $FWr = \CipiGui\Support\Firewall::class;
    $fwOld = ['crowdsec' => ['installed' => true, 'rescue' => 'listening']];
    $fwNew = ['crowdsec' => ['installed' => true, 'rescue' => 'off', 'rescue_off' => true, 'recovery' => [['kind' => 'mesh', 'detail' => 'Tailscale: SSH'], ['kind' => 'x', 'detail' => 'y'], 'junk', ['kind' => 'allowlist']]]];
    $check(! $FWr::knowsRescueChoice($fwOld) && $FWr::knowsRescueChoice($fwNew) && ! $FWr::knowsRescueChoice(null)
        && $FWr::recovery($fwNew) === [['kind' => 'mesh', 'detail' => 'Tailscale: SSH'], ['kind' => 'allowlist', 'detail' => '']] && $FWr::recovery($fwOld) === [],
        'the rescue choice: only on a server that reports it; the ways back typed, an unknown kind dropped');
    $cl25r = $read('src/Services/CipiApiClient.php');
    $check(str_contains($cl25r, 'public function crowdsecEnable(?bool $rescue = null, bool $consoleAccess = false): array')
        && str_contains($cl25r, "\$body = \$rescue === null ? [] : ['rescue' => \$rescue] + (\$rescue === false && \$consoleAccess ? ['console_access' => true] : []);")
        && str_contains($cl25r, "return \$this->firewallChange('post', '/firewall/crowdsec/rescue', ['enabled' => \$enabled] + (! \$enabled && \$consoleAccess ? ['console_access' => true] : []));"),
        'the client: enable sends a rescue choice only when there is one, console access only with no rescue; the rescue on or off');
    $fwc25 = $read('src/Livewire/Firewall.php');
    $gOkR = true;
    foreach (['crowdsecRescueOff', 'crowdsecRescueOn'] as $fn) {
        $body = (string) (preg_match('/public function '.$fn.'\(\): void\s*\{(.*?)\n    \}/s', $fwc25, $bm) ? $bm[1] : '');
        $gOkR = $gOkR && str_contains($body, "if (! \$this->serverAllowed(Access::MANAGE, (int) \$this->serverId) || ! F::knowsRescueChoice(\$this->firewall)) {");
    }
    $check($gOkR && str_contains($fwc25, '$rescue = $knows && $this->csNoRescue ? false : null;'), 'the rescue: Manage on the server, a server that knows the choice; an older one is never sent one');
    $fwv25 = (string) file_get_contents($root.'/resources/views/livewire/firewall.blade.php');
    $check(str_contains($fwv25, 'data-crowdsec-no-rescue') && str_contains($fwv25, 'data-crowdsec-rescue-switch') && str_contains($fwv25, 'wire:click="crowdsecRescueOff" data-confirm=')
        && str_contains($fwv25, 'wire:click="crowdsecRescueOn" data-confirm=') && ! str_contains($fwv25, 'rescue token" wire:') && str_contains($fwv25, '<code>sudo cipi crowdsec rescue token</code>'),
        'the tab: without the rescue at enable, off and on again (each asks first); the token stays at the server');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm25) ? $vm25[1] : '0'), '4.25.0', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.25.0]'), 'version 4.25.0+ (changelog 4.25.0)');

    echo "--- 4.25.1: how long a deploy took, where its column has no room\n";
    $ad251 = $read('resources/views/livewire/app-detail.blade.php');
    $check(str_contains($ad251, "@if(isset(\$auditTook[\$loop->index]))<span class=\"below-md tabular-nums\" data-audit-took> · took {{ \\CipiGui\\Support\\DeployLog::format(\$auditTook[\$loop->index]) }}</span>@endif</span>")
        && str_contains($ad251, "@if(\$live['elapsed'] !== null && \$live['state'] === 'running')<span class=\"below-md tabular-nums\" data-audit-took> · {{ \\CipiGui\\Support\\DeployLog::format(\$live['elapsed']) }} so far</span>@endif</span>"),
        'the deploy audit: the time of a deploy after its date (.below-md), for a record and for the run in flight — the Took column is the first to leave');
    $check(substr_count($ad251, 'at-md" data-label="Took"') === 2 && substr_count($ad251, 'data-audit-took') === 2, '…once for each of the two rows that have a Took cell, and only where there is a time to say');
    $check(str_contains($css, '@container tbl (max-width: 45.99rem) { .table-scroll:not(.measured) .at-md { display: none !important; } .table-scroll:not(.measured) .below-md { display: revert; } }')
        && str_contains($css, '.table-scroll:is(.drop-3, .drop-4) .below-md { display: revert; }')
        && str_contains($css, 'table.table-stack.stack-all :is(.below-xl, .below-lg, .below-md, .below-sm) { display: none; }'),
        'shown exactly when the column is gone — under its width, or dropped by a measured table — and not twice once the row is a block');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm251) ? $vm251[1] : '0'), '4.25.1', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.25.1]'), 'version 4.25.1+ (changelog 4.25.1)');

    echo "--- 4.26.1: the sign-in pages are yellow\n";
    $css261 = $read('resources/css/cipi-gui.css');
    // The tokens the rule of a selector sets (the one that sets tokens, not the one that lays the shell out): ['--accent' => '#facc15', …].
    $tokens261 = function (string $selector) use ($css261): array {
        $out = [];
        if (preg_match('/^'.preg_quote($selector, '/').' \{ (--[^}]*)\}/m', $css261, $m)) {
            preg_match_all('/(--[a-z-]+):\s*([^;]+);/', $m[1], $pairs, PREG_SET_ORDER);
            foreach ($pairs as $p) { $out[$p[1]] = trim($p[2]); }
        }

        return $out;
    };
    // WCAG contrast of two #rrggbb colors.
    $contrast261 = function (string $a, string $b): float {
        $lum = function (string $hex): float {
            $c = array_map(fn ($i) => hexdec(substr(ltrim($hex, '#'), $i, 2)) / 255, [0, 2, 4]);
            $c = array_map(fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$hi, $lo] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    };
    $dark261 = $tokens261('.auth-shell');
    $light261 = $tokens261('[data-theme="light"] .auth-shell');
    $check(($dark261['--accent'] ?? '') === '#facc15' && ($light261['--accent'] ?? '') === '#eab308'
        && array_diff(['--accent', '--accent-strong', '--accent-soft', '--accent-line', '--focus', '--link-hover'], array_keys($dark261)) === []
        && array_diff(['--accent', '--accent-strong', '--accent-fg', '--accent-soft', '--accent-line', '--focus', '--link-hover'], array_keys($light261)) === [],
        'the accent tokens are re-pointed on the shell, dark and light — every one the components read, so nothing stays lime');
    $check(! preg_match('/a3e635|163, 230, 53|65a30d|101, 163, 13|84cc16|4d7c0f/i', implode(' ', $dark261 + ['x' => '']).implode(' ', $light261)), '…and none of them is still a lime');
    $check(str_contains($read('resources/views/layouts/guest.blade.php'), '<div class="auth-shell">') && ! str_contains($read('resources/views/layouts/app.blade.php'), 'auth-shell'),
        'the shell is the guest layout: sign in, the two-factor pages, an invitation — and not the panel');
    $check($contrast261($dark261['--accent'] ?? '#000000', '#0c0d10') >= 4.5 && $contrast261($dark261['--accent-strong'] ?? '#000000', '#0c0d10') >= 4.5
        && $contrast261($light261['--accent'] ?? '#ffffff', $light261['--accent-fg'] ?? '#ffffff') >= 4.5 && $contrast261($light261['--accent-strong'] ?? '#ffffff', $light261['--accent-fg'] ?? '#ffffff') >= 4.5,
        'the button reads: dark text on the yellow, at rest and under the pointer, in both themes (4.5:1)');
    $check($contrast261($light261['--link-hover'] ?? '#ffffff', '#f4f6f9') >= 4.5
        && str_contains($css261, '[data-theme="light"] .auth-shell :focus-visible { outline-color: var(--link-hover); }')
        && str_contains($css261, '[data-theme="light"] .auth-shell :is(input, select, textarea):focus { border-color: var(--link-hover); }'),
        'light theme: what is drawn as a line (focus ring, field border, link) takes the deep yellow, which shows on the page (4.5:1)');
    $check(version_compare((string) (preg_match("/VERSION = '([0-9.]+)'/", $read('src/Support/Theme.php'), $vm261) ? $vm261[1] : '0'), '4.26.1', '>=') && str_contains((string) file_get_contents($root.'/CHANGELOG.md'), '## [4.26.1]'), 'version 4.26.1+ (changelog 4.26.1)');

    echo "\n=== {$pass} passed, {$fail} failed ===\n";
    exit($fail === 0 ? 0 : 1);
}
