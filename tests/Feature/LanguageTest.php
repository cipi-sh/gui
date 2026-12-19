<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Settings;
use CipiGui\Screens\Testing\TestableScreen;
use CipiGui\Support\Lang;
use CipiGui\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * 5.0.0 — each account chooses its language (Settings → Profile); before
 * signing in, the browser's is used when the panel has it. A language is one
 * catalog, resources/lang/<code>.json, read by the pages and by __() alike.
 */
class LanguageTest extends TestCase
{
    /** A catalog this test writes, and removes whatever happens. */
    private ?string $catalog = null;

    protected function tearDown(): void
    {
        if ($this->catalog !== null && is_file($this->catalog)) {
            unlink($this->catalog);
            $dir = dirname($this->catalog);
            if (is_dir($dir) && count(scandir($dir)) === 2) {
                rmdir($dir);
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function an_account_chooses_its_language_and_only_one_the_panel_has(): void
    {
        $user = $this->admin();
        $this->actingAs($user);

        TestableScreen::open(Settings::class)->set('locale', 'it')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('it', $user->fresh()->locale);

        TestableScreen::open(Settings::class)->set('locale', 'xx')->call('saveProfile')->assertHasErrors(['locale' => 'in']);
        $this->assertSame('it', $user->fresh()->locale);

        // Empty: the browser's language, or English.
        TestableScreen::open(Settings::class)->set('locale', '')->call('saveProfile')->assertHasNoErrors();
        $this->assertNull($user->fresh()->locale);
    }

    #[Test]
    public function the_language_of_a_page_is_the_accounts_then_the_browsers_then_english(): void
    {
        $this->assertSame('de', $this->propsOf($this->withHeader('Accept-Language', 'xx-XX, de-CH;q=0.9, en;q=0.5')->get('/login'), 'auth/login')['locale']);
        $this->assertSame('nb', $this->propsOf($this->withHeader('Accept-Language', 'no')->get('/login'), 'auth/login')['locale']);
        $this->assertSame('en', $this->propsOf($this->withHeader('Accept-Language', 'xx')->get('/login'), 'auth/login')['locale']);

        $this->actingAs($this->admin(['locale' => 'pl']));
        $props = $this->propsOf($this->withHeader('Accept-Language', 'de')->get('/'), 'dashboard');
        $this->assertSame('pl', $props['locale']);
        $this->assertSame(['code' => 'en', 'name' => 'English'], $props['locales'][0]);
        $this->assertCount(count(Lang::LOCALES), $props['locales']);
    }

    #[Test]
    public function a_catalog_translates_the_pages_and_the_servers_own_texts_and_english_fills_the_gaps(): void
    {
        $this->catalog = Lang::path('mt');
        $this->assertFileDoesNotExist($this->catalog, 'the test writes a catalog of its own');
        @mkdir(dirname($this->catalog), 0755, true);
        file_put_contents($this->catalog, json_encode([
            'Save' => 'Issejvja',
            'These credentials do not match our records.' => 'Dawn il-kredenzjali ma jaqblux.',
            'Profile saved.' => '',
        ], JSON_UNESCAPED_UNICODE));

        $user = $this->admin(['locale' => 'mt']);
        $this->actingAs($user);
        $messages = $this->propsOf($this->get('/'), 'dashboard')['messages'];
        $this->assertSame('Issejvja', $messages['Save']);
        $this->assertArrayNotHasKey('Profile saved.', $messages, 'an empty translation is English');

        // __() reads the same catalog — a host app's own lang/ would come after it.
        app()->setLocale('mt');
        $this->assertSame('Dawn il-kredenzjali ma jaqblux.', __('These credentials do not match our records.'));
        $this->assertSame('Not in the catalog', __('Not in the catalog'));

        // English sends no catalog at all.
        $user->forceFill(['locale' => 'en'])->save();
        $this->actingAs($user->fresh());
        $this->assertSame([], $this->propsOf($this->get('/'), 'dashboard')['messages']);
    }
}
