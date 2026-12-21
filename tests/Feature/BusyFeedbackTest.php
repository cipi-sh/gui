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
        $this->assertMatchesRegularExpression('/\} finally \{\s*if \(alive\.current\) \{\s*setBusyWith\(null\);/', $hook, 'not busy once it is answered, refused or lost');
        $this->assertStringContainsString('const result = queue.current.then(run, run);', $hook, 'one call after the other');
        $this->assertStringContainsString('isBusy: (method?: string) => boolean;', $hook);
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
