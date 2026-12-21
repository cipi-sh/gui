<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Support\Theme;
use CipiGui\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 4.1.1 — every button that calls the server shows that it is working. In 5.0
 * that is the screen hook's (hooks/use-screen.tsx): a call is busy from the
 * moment it is sent until it is answered, one at a time, and the buttons read
 * it. That the spinner shows is checked in the browser (dev/smoke).
 */
class BusyFeedbackTest extends TestCase
{
    private function source(string $file): string
    {
        return (string) file_get_contents(Theme::packageRoot().'/resources/js/'.$file);
    }

    #[Test]
    public function a_call_is_busy_until_it_is_answered_and_calls_wait_their_turn(): void
    {
        $hook = $this->source('hooks/use-screen.tsx');

        $this->assertStringContainsString("setBusyWith(method ?? '\$refresh');", $hook, 'busy when it is sent');
        $this->assertMatchesRegularExpression('/\} finally \{.{0,160}?if \(alive\.current\) \{\s*setBusyWith\(null\);/s', $hook, 'not busy once it is answered, refused, lost or let go');
        $this->assertStringContainsString('const result = queue.current.then(run, run);', $hook, 'one call after the other');
        $this->assertStringContainsString('isBusy: (method?: string) => boolean;', $hook);
    }

    #[Test]
    public function a_section_being_read_gives_way_to_the_next_and_a_change_never_does(): void
    {
        // 5.1.0: a section that took long (the Disk of a large server, the Mailer's check)
        // held every click after it. A read now gives way to the read that follows.
        $hook = $this->source('hooks/use-screen.tsx');
        $this->assertStringContainsString('reading.current?.abort();', $hook, 'the read under way is let go');
        $this->assertStringContainsString('if (read && mine !== lastRead.current) {', $hook, 'one that waited its turn is not sent');
        $this->assertStringContainsString('if (controller?.signal.aborted) {', $hook, 'and nothing is said about it');
        $this->assertStringContainsString('const load = useCallback((method: string, ...params: unknown[]) => send(method, params, true), [send]);', $hook);
        $this->assertStringContainsString('const call = useCallback((method: string, ...params: unknown[]) => send(method, params), [send]);', $hook, 'a change is never let go');

        // The sections of a server and of an app, and the first read of the server page, are reads.
        foreach (['pages/server-manage.tsx', 'pages/app-detail.tsx', 'pages/infrastructure.tsx', 'components/six.tsx', 'sections/server/overview.tsx', 'sections/server/engines.tsx'] as $file) {
            $page = $this->source($file);
            $this->assertStringNotContainsString("s.call('setTab'", $page, $file);
            $this->assertStringContainsString("s.load('setTab'", $page, $file);
        }
        $this->assertStringContainsString("useInit(() => void s.load('init'));", $this->source('pages/server-manage.tsx'));
        // The section clicked is marked, and shown, at once.
        $this->assertStringContainsString('active={tab}', $this->source('pages/server-manage.tsx'));
        $this->assertStringContainsString('active={tab}', $this->source('pages/app-detail.tsx'));
        $this->assertStringContainsString('const current = active ?? nav.activeTab;', $this->source('components/section-nav.tsx'));
    }

    #[Test]
    public function the_buttons_that_call_the_server_read_it(): void
    {
        $uses = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(Theme::packageRoot().'/resources/js', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.tsx')) {
                $uses += substr_count((string) file_get_contents((string) $file), '.isBusy(');
            }
        }

        $this->assertGreaterThan(100, $uses);
    }

    #[Test]
    public function the_changelog_has_the_4_1_1_entry(): void
    {
        // The version itself is asserted by the test of the current release.
        $this->assertStringContainsString('## [4.1.1]', file_get_contents(Theme::packageRoot().'/CHANGELOG.md'));
    }
}
