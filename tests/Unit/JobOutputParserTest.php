<?php

namespace CipiGui\Tests\Unit;

use CipiGui\Services\JobOutputParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class JobOutputParserTest extends TestCase
{
    #[Test]
    public function it_lists_app_create_credentials_in_order_and_masks_secrets(): void
    {
        $rows = (new JobOutputParser)->secrets([
            'app' => 'shop',
            'ssh' => ['user' => 'shop', 'password' => 'ssh-pass'],
            'database' => ['user' => 'shop', 'password' => 'db-pass'],
            'deploy_key' => 'ssh-ed25519 AAAA cipi-shop',
            'webhook' => 'https://shop.example.com/cipi/webhook',
            'webhook_token' => 'token',
        ]);

        $this->assertSame(
            ['SSH / SFTP user', 'SSH password', 'Database user', 'Database password', 'Deploy key', 'Webhook URL', 'Webhook token'],
            array_column($rows, 'label'),
        );
        $this->assertSame([false, true, false, true, false, false, true], array_column($rows, 'masked'));
    }

    #[Test]
    public function it_lists_database_create_and_backup_results(): void
    {
        $parser = new JobOutputParser;

        $created = $parser->secrets(['engine' => 'pgsql', 'database' => 'analytics', 'user' => 'analytics', 'password' => 'p', 'url' => 'postgresql://…']);
        $this->assertSame(['Database', 'Engine', 'User', 'Password', 'Connection URL'], array_column($created, 'label'));

        // The file of a backup is not a credential: it stays on the server.
        $backup = ['file' => '/var/log/cipi/backups/mariadb_shop_20261216_121051.sql.gz'];
        $this->assertSame([], $parser->secrets($backup));
        $this->assertSame($backup['file'], $parser->backupFile($backup));
        $this->assertNull($parser->backupFile(['database' => 'analytics', 'password' => 'p']));
        $this->assertNull($parser->backupFile(['file' => ' ']));

        $this->assertSame([], $parser->secrets(['app' => 'shop', 'deployed' => true]));
    }

    #[Test]
    public function it_reads_the_repository_access_check_and_the_build(): void
    {
        $parser = new JobOutputParser;

        $denied = $parser->repositoryAccess(['app' => 'shop', 'repository_access' => [
            'status' => 'denied', 'error' => ' ERROR: Repository not found. ', 'hint' => 'cipi git github-token <token> && cipi git refresh shop',
        ]]);
        $this->assertSame(['status' => 'denied', 'branch' => null, 'error' => 'ERROR: Repository not found.', 'hint' => 'cipi git github-token <token> && cipi git refresh shop'], $denied);

        $ok = $parser->repositoryAccess(['repository_access' => ['status' => 'ok', 'branch' => 'main']]);
        $this->assertSame(['status' => 'ok', 'branch' => 'main', 'error' => null, 'hint' => null], $ok);

        // Older servers, apps without a repository, or a shape the panel does not know.
        $this->assertNull($parser->repositoryAccess(['app' => 'shop']));
        $this->assertNull($parser->repositoryAccess(['repository_access' => ['status' => 'maybe']]));
        $this->assertNull($parser->repositoryAccess(['repository_access' => 'ok']));

        $this->assertSame('npm ci && npm run build', $parser->build(['build' => 'npm ci && npm run build']));
        $this->assertNull($parser->build(['build' => '  ']));
        $this->assertNull($parser->build([]));

        // Neither is a credential.
        $this->assertSame([], $parser->secrets(['build' => 'npm run build', 'repository_access' => ['status' => 'ok']]));
    }

    #[Test]
    public function it_reads_a_cipi_yml_apply_result(): void
    {
        $parser = new JobOutputParser;

        $partial = $parser->ymlApply([
            'app' => 'shop', 'outcome' => 'partial', 'applied' => '2', 'failed' => 1,
            'failures' => ['add queue worker emails (1 process(es))', ''], 'blockers' => [], 'errors' => null,
        ]);
        $this->assertSame([
            'outcome' => 'partial', 'applied' => 2, 'failed' => 1,
            'failures' => ['add queue worker emails (1 process(es))'], 'blockers' => [], 'errors' => [],
        ], $partial);

        $this->assertSame('cipi.yml applied in part: 1 change failed, 2 applied.', $parser->extractError('[ERROR] Applied 2 change(s), 1 failed', ['outcome' => 'partial', 'applied' => 2, 'failed' => 1]));
        $this->assertSame('cipi.yml not applied: 2 blockers to resolve first.', $parser->extractError('', ['outcome' => 'blocked', 'blockers' => ['a', 'b']]));
        $this->assertSame('cipi.yml is not valid — nothing was applied.', $parser->extractError('', ['outcome' => 'invalid', 'errors' => ['line 4: …']]));
        $this->assertSame('There is no cipi.yml in the current release.', $parser->extractError('', ['outcome' => 'no-file']));

        // Other jobs and unknown outcomes are not a cipi.yml result.
        $this->assertNull($parser->ymlApply(['app' => 'shop', 'deployed' => true]));
        $this->assertNull($parser->ymlApply(['outcome' => 'maybe']));
        $this->assertSame([], $parser->secrets(['app' => 'shop', 'outcome' => 'applied', 'applied' => 3]));
    }

    #[Test]
    public function it_extracts_the_cli_error_and_drops_deployer_usage_noise(): void
    {
        $parser = new JobOutputParser;
        $output = "task deploy:update_code\n[ERROR] Permission denied (publickey).\ndeploy [-p|--parallel] [-l|--limit LIMIT]";

        $this->assertSame('Permission denied (publickey).', $parser->extractError($output));
        $this->assertStringNotContainsString('--parallel', $parser->cleanOutput($output));
        $this->assertTrue($parser->isDeployFailure('', 'app-deploy'));
    }

    #[Test]
    public function it_tells_a_deploy_that_published_and_failed_afterwards_from_a_failed_deploy(): void
    {
        $parser = new JobOutputParser;
        $published = "\e[0;32m[INFO]\e[0m Deploying 'shop'...\n\e[0;33m[WARN]\e[0m Pre-deploy snapshot skipped\n"
            ."➤ Executing task deploy:symlink\n✔ Ok\nSuccessfully deployed!\n\n\e[0;32m✓\e[0m Deploy completed  (release 4, 11s)";
        $failed = "➤ Executing task deploy:update_code\n[ERROR] Deploy failed (exit 1)";

        $this->assertTrue($parser->deployPublished($published));
        $this->assertTrue($parser->deployPublished("\e[0;32m✓\e[0m Deploy completed"));
        $this->assertFalse($parser->deployPublished($failed));
        $this->assertFalse($parser->deployPublished(''));

        // Nothing after the release went live: the exit code and the Cipi < 5.8.1 bug.
        $this->assertSame(
            'The release is live, but cipi deploy exited with code 1 afterwards without saying why. '
            .'Check the deploy log. Cipi before 5.8.1 exits 1 after every successful deploy: run sudo cipi self-update on the server.',
            $parser->publishedDeployError($published, 1),
        );
        $this->assertStringStartsWith('The release is live, but cipi deploy exited with an error afterwards', $parser->publishedDeployError($published));

        // The post-deploy error after the release went live, never a warning before it.
        $this->assertSame(
            'The release is live, but cipi deploy exited with code 1 afterwards: Post-deploy: 1 of 2 failed (warn)',
            $parser->publishedDeployError($published."\n\e[0;31m[ERROR]\e[0m Post-deploy: 1 of 2 failed (warn)\n[WARN] Post-deploy steps failed — see the deploy log.", 1),
        );

        $this->assertNotSame($parser->deployHints(), $parser->publishedDeployHints());
        $this->assertStringContainsString('5.8.1', implode(' ', $parser->publishedDeployHints()));
    }

    #[Test]
    public function it_says_when_a_deploy_was_stopped_on_the_clock(): void
    {
        $parser = new JobOutputParser;
        $output = "task deploy:vendors\ntask cipi:node_build\n[localhost] Deployer\\Exception\\TimeoutException in deploy.php on line 52:\n\n"
            ."  The command \"test ! -x /home/iceberg/.deployer/node-build.sh || /home/iceberg/.deployer/node-build.sh /home/iceberg/releases/71\" exceeded the timeout of 300 seconds.\n\n"
            ."task deploy:failed\ntask deploy:unlock\n\n\e[0;31m[ERROR]\e[0m Deploy failed (exit 1)";

        $this->assertSame(['step' => 'cipi:node_build', 'seconds' => 300, 'build' => true], $parser->deployTimeout($output));
        $this->assertSame('The build (cipi:node_build) ran for 5 minutes, the most it is given, and was stopped.', $parser->extractError($output));
        $this->assertStringContainsString('cipi self-update', $parser->deployHints($output)[0]);
        $this->assertStringNotContainsString('deploy key', implode(' ', $parser->deployHints($output)));

        // The build with its own 30 minutes, used up: nothing to update.
        $long = str_replace('of 300 seconds', 'of 1800 seconds', $output);
        $this->assertSame('The build (cipi:node_build) ran for 30 minutes, the most it is given, and was stopped.', $parser->extractError($long));
        $this->assertStringNotContainsString('self-update', implode(' ', $parser->deployHints($long)));

        // Another step.
        $migrate = "task artisan:migrate\n  The command \"php artisan migrate --force\" exceeded the timeout of 300 seconds.\n[ERROR] Deploy failed (exit 1)";
        $this->assertSame('The step artisan:migrate ran for 5 minutes, the most it is given, and was stopped.', $parser->extractError($migrate));
        $this->assertFalse($parser->deployTimeout($migrate)['build']);

        // A job the API closed after its two hours.
        $api = "task cipi:node_build\n\n[cipi-api] Stopped after 120 minutes: the time the API gives a job of this kind. The command had not ended.";
        $this->assertStringStartsWith('Stopped after 120 minutes', $parser->extractError($api));
        $this->assertStringContainsString('--status', $parser->deployHints($api)[0]);

        // Every other failure keeps its error and its hints.
        $this->assertNull($parser->deployTimeout("[ERROR] Permission denied (publickey)."));
        $this->assertSame($parser->deployHints(), $parser->deployHints('[ERROR] Your lock file does not contain a compatible set of packages.'));
    }

    #[Test]
    public function it_says_when_the_branch_is_not_in_the_repository_or_the_key_was_refused(): void
    {
        $parser = new JobOutputParser;

        // The report: an app on "main", made for a repository whose only branch is 0.x.
        $output = "[localhost] run cd /home/rust/.dep/repo && (/usr/bin/git archive main | tar -x -f - -C /home/rust/releases/1 2>&1)\n"
            ."[localhost] err fatal: not a valid object name: main\n[localhost] tar: This does not look like a tar archive\n[ERROR] Deploy failed (exit 2)";
        $hints = $parser->deployHints($output);
        $this->assertCount(3, $hints);
        $this->assertStringStartsWith('The repository has no branch “main”.', $hints[0]);
        $this->assertStringContainsString('Overview → Configuration', $hints[0]);
        $this->assertStringNotContainsString('deploy key', implode(' ', $hints));

        // git's other two wordings.
        $this->assertStringStartsWith('The repository has no branch “release”.', $parser->deployHints("fatal: couldn't find remote ref refs/heads/release")[0]);
        $this->assertStringStartsWith('The repository has no branch “0.y”.', $parser->deployHints('fatal: Remote branch 0.y not found in upstream origin')[0]);

        // A deploy key the Git host does not know.
        $hints = $parser->deployHints("git@github.com: Permission denied (publickey).\nfatal: Could not read from remote repository.");
        $this->assertStringContainsString('sudo cipi deploy <app> --key', $hints[0]);
        $this->assertStringContainsString('https://', $hints[1]);
        $this->assertNotSame($parser->deployHints(), $hints);
    }

    #[Test]
    public function it_says_when_a_laravel_rust_build_has_no_driver_for_its_database(): void
    {
        $parser = new JobOutputParser;

        // The report: Laravel's skeleton on a MariaDB database, on a Cipi that stopped the deploy there —
        // and reported it as a stop of its own above "Deploy failed".
        $output = "task rust:driver\n[rusttest]  RuntimeException  in deploy.php on line 143:\n\n"
            ."  The database of this app is MariaDB (DATABASE_URL in ~/shared/.env) and the binary of this repository would have no\n"
            ."  driver for it: laravel-rust is built with database-postgres, and MariaDB needs database-mysql. Stopped before the build\n"
            ."  — it would end at \"uses an unsupported or disabled driver\". One of:\n    - keep MariaDB: add \"database-mysql\" to the features of laravel-rust in Cargo.toml, commit, deploy again;\n\n"
            ."\e[0;31m[ERROR]\e[0m Stopped unexpectedly at deploy.sh:502 in _deploy_run() (exit 255): deploy_log_tee \"\$lf\"\n"
            ."        Nothing after it ran. Please report it: https://github.com/cipi-sh/cipi/issues\n"
            ."\e[0;31m[ERROR]\e[0m Deploy failed (exit 255)\n\e[0;33m[WARN]\e[0m Log: /var/log/cipi-apps/rusttest/deploy.log";

        $this->assertSame("This build has no driver for the app's database: MariaDB needs the database-mysql feature of laravel-rust.", $parser->extractError($output));
        $hints = $parser->deployHints($output);
        $this->assertCount(3, $hints);
        $this->assertStringContainsString('sudo cipi self-update', $hints[0]);
        $this->assertStringContainsString('Cargo.toml', $hints[1]);
        $this->assertStringNotContainsString('deploy key', implode(' ', $hints));

        // The build that went through without the driver, on a recipe with no check: the same hints.
        $this->assertSame($hints, $parser->deployHints("task rust:migrate\nerr database connection `postgres` uses an unsupported or disabled driver"));

        // Any other deploy that failed on such a Cipi: the error is the line after the false stop.
        $other = "task deploy:update_code\n[ERROR] Stopped unexpectedly at deploy.sh:502 in _deploy_run() (exit 1): deploy_log_tee \"\$lf\"\n"
            ."        Nothing after it ran. Please report it: https://github.com/cipi-sh/cipi/issues\n[ERROR] Deploy failed (exit 1)";
        $this->assertSame('Deploy failed (exit 1)', $parser->extractError($other));

        // A stop that is one stays the error: another file, or nothing said after it.
        $this->assertStringStartsWith('Stopped unexpectedly at db.sh:3', $parser->extractError("[ERROR] Stopped unexpectedly at db.sh:3 in db_command() (exit 1): false\n[ERROR] Later"));
        $this->assertStringStartsWith('Stopped unexpectedly at deploy.sh:502', $parser->extractError('[ERROR] Stopped unexpectedly at deploy.sh:502 in _deploy_run() (exit 1): x'));
    }

    #[Test]
    public function a_finished_uninstall_of_a_database_server_says_what_is_left_of_it(): void
    {
        $parser = new JobOutputParser;

        $removed = $parser->engineUninstall(['engine' => 'mariadb', 'action' => 'removed', 'server' => 'mysql', 'installed' => false, 'databases' => ['shop', ''],
            'dumps' => '/var/backups/cipi-db-uninstall/mysql-20261217120000', 'data_kept' => '/var/lib/mysql.mysql-removed-20261217120000',
            'apps_local' => ['shop'], 'apps_elsewhere' => ['ext'], 'default' => null, 'engines' => []]);
        $this->assertSame('removed', $removed['action']);
        $this->assertSame('MySQL', $removed['label']);
        $this->assertSame(['shop'], $removed['databases']);
        $this->assertSame('/var/backups/cipi-db-uninstall/mysql-20261217120000', $removed['dumps']);
        $this->assertSame('/var/lib/mysql.mysql-removed-20261217120000', $removed['data_kept']);
        $this->assertSame(['shop'], $removed['apps_local']);
        $this->assertNull($removed['default']);
        $this->assertFalse($removed['local']);
        // Its engine is not a credential to save.
        $this->assertSame([], $parser->secrets(['engine' => 'mariadb', 'action' => 'removed', 'server' => 'mysql']));

        // Removed without a dump, with the other engine left: it is the default.
        $kept = $parser->engineUninstall(['engine' => 'mariadb', 'action' => 'removed', 'server' => 'mariadb', 'dumps' => null, 'default' => 'pgsql', 'engines' => ['pgsql']]);
        $this->assertNull($kept['dumps']);
        $this->assertSame('PostgreSQL', $kept['default']);
        $this->assertTrue($kept['local']);

        $switched = $parser->engineUninstall(['engine' => 'mariadb', 'action' => 'switched', 'from' => 'mariadb', 'server' => 'mysql', 'installed' => true]);
        $this->assertSame(['switched', 'MariaDB', 'MySQL'], [$switched['action'], $switched['label'], $switched['to']]);

        // Any other job's result is not one.
        $this->assertNull($parser->engineUninstall(['engine' => 'mariadb', 'installed' => true]));
        $this->assertNull($parser->engineUninstall(['action' => 'removed']));
        $this->assertNull($parser->engineUninstall([]));
    }
}
