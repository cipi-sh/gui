<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Screens\Team;
use CipiGui\Models\CipiInvite;
use CipiGui\Services\Access;
use CipiGui\Tests\Fixtures\User;
use CipiGui\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use CipiGui\Screens\Testing\TestableScreen;
use PHPUnit\Framework\Attributes\Test;

class TeamTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*/api/apps' => Http::response(['data' => [
            ['app' => 'shop', 'domain' => 'shop.example.com', 'php' => '8.5', 'engine' => 'mariadb', 'node' => false, 'aliases' => []],
        ]]), '*' => Http::response(['data' => []])]);
    }

    #[Test]
    public function only_admins_open_team_and_connections(): void
    {
        $this->server();
        $this->actingAs($this->member());

        $this->get('/team')->assertForbidden();
        $this->get('/servers')->assertForbidden();
        $props = $this->propsOf($this->get('/'), 'dashboard');
        $this->assertSame([], $props['screen']['data']['servers'], 'no server: the page says there is no access yet');
        $this->assertNotContains('Connections', array_column($props['layout']['nav']['data']['links'], 'label'));
    }

    #[Test]
    public function an_invite_link_creates_an_account_with_its_grants(): void
    {
        $server = $this->server();
        $admin = $this->admin();
        $this->actingAs($admin);

        $component = TestableScreen::open(Team::class)
            ->call('openInvite')
            ->assertSet('appsLoaded', true)
            ->set('inviteLabel', 'Mario — Acme')
            ->set('editorRole', 'user')
            ->set("serverLevels.{$server->id}", '')
            ->set("appGrants.{$server->id}.shop", ['deploy', 'logs'])
            ->call('createInvite')
            ->assertHasNoErrors()
            ->assertPageSays('Invite link ready');

        $invite = CipiInvite::query()->first();
        $link = $component->get('inviteLink');
        $this->assertStringContainsString('/invite/'.$invite->token, $link);
        $this->assertSame('user', $invite->role);
        $this->assertSame([$server->id => ['shop' => ['deploy', 'logs']]], $invite->app_grants);

        auth()->logout();

        $page = $this->propsOf($this->get('/invite/'.$invite->token), 'auth/invite');
        $this->assertTrue($page['usable']);
        $this->assertSame('Mario — Acme', $page['invite']['label']);

        $this->post('/invite/'.$invite->token, [
            'name' => 'Mario', 'email' => 'mario@example.com', 'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
        ])->assertRedirect('/');

        $mario = User::where('email', 'mario@example.com')->first();
        $this->assertSame('user', $mario->role);
        $this->assertSame(['view', 'deploy', 'logs'], Access::appAbilities($mario, $server->id, 'shop'));
        $this->assertNotNull($invite->fresh()->accepted_at);

        auth()->logout();
        $page = $this->propsOf($this->get('/invite/'.$invite->token), 'auth/invite');
        $this->assertFalse($page['usable']);
        $this->assertTrue($page['invite']['accepted']);
    }

    #[Test]
    public function expired_and_unknown_invites_are_refused(): void
    {
        $invite = CipiInvite::create(['token' => str_repeat('x', 48), 'role' => 'user', 'expires_at' => now()->subDay()]);

        $page = $this->propsOf($this->get('/invite/'.$invite->token), 'auth/invite');
        $this->assertFalse($page['usable']);
        $this->assertFalse($page['invite']['accepted']);
        $this->assertTrue(now()->greaterThan($page['invite']['expires_at']));
        $this->post('/invite/'.$invite->token, ['name' => 'A', 'email' => 'a@example.com', 'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!'])
            ->assertRedirect('/invite/'.$invite->token);
        $this->assertNull(User::where('email', 'a@example.com')->first());

        $page = $this->propsOf($this->get('/invite/nope'), 'auth/invite');
        $this->assertNull($page['invite']);
        $this->assertFalse($page['usable']);
    }

    #[Test]
    public function an_admin_cannot_demote_or_remove_themselves(): void
    {
        $admin = $this->admin();
        $other = $this->member();
        $this->actingAs($admin);

        TestableScreen::open(Team::class)
            ->call('openEdit', $admin->id)
            ->set('editorRole', 'user')
            ->call('saveAccess')
            ->assertHasErrors(['editorRole']);
        $this->assertSame('admin', $admin->fresh()->role);

        TestableScreen::open(Team::class)->call('confirmDelete', $admin->id)->assertSet('deleteUserId', null);
        $this->assertNotNull($admin->fresh());

        // Another user can be promoted, and removed.
        TestableScreen::open(Team::class)->call('openEdit', $other->id)->set('editorRole', 'admin')->call('saveAccess')->assertHasNoErrors();
        $this->assertSame('admin', $other->fresh()->role);

        TestableScreen::open(Team::class)->call('confirmDelete', $other->id)->call('deleteUser');
        $this->assertNull(User::find($other->id));
    }
}
