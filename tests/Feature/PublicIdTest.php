<?php

namespace CipiGui\Tests\Feature;

use CipiGui\Models\CipiServer;
use CipiGui\Models\CipiServerGrant;
use CipiGui\Screens\Apps;
use CipiGui\Screens\Dashboard;
use CipiGui\Screens\Servers;
use CipiGui\Screens\ServerManage;
use CipiGui\Screens\Team;
use CipiGui\Screens\Testing\TestableScreen;
use CipiGui\Services\Access;
use CipiGui\Support\PublicId;
use CipiGui\Tests\Fixtures\User;
use CipiGui\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;

/**
 * 5.2.0 — a server and an account are named by their UUID wherever the panel
 * shows them: /server/<uuid>, ?server=<uuid>, what a page sends back. The
 * number stays the key every table joins on, and what was there before keeps
 * working: /server/1 opens the same page at its new address, a number sent by
 * a page loaded before is still read, and a UUID is never cast to a number.
 */
class PublicIdTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['data' => []])]);
    }

    #[Test]
    public function every_server_and_account_has_a_uuid_and_one_from_before_is_given_one(): void
    {
        $server = $this->server();
        $user = $this->admin();
        $this->assertTrue(Str::isUuid((string) $server->uuid));
        $this->assertTrue(Str::isUuid((string) $user->fresh()->uuid), 'an account made by the host app gets one too');
        $this->assertNotSame($server->uuid, $this->server(['name' => 'b', 'url' => 'https://b.example.com'])->uuid);

        // A row from before the column: its UUID the first time it is named, then always the same.
        DB::table('cipi_servers')->where('id', $server->id)->update(['uuid' => null]);
        PublicId::forget();
        $first = PublicId::server($server->id);
        PublicId::forget();
        $this->assertTrue(Str::isUuid((string) $first));
        $this->assertSame($first, PublicId::server($server->id));
        $this->assertSame($first, CipiServer::find($server->id)->uuid);
    }

    #[Test]
    public function a_uuid_is_never_read_as_a_number(): void
    {
        $one = $this->server();
        $this->assertSame($one->id, PublicId::serverId($one->publicId()));
        $this->assertSame($one->id, PublicId::serverId((string) $one->id), 'a number from before');
        $this->assertSame($one->id, PublicId::serverId($one->id));
        // (int) '1e2b…' is 1: it must not be read as the server number 1.
        $this->assertNull(PublicId::serverId('1e2b3c4d-0000-4000-8000-000000000000'));
        $this->assertNull(PublicId::serverId('1; drop'));
        $this->assertNull(PublicId::serverId(['1']));
        $this->assertNull(PublicId::serverId(0));
    }

    #[Test]
    public function the_server_page_is_at_its_uuid_and_its_number_takes_you_there(): void
    {
        $server = $this->server();
        $this->actingAs($this->admin());

        $this->get('/server/'.$server->publicId().'?tab=firewall')->assertOk();
        // A bookmark or a link from before: the same page, at its address now, the query kept.
        $this->get('/server/'.$server->id.'?tab=firewall')
            ->assertRedirect('/server/'.$server->publicId().'?tab=firewall');
        $this->get('/server/'.Str::uuid())->assertForbidden();
    }

    #[Test]
    public function a_number_of_a_server_you_may_not_open_does_not_say_its_uuid(): void
    {
        $prod = $this->server();
        $this->actingAs($this->member());

        $response = $this->get('/server/'.$prod->id);
        $response->assertForbidden();
        $this->assertStringNotContainsString((string) $prod->publicId(), (string) $response->headers->get('Location'));
    }

    #[Test]
    public function the_apps_in_view_of_a_server_by_its_uuid_or_its_number(): void
    {
        $prod = $this->server();
        $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());

        $page = $this->screenOf($this->get('/apps?server='.$prod->publicId()), 'apps');
        $this->assertSame($prod->id, $page['state']['scopeServerId']);
        $this->assertSame($prod->publicId(), $page['urlValues']['scopeServerId'], 'the address shows its UUID');
        $this->assertSame($prod->publicId(), $page['data']['scopeId']);

        $old = $this->screenOf($this->get('/apps?server='.$prod->id), 'apps');
        $this->assertSame($prod->id, $old['state']['scopeServerId'], 'a link from before still narrows the list');
        $this->assertSame($prod->publicId(), $old['urlValues']['scopeServerId'], 'and the address is written with its UUID');

        TestableScreen::open(Apps::class)->call('setScope', $prod->publicId())->assertSet('scopeServerId', $prod->id)
            ->call('setScope', '0')->assertSet('scopeServerId', 0)
            ->call('setScope', '7e57a1b2-0000-4000-8000-000000000000')->assertSet('scopeServerId', 0);
    }

    #[Test]
    public function the_header_switch_takes_a_uuid_or_a_number(): void
    {
        $first = $this->server();
        $second = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());

        $this->from('/server/'.$first->publicId())->post('/servers/switch', ['server_id' => $second->publicId()])
            ->assertRedirect('/server/'.$second->publicId())->assertSessionHas('cipi_gui_server_id', $second->id);
        $this->from('/server/'.$second->publicId())->post('/servers/switch', ['server_id' => $first->id])
            ->assertRedirect('/server/'.$first->publicId());
        $this->post('/servers/switch', ['server_id' => '9e8d7c6b-0000-4000-8000-000000000000'])->assertNotFound();
    }

    #[Test]
    public function the_pages_send_back_uuids_and_are_answered(): void
    {
        $server = $this->server();
        $this->actingAs($this->admin());

        TestableScreen::open(Dashboard::class)->assertListed('servers', ['id' => $server->publicId()])
            ->call('open', $server->publicId(), 'server')->assertRedirect(route('cipi-gui.server-manage', ['serverId' => $server->publicId()]));
        TestableScreen::open(Servers::class)->assertListed('servers', ['id' => $server->publicId()])
            ->call('openEdit', $server->publicId())->assertSet('editingId', $server->id)
            ->call('confirmDelete', $server->publicId())->assertSet('confirmDeleteId', $server->id)
            ->call('confirmDelete', '1a2b3c4d-0000-4000-8000-000000000000')->assertSet('confirmDeleteId', null);
        // A page loaded before 5.2.0 still sends the number.
        TestableScreen::open(Servers::class)->call('openEdit', $server->id)->assertSet('editingId', $server->id);
        TestableScreen::open(ServerManage::class, ['serverId' => $server->id])->assertData('server.id', $server->publicId());
    }

    #[Test]
    public function the_team_names_accounts_and_servers_by_uuid_and_keeps_grants_by_number(): void
    {
        $prod = $this->server();
        $staging = $this->server(['name' => 'staging', 'url' => 'https://staging.example.com']);
        $this->actingAs($this->admin());
        $member = $this->member();
        Access::replaceGrants($member->id, [$prod->id => 'view'], []);

        $page = TestableScreen::open(Team::class)
            ->assertListed('users', ['id' => (string) PublicId::user($member), 'email' => 'mario@cipi.local'])
            ->assertListed('servers', ['id' => $staging->publicId(), 'name' => 'staging'])
            ->call('openEdit', (string) PublicId::user($member))
            ->assertSet('editingUserId', $member->id)
            ->assertSet('serverLevels.'.$prod->publicId(), 'view');

        $page->set('serverLevels.'.$staging->publicId(), 'manage')
            // A key that is neither: left out, never cast — (int) '1abc…' would be server 1.
            ->set('serverLevels', array_merge($page->get('serverLevels'), ['1abcdef0-0000-4000-8000-000000000000' => 'manage']))
            ->call('saveAccess');

        $this->assertEqualsCanonicalizing(
            [[$prod->id, 'view'], [$staging->id, 'manage']],
            CipiServerGrant::query()->where('user_id', $member->id)->get()->map(fn ($g) => [(int) $g->server_id, $g->level])->all(),
        );
        TestableScreen::open(Team::class)->call('confirmDelete', $member->id)->assertSet('deleteUserId', $member->id);
    }

    #[Test]
    public function an_older_page_that_names_a_user_by_number_is_still_read(): void
    {
        $this->actingAs($this->admin());
        $member = User::create(['name' => 'Luigi', 'email' => 'luigi@cipi.local', 'password' => 'secret-password', 'role' => 'user']);

        TestableScreen::open(Team::class)->call('openEdit', $member->id)->assertSet('editingUserId', $member->id)
            ->call('confirmResetTwoFactor', 'not-a-uuid')->assertSet('resetTwoFactorUserId', null);
    }
}
