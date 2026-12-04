<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\AudioCheck;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckFiles;
use OCA\Mcp\Modules\Check\AudioCheck\Reading\AudioCheckLibraryReader;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\AddPlaylistTrack;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\RenameOwnPlaylist;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\SearchLibrary;
use OCA\Mcp\Modules\Check\AudioCheck\Writing\AudioCheckPlaylistChanges;
use OCP\Files\File;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\ListOwnPlaylists;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckAccess;
use OCA\Mcp\Modules\Check\AudioCheck\AudioCheckModule;
use OCA\Mcp\Modules\Check\AudioCheck\Integration\AudioCheckNativeServices;
use OCA\Mcp\Modules\Check\AudioCheck\Tools\CreateOwnPlaylist;
use OCA\Mcp\Modules\Check\AudioCheck\Reading\AudioCheckPlaylistReader;
use OCA\Mcp\Modules\Check\AudioCheck\Writing\AudioCheckPlaylistWriter;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class AudioCheckPlaylistTest extends TestCase {
    use AssertsReadablePlans;

    public function testListsOnlyPersonalPlaylistSummariesAndConfirmsAnEmptyPlaylistOnce(): void {
        $service = new PlaylistNativeFixture();
        $module = $this->build($service);
        $tool = 'audiocheck_create_own_playlist';
        $arguments = ['name' => ' My playlist '];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        self::assertSame(['name' => 'My playlist', 'ownerUid' => 'alice'], $plan['after']);
        self::assertSame([], $service->playlists);

        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 17, 'name' => 'My playlist', 'isPinned' => false], $result['playlist']);
        self::assertSame(['playlist_id' => 17], $result['operation']['resource_refs']);
        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $service->playlists);
        self::assertSame([$result['playlist']], $module->call('audiocheck_list_own_playlists', [], 'alice')['structuredContent']['items']);

        $service->appEnabled = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testLibrarySearchAndPlaylistEditsRevalidateTheFile(): void {
        $service = new PlaylistNativeFixture();
        $module = $this->build($service);
        $service->createPlaylist('alice', 'Old name');
        $create = $module->call('audiocheck_create_own_playlist', ['name' => 'Another list'], 'alice')['structuredContent'];
        $renameArgs = ['playlistId' => 17, 'name' => ' New name '];
        $rename = $module->call('audiocheck_rename_own_playlist', $renameArgs, 'alice')['structuredContent'];
        $trackArgs = ['playlistId' => 17, 'fileId' => 51];
        $track = $module->call('audiocheck_add_playlist_track', $trackArgs, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            'audiocheck_create_own_playlist' => $create,
            'audiocheck_rename_own_playlist' => $rename,
            'audiocheck_add_playlist_track' => $track,
        ]);
        $results = $module->call('audiocheck_search_library', ['query' => 'song'], 'alice')['structuredContent'];
        self::assertSame([51], array_column($results['items'], 'fileId'));
        self::assertArrayNotHasKey('total', $results);
        self::assertArrayNotHasKey('relPath', $results['items'][0]);

        $renameConfirmation = $renameArgs + [
            'confirm' => true, 'plan_state' => $rename['plan_state'], 'operation_id' => $rename['operation_id'],
        ];
        self::assertSame('New name', $module->call('audiocheck_rename_own_playlist', $renameConfirmation, 'alice')['structuredContent']['playlist']['name']);

        // The rename changes the playlist named in the signed preview. Refresh before approving the track.
        $track = $module->call('audiocheck_add_playlist_track', $trackArgs, 'alice')['structuredContent'];
        $trackConfirmation = $trackArgs + [
            'confirm' => true, 'plan_state' => $track['plan_state'], 'operation_id' => $track['operation_id'],
        ];
        self::assertSame([], $service->playlists[0]['row']['items']);
        $added = $module->call('audiocheck_add_playlist_track', $trackConfirmation, 'alice')['structuredContent'];
        self::assertSame(['playlist_id' => 17, 'file_id' => 51], $added['operation']['resource_refs']);
        self::assertTrue($module->call('audiocheck_add_playlist_track', $trackConfirmation, 'alice')['structuredContent']['operation']['replayed']);
        self::assertCount(1, $service->playlists[0]['row']['items']);

        $service->fileReadable = false;
        self::assertSame([], $module->call('audiocheck_search_library', ['query' => 'song'], 'alice')['structuredContent']['items']);
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $module->call('audiocheck_add_playlist_track', $trackConfirmation, 'alice');
    }

    public function testListsOneStablePageAndDeniesAccessBeforeQuerying(): void {
        $service = new PlaylistNativeFixture();
        $module = $this->build($service);
        foreach ([
            ['id' => 11, 'user_id' => 'alice', 'name' => 'Z pinned', 'is_pinned' => 1],
            ['id' => 13, 'user_id' => 'alice', 'name' => 'A regular', 'is_pinned' => 0],
            ['id' => 12, 'user_id' => 'alice', 'name' => 'A pinned', 'is_pinned' => 1],
        ] as $row) {
            $service->database->dbal->insert('ac_playlists', $row);
        }
        $tool = 'audiocheck_list_own_playlists';
        $first = $module->call($tool, ['limit' => 1], 'alice')['structuredContent'];
        self::assertSame([12], array_column($first['items'], 'id'));
        self::assertSame(1, $first['nextOffset']);
        $second = $module->call($tool, ['limit' => 2, 'offset' => 1], 'alice')['structuredContent'];
        self::assertSame([11, 13], array_column($second['items'], 'id'));
        self::assertFalse($second['hasMore']);
        self::assertSame(2, $service->database->queryCount);

        $service->appEnabled = false;
        try {
            $module->call($tool, [], 'alice');
            self::fail('An account denied by the native app must not list playlists.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        self::assertSame(2, $service->database->queryCount);
    }

    private function build(PlaylistNativeFixture $service): AudioCheckModule {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(AudioCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new AudioCheckNativeServices(static fn (): object => $service);
        $access = new AudioCheckAccess($apps, $users, $native);

        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $database->dbal->executeStatement('CREATE TABLE ac_playlists (id INTEGER PRIMARY KEY, user_id TEXT, name TEXT, is_pinned INTEGER)');
        $database->dbal->insert('ac_playlists', ['id' => 6, 'user_id' => 'bob', 'name' => 'Other playlist', 'is_pinned' => 1]);
        $service->database = $database;
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $reader = new AudioCheckPlaylistReader($access, $db);
        $writerCapability = new AudioCheckPlaylistWriter($access, $native);
        $scope = $this->createStub(FilesAccessGuard::class);
        $scope->method('isVisible')->willReturn(true);
        $service->file = $this->createStub(File::class);
        $service->file->method('getId')->willReturn(51);
        $service->file->method('getName')->willReturn('Song.ogg');
        $service->file->method('getEtag')->willReturn('current');
        $files = new AudioCheckFiles($native, $scope);
        $changes = new AudioCheckPlaylistChanges($access, $native, $files, $db);
        $library = new AudioCheckLibraryReader($access, $native, $files);
        $factories = [
            'audiocheck_list_own_playlists' => static fn () => new ListOwnPlaylists($reader),
            'audiocheck_create_own_playlist' => static fn () => new CreateOwnPlaylist($writer, $writerCapability),
            'audiocheck_search_library' => static fn () => new SearchLibrary($library),
            'audiocheck_rename_own_playlist' => static fn () => new RenameOwnPlaylist($writer, $changes),
            'audiocheck_add_playlist_track' => static fn () => new AddPlaylistTrack($writer, $changes),
        ];
        return new AudioCheckModule($factories, $access);
    }
}

final class PlaylistNativeFixture {
    public SqliteDatabase $database;
    public bool $appEnabled = true;
    public bool $fileReadable = true;
    public File $file;
    public array $playlists = [];

    public function canUseApp(string $uid): bool {
        return $this->appEnabled && $uid === 'alice';
    }

    public function createPlaylist(string $uid, string $name): array {
        $row = ['id' => 17, 'name' => $name, 'isPinned' => false, 'coverFileId' => 22, 'items' => []];
        $this->playlists[] = ['owner' => $uid, 'row' => $row];
        $this->database->dbal->insert('ac_playlists', ['id' => 17, 'user_id' => $uid, 'name' => $name, 'is_pinned' => 0]);
        return $row;
    }

    public function listPlaylists(string $uid): array {
        return array_values(array_column(array_filter($this->playlists, static fn (array $p): bool => $p['owner'] === $uid), 'row'));
    }

    public function resolveReadableFile(string $uid, int $fileId): File {
        if (!$this->fileReadable || $uid !== 'alice' || $fileId !== 51) {
            throw new \RuntimeException('Unavailable synthetic file');
        }
        return $this->file;
    }

    public function listTracks(string $uid, ?string $kind, ?string $query, string $sort, int $page, int $limit): array {
        return ['items' => [
            ['fileId' => 51, 'title' => 'Song', 'durationMs' => 2000, 'relPath' => 'private.ogg'],
            ['fileId' => 52, 'title' => 'Unavailable track'],
        ], 'total' => 2];
    }

    public function updatePlaylist(string $uid, int $id, array $data): array {
        $this->getPlaylist($uid, $id);
        $this->playlists[0]['row']['name'] = $data['name'];
        $this->database->dbal->update('ac_playlists', ['name' => $data['name']], ['id' => $id]);
        return $this->playlists[0]['row'];
    }

    public function addItem(string $uid, int $id, int $fileId): array {
        $this->getPlaylist($uid, $id);
        $this->resolveReadableFile($uid, $fileId);
        $this->playlists[0]['row']['items'][] = ['fileId' => $fileId, 'unavailable' => false];
        return $this->playlists[0]['row'];
    }

    public function getPlaylist(string $uid, int $id): array {
        foreach ($this->listPlaylists($uid) as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }
        throw new \LogicException('Playlist missing in fixture.');
    }
}
