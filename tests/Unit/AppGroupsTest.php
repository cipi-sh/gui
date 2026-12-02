<?php

namespace CipiGui\Tests\Unit;

use CipiGui\Support\AppGroups;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AppGroupsTest extends TestCase
{
    /** @return array<string, mixed> */
    private function app(string $name, int $server = 1, ?string $of = null, string $branch = 'main'): array
    {
        return ['app' => $name, 'server_id' => $server, 'preview_of' => $of, 'branch' => $branch];
    }

    /**
     * @param  list<array{app: array<string, mixed>, previews: list<array<string, mixed>>}>  $groups
     * @return list<string> "server:app[preview,preview]"
     */
    private function shape(array $groups): array
    {
        return array_map(fn (array $group) => $group['app']['server_id'].':'.$group['app']['app']
            .($group['previews'] !== [] ? '['.implode(',', array_column($group['previews'], 'app')).']' : ''), $groups);
    }

    #[Test]
    public function previews_go_under_the_app_they_are_of_on_the_same_server(): void
    {
        $groups = AppGroups::of([
            $this->app('blog'),
            $this->app('shop'),
            $this->app('shopfixcart', 1, 'shop', 'fix/cart'),
            $this->app('shopfeatx', 1, 'shop', 'feature/x'),
            $this->app('shop', 2),
            $this->app('zeta', 1, 'gone', 'wip'),
        ]);

        // Apps in the order given, previews by branch; a preview whose app is not here is a row of its own.
        $this->assertSame(['1:blog', '1:shop[shopfeatx,shopfixcart]', '2:shop', '1:zeta'], $this->shape($groups));
        $this->assertSame(2, AppGroups::previewCount($groups));
        $this->assertSame([], AppGroups::of([]));
    }

    #[Test]
    public function the_list_has_one_level(): void
    {
        // The preview of a preview, apps that name each other, an app that names itself.
        $this->assertSame(['1:a', '1:c[b]'], $this->shape(AppGroups::of([$this->app('a', 1, 'b'), $this->app('b', 1, 'c'), $this->app('c')])));
        $this->assertSame(['1:a', '1:b'], $this->shape(AppGroups::of([$this->app('a', 1, 'b'), $this->app('b', 1, 'a')])));
        $this->assertSame(['1:a'], $this->shape(AppGroups::of([$this->app('a', 1, 'a')])));
    }

    #[Test]
    public function rows_are_an_app_then_its_previews_marked(): void
    {
        $rows = AppGroups::rows(AppGroups::of([
            $this->app('shop'),
            $this->app('shopa', 1, 'shop', 'a'),
            $this->app('shopb', 1, 'shop', 'b'),
            $this->app('solo') + ['nested' => true, 'has_nested' => true, 'nested_last' => true],
        ]));

        $this->assertSame(['shop', 'shopa', 'shopb', 'solo'], array_column($rows, 'app'));
        $this->assertSame([true, false, false, false], array_column($rows, 'has_nested'));
        $this->assertSame([false, true, true, false], array_column($rows, 'nested'));
        $this->assertSame([false, false, true, false], array_column($rows, 'nested_last'), 'what a server answers cannot mark a row');
    }

    #[Test]
    public function a_search_keeps_a_preview_under_its_app(): void
    {
        $groups = AppGroups::of([
            $this->app('blog'),
            $this->app('shop'),
            $this->app('shopa', 1, 'shop', 'feature/a'),
            $this->app('shopb', 1, 'shop', 'feature/b'),
        ]);
        $has = fn (string $needle) => fn (array $app): bool => str_contains($app['app'].' '.$app['branch'], $needle);

        $this->assertSame(['1:shop[shopa]'], $this->shape(AppGroups::matching($groups, $has('feature/a'))), 'the preview that matches, under its app');
        $this->assertSame(['1:shop[shopa,shopb]'], $this->shape(AppGroups::matching($groups, $has('shop'))), 'an app that matches keeps its previews');
        $this->assertSame(['1:blog'], $this->shape(AppGroups::matching($groups, $has('blog'))));
        $this->assertSame([], AppGroups::matching($groups, $has('nothing')));
    }
}
