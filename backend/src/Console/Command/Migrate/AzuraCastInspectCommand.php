<?php

declare(strict_types=1);

namespace App\Console\Command\Migrate;

use App\Console\Command\CommandAbstract;
use App\Container\EntityManagerAwareTrait;
use App\Entity\Enums\PlaylistOrders;
use App\Entity\Enums\PlaylistSources;
use App\Entity\Enums\PlaylistTypes;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationPlaylist;
use App\Entity\StationPlaylistFolder;
use App\Entity\StationPlaylistMedia;
use App\Entity\StationSchedule;
use App\Flysystem\StationFilesystems;
use App\Nginx\Nginx;
use App\Radio\Adapters;
use App\Radio\AutoDJ\Queue;
use App\Radio\Configuration;
use App\Sync\Task\CheckMediaTask;
use App\Entity\Repository\StationRepository;
use App\Utilities\Types;
use PDO;
use PDOException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mcast:migrate:azuracast',
    aliases: ['mcast:migrate:azuracast:inspect'],
    description: 'Inspect/import an AzuraCast database and media set into MCast (dry-run by default)'
)]
final class AzuraCastInspectCommand extends CommandAbstract
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationRepository $stationRepo,
        private readonly StationFilesystems $stationFilesystems,
        private readonly CheckMediaTask $checkMediaTask,
        private readonly Queue $queue,
        private readonly Configuration $configuration,
        private readonly Nginx $nginx,
        private readonly Adapters $adapters
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('station', InputArgument::OPTIONAL, 'Target MCast station ID or shortcode');
        $this->addOption('source-dsn', null, InputOption::VALUE_REQUIRED, 'Source PDO DSN, e.g. mysql:host=127.0.0.1;port=3306;dbname=azuracast');
        $this->addOption('source-user', null, InputOption::VALUE_REQUIRED, 'Source DB user', 'azuracast');
        $this->addOption('source-password', null, InputOption::VALUE_REQUIRED, 'Source DB password', '');
        $this->addOption('source-station', null, InputOption::VALUE_REQUIRED, 'Source station shortcode; defaults to the first station');
        $this->addOption('media-source', null, InputOption::VALUE_REQUIRED, 'Path to the source station media directory (inside this container/host)');
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Print the report as JSON');
        $this->addOption('copy-media-to', null, InputOption::VALUE_REQUIRED, 'Copy validated media to this staging directory (no MCast DB writes)');
        $this->addOption('plan-json', null, InputOption::VALUE_REQUIRED, 'Write a machine-readable migration plan to this file');
        $this->addOption('execute', null, InputOption::VALUE_NONE, 'Actually import media/playlists (default is dry-run)');
        $this->addOption('test-rollback', null, InputOption::VALUE_NONE, 'With --execute, write then roll back the DB transaction and remove copied files');
        $this->addOption('path-prefix', null, InputOption::VALUE_REQUIRED, 'Prefix media paths in the target (recommended for tests)');
        $this->addOption('allow-existing', null, InputOption::VALUE_NONE, 'Allow importing into a station that already has media/playlists');
        $this->addOption('create-station', null, InputOption::VALUE_NONE, 'Create the target station when it does not exist');
        $this->addOption('scan-media', null, InputOption::VALUE_NONE, 'Run the MCast media scanner after import');
        $this->addOption('self-test', null, InputOption::VALUE_NONE, 'Run an isolated SQLite fixture self-test and exit');
        $this->addOption('import-users', null, InputOption::VALUE_NONE, 'Import missing users and their non-admin roles');
        $this->addOption('import-history', null, InputOption::VALUE_NONE, 'Import song history rows');
        $this->addOption('include-admin-roles', null, InputOption::VALUE_NONE, 'Also import Super Administrator roles (dangerous)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (Types::bool($input->getOption('self-test'))) {
            return $this->runSelfTest($io);
        }

        $stationArg = Types::stringOrNull($input->getArgument('station'), true);
        if (null === $stationArg) {
            $io->error('Informe a estação de destino.');
            return self::INVALID;
        }
        $target = $this->stationRepo->findByIdentifier($stationArg);
        $createdStation = false;
        if ($target === null && (!Types::bool($input->getOption('create-station')) || !Types::bool($input->getOption('execute')))) {
            $io->error('Target MCast station not found. Use --execute --create-station para criar.');
            return self::FAILURE;
        }

        $dsn = Types::stringOrNull($input->getOption('source-dsn'), true);
        if ($dsn === null) {
            $io->error('Informe --source-dsn.');
            return self::INVALID;
        }

        try {
            $source = new PDO(
                $dsn,
                Types::stringOrNull($input->getOption('source-user'), true) ?? '',
                Types::stringOrNull($input->getOption('source-password'), true) ?? ((string)(getenv('MCAST_SOURCE_PASSWORD') ?: '')),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        } catch (PDOException $e) {
            $io->error('Não foi possível conectar ao banco de origem: ' . $e->getMessage());
            return self::FAILURE;
        }

        try {
            $station = $this->selectSourceStation(
                $source,
                Types::stringOrNull($input->getOption('source-station'), true)
            );
            if (null === $target) {
                $target = $this->createStation($stationArg);
                $createdStation = true;
            }
            if ($createdStation) {
                $target->name = (string)$station['name'];
                $target->timezone = (string)($station['timezone'] ?? 'America/Sao_Paulo');
                $target->description = isset($station['description']) ? (string)$station['description'] : null;
                $target->genre = isset($station['genre']) ? (string)$station['genre'] : null;
                $target->url = isset($station['url']) ? (string)$station['url'] : null;
                $target->enable_requests = (bool)($station['enable_requests'] ?? false);
                $target->request_delay = isset($station['request_delay']) ? (int)$station['request_delay'] : 5;
                $this->em->persist($target);
                $this->em->flush();
            }
            $counts = $this->countSource($source, (int)$station['id']);
            $mediaSource = Types::stringOrNull($input->getOption('media-source'), true);
            $mediaCheck = $this->checkMedia($source, $mediaSource, (int)$station['id']);
        } catch (PDOException $e) {
            $io->error('Erro ao ler o banco de origem: ' . $e->getMessage());
            return self::FAILURE;
        }

        $copyTo = Types::stringOrNull($input->getOption('copy-media-to'), true);
        $copyReport = null;
        if (null !== $copyTo && '' !== $copyTo && null !== $mediaSource) {
            $copyReport = $this->copyMedia($source, $mediaSource, $copyTo, (int)$station['id']);
        }

        $report = [
            'target_station' => ['id' => $target->id, 'name' => $target->name, 'short_name' => $target->short_name],
            'source_station' => ['id' => (int)$station['id'], 'name' => (string)$station['name'], 'short_name' => (string)$station['short_name']],
            'counts' => $counts,
            'media' => $mediaCheck,
            'copy' => $copyReport,
            'warnings' => [],
        ];
        if (null === $mediaSource) {
            $report['warnings'][] = 'Nenhum --media-source informado; os arquivos não foram validados.';
        }
        if (($mediaCheck['missing'] ?? 0) > 0) {
            $report['warnings'][] = $mediaCheck['missing'] . ' arquivo(s) de mídia não encontrados no caminho de origem.';
        }
        if (($target->short_name ?? '') === ($station['short_name'] ?? '')) {
            $report['warnings'][] = 'A estação de origem tem o mesmo shortcode da estação de destino.';
        }

        $execute = Types::bool($input->getOption('execute'));
        $testRollback = Types::bool($input->getOption('test-rollback'));
        if ($execute) {
            $prefix = Types::stringOrNull($input->getOption('path-prefix'), true) ?? '';
            $allowExisting = Types::bool($input->getOption('allow-existing'));
            if ('' === trim($prefix) && !$allowExisting) {
                $existingMedia = (int)$this->em->getConnection()->fetchOne(
                    'SELECT COUNT(*) FROM station_media WHERE storage_location_id = ?',
                    [$target->media_storage_location->id]
                );
                if ($existingMedia > 0) {
                    $io->error('A estação de destino já tem mídias. Use --path-prefix para teste ou --allow-existing para importação real.');
                    return self::FAILURE;
                }
            }
            try {
                $import = $this->importSource(
                    $source,
                    (int)$station['id'],
                    $target,
                    $mediaSource,
                    $prefix,
                    $testRollback,
                    Types::bool($input->getOption('import-users')),
                    Types::bool($input->getOption('include-admin-roles')),
                    Types::bool($input->getOption('scan-media')),
                    Types::bool($input->getOption('import-history')),
                    Types::bool($input->getOption('allow-existing'))
                );
            } catch (\Throwable $e) {
                if ($createdStation) {
                    $this->deleteStation($target);
                }
                throw $e;
            }
            $report['import'] = $import;
            $sourceEnabled = !array_key_exists('is_enabled', $station) || (bool)$station['is_enabled'];
            if (!$testRollback && $sourceEnabled && $target->is_enabled) {
                try {
                    $report['import']['station_started'] = $this->startImportedStation($target);
                } catch (\Throwable $e) {
                    $report['import']['station_started'] = false;
                    $report['warnings'][] = 'Auto-start after migration failed: ' . $e->getMessage();
                }
            }
        }

        $planPath = Types::stringOrNull($input->getOption('plan-json'), true);
        if (null !== $planPath && '' !== $planPath) {
            $plan = $this->buildPlan($source, (int)$station['id'], $report);
            if (false === file_put_contents($planPath, (string)json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
                $io->error('Não foi possível gravar o plano em ' . $planPath);
                return self::FAILURE;
            }
            $report['plan_file'] = $planPath;
        }

        if (Types::bool($input->getOption('json'))) {
            $output->writeln((string)json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }

        $io->title($execute ? 'MCast — migração AzuraCast' : 'MCast — inspeção de migração AzuraCast (somente leitura)');
        $io->definitionList(
            ['Estação de destino' => $target->name . ' (' . $target->short_name . ')'],
            ['Estação de origem' => $station['name'] . ' (' . $station['short_name'] . ')'],
            ['Músicas' => $counts['media']],
            ['Playlists' => $counts['playlists']],
            ['Pastas de playlist' => $counts['playlist_folders']],
            ['Vínculos playlist/mídia' => $counts['playlist_media']],
            ['Agendamentos' => $counts['schedules']],
            ['Usuários do chat/ouvintes' => $counts['users']],
            ['Arquivos verificados' => $mediaCheck['checked']],
            ['Arquivos ausentes' => $mediaCheck['missing']],
            ['Tamanho total (bytes)' => $mediaCheck['bytes']],
            ['Mídias copiadas para staging' => $copyReport['copied'] ?? 0],
            ['Importação' => isset($report['import']) ? ($report['import']['mode'] . ': ' . $report['import']['media'] . ' mídia(s), ' . $report['import']['playlists'] . ' playlist(s), ' . ($report['import']['users'] ?? 0) . ' usuário(s)') : 'dry-run'],
            ['Scanner pós-importação' => isset($report['import']['scan']) ? (($report['import']['scan']['created'] ?? 0) + ($report['import']['scan']['updated'] ?? 0)) . ' arquivo(s) processado(s)' : 'não executado'],
            ['Histórico importado' => $report['import']['history'] ?? 0],
        );
        if (!empty($report['warnings'])) {
            $io->warning($report['warnings']);
        }
        if ($execute) {
            $io->success($testRollback
                ? 'Importação de teste concluída e transação revertida.'
                : 'Importação concluída.');
        } else {
            $io->success('Dry-run concluído; nada foi gravado no MCast.');
        }

        return (($mediaCheck['missing'] ?? 0) > 0) ? self::FAILURE : self::SUCCESS;
    }

    private function deleteStation(\App\Entity\Station $station): void
    {
        $base = $station->radio_base_dir;
        try {
            $storages = [$station->media_storage_location, $station->recordings_storage_location, $station->podcasts_storage_location];
            $this->em->remove($station);
            $this->em->flush();
            foreach ($storages as $storage) {
                $this->em->remove($storage);
            }
            $this->em->flush();
        } catch (\Throwable) {
        }
        if ('' !== $base && is_dir($base)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($base);
        }
    }

    private function createStation(string $shortName): \App\Entity\Station
    {
        $station = new \App\Entity\Station();
        $station->name = $shortName;
        $station->short_name = $shortName;
        $station->timezone = 'America/Sao_Paulo';
        $station->is_enabled = true;
        $fc = $station->frontend_config;
        $fc->ensurePasswordsAreSet();
        $station->frontend_config = $fc;
        $station->ensureDirectoriesExist();
        foreach ([$station->media_storage_location, $station->recordings_storage_location, $station->podcasts_storage_location] as $storageLocation) {
            $this->em->persist($storageLocation);
        }
        $this->em->persist($station);
        $this->em->flush();
        return $station;
    }

    /** @return array<string, mixed> */
    private function importSource(
        PDO $source,
        int $stationId,
        \App\Entity\Station $target,
        ?string $mediaSource,
        string $prefix,
        bool $testRollback,
        bool $importUsers,
        bool $includeAdminRoles,
        bool $scanMedia,
        bool $importHistory,
        bool $allowExisting = false
    ): array {
        if (null === $mediaSource || '' === $mediaSource) {
            throw new \RuntimeException('Informe --media-source para importar.');
        }
        $prefix = trim(str_replace('\\', '/', $prefix), '/');
        if ('' !== $prefix) {
            $prefix .= '/';
        }

        $conn = $this->em->getConnection();

        // Hydrate station metadata & frontend_config passwords/port from source station (preserving origin credentials).
        $srcStationStmt = $source->prepare('SELECT name, description, timezone, frontend_config, backend_config FROM station WHERE id = ?');
        $srcStationStmt->execute([$stationId]);
        $srcStationRow = $srcStationStmt->fetch();
        if (is_array($srcStationRow)) {
            if (!empty($srcStationRow['name'])) {
                $target->name = (string)$srcStationRow['name'];
            }
            if (isset($srcStationRow['description'])) {
                $target->description = (string)$srcStationRow['description'];
            }
            if (!empty($srcStationRow['timezone'])) {
                $target->timezone = (string)$srcStationRow['timezone'];
            }
            $srcFc = json_decode((string)($srcStationRow['frontend_config'] ?? ''), true);
            $fc = $target->frontend_config;
            if (is_array($srcFc)) {
                foreach (['source_pw', 'admin_pw', 'relay_pw', 'streamer_pw', 'custom_config', 'allowed_ips', 'banned_ips', 'banned_user_agents', 'sc_license_id', 'sc_user_id'] as $k) {
                    if (isset($srcFc[$k]) && $srcFc[$k] !== '') {
                        $fc->$k = (string)$srcFc[$k];
                    }
                }
                if (isset($srcFc['port']) && (int)$srcFc['port'] > 0) {
                    $fc->port = (int)$srcFc['port'];
                }
                if (isset($srcFc['max_listeners']) && $srcFc['max_listeners'] !== null) {
                    $fc->max_listeners = (int)$srcFc['max_listeners'];
                }
            }
            $fc->ensurePasswordsAreSet();
            $target->frontend_config = $fc;

            $srcBc = json_decode((string)($srcStationRow['backend_config'] ?? ''), true);
            if (is_array($srcBc)) {
                $bc = $target->backend_config;
                if (array_key_exists('duplicate_prevention_artist_time_range', $srcBc)) {
                    $bc->duplicate_prevention_artist_time_range = (int)$srcBc['duplicate_prevention_artist_time_range'];
                }
                if (array_key_exists('duplicate_prevention_time_range', $srcBc)) {
                    $bc->duplicate_prevention_time_range = (int)$srcBc['duplicate_prevention_time_range'];
                }
                $target->backend_config = $bc;
            }
            $this->em->persist($target);
        }
        $fs = $this->stationFilesystems->getMediaFilesystem($target);
        $createdFiles = [];
        $mediaMap = [];
        $playlistMap = [];
        $counts = ['mode' => $testRollback ? 'TEST_ROLLBACK' : 'EXECUTE', 'media' => 0, 'playlists' => 0, 'folders' => 0, 'links' => 0, 'schedules' => 0];

        // Cheap preflight: require enough free space before copying any file.
        [$mediaWhere, $mediaParams] = $this->mediaWhere($source, $stationId);
        $sizeStmt = $source->prepare('SELECT COALESCE(SUM(size), 0) FROM station_media WHERE ' . $mediaWhere);
        $sizeStmt->execute($mediaParams);
        $requiredBytes = (int)$sizeStmt->fetchColumn();
        $freeBytes = @disk_free_space($target->media_storage_location->path);
        if (false !== $freeBytes && $freeBytes < ($requiredBytes * 1.25)) {
            throw new \RuntimeException(sprintf(
                'Espaço insuficiente: necessário ~%s, livre %s.',
                number_format($requiredBytes * 1.25, 0, ',', '.'),
                number_format((float)$freeBytes, 0, ',', '.')
            ));
        }

        $conn->beginTransaction();
        try {
            [$mediaWhere, $mediaParams] = $this->mediaWhere($source, $stationId);
            $mediaStmt = $source->prepare('SELECT * FROM station_media WHERE ' . $mediaWhere . ' ORDER BY path ASC');
            $mediaStmt->execute($mediaParams);
            $realMediaRoot = realpath($mediaSource);
            while ($row = $mediaStmt->fetch()) {
                $rawPath = str_replace('\\', '/', (string)$row['path']);
                if (str_contains($rawPath, "\0") || preg_match('#(^|/)\.\.(/|$)#', $rawPath)) {
                    throw new \RuntimeException('Caminho de mídia inválido no dump: ' . $rawPath);
                }
                $cleanRel = ltrim($rawPath, '/');
                $relative = $prefix . $cleanRel;
                $srcPath = rtrim($mediaSource, '/') . '/' . $cleanRel;
                $realSrc = realpath($srcPath);
                if (false === $realSrc || false === $realMediaRoot || !str_starts_with($realSrc, $realMediaRoot . DIRECTORY_SEPARATOR) || !is_file($realSrc)) {
                    throw new \RuntimeException('Mídia ausente ou fora da pasta de origem: ' . $row['path']);
                }
                $alreadyExists = $fs->fileExists($relative);
                if ($alreadyExists && !$allowExisting) {
                    throw new \RuntimeException('Destino já existe: ' . $relative);
                }
                if (!$alreadyExists) {
                    $parent = dirname($relative);
                    if ('.' !== $parent) {
                        $fs->createDirectory($parent);
                    }
                    $stream = fopen($srcPath, 'rb');
                    if (false === $stream) {
                        throw new \RuntimeException('Não foi possível abrir: ' . $srcPath);
                    }
                    try {
                        $fs->writeStream($relative, $stream);
                    } finally {
                        fclose($stream);
                    }
                    $createdFiles[] = $relative;
                }

                $media = new StationMedia($target->media_storage_location, $relative);
                $media->title = isset($row['title']) ? (string)$row['title'] : null;
                $media->artist = isset($row['artist']) ? (string)$row['artist'] : null;
                $media->album = isset($row['album']) ? (string)$row['album'] : null;
                $media->genre = isset($row['genre']) ? (string)$row['genre'] : null;
                $media->length = (float)($row['length'] ?? 0);
                $media->size = (int)($row['size'] ?? filesize($srcPath));
                $media->mtime = 0;
                $media->updateMetaFields();
                $this->em->persist($media);
                $this->em->flush();
                $mediaMap[(int)$row['id']] = $media;
                $counts['media']++;
            }

            $plStmt = $source->prepare('SELECT * FROM station_playlists WHERE station_id = ? ORDER BY id ASC');
            $plStmt->execute([$stationId]);
            while ($row = $plStmt->fetch()) {
                $playlist = new StationPlaylist($target);
                $playlist->name = ($testRollback ? 'MIGTEST ' : '') . (string)$row['name'];
                $playlist->type = PlaylistTypes::tryFrom((string)($row['type'] ?? '')) ?? PlaylistTypes::Standard;
                $playlist->source = PlaylistSources::tryFrom((string)($row['source'] ?? '')) ?? PlaylistSources::Songs;
                $playlist->order = PlaylistOrders::tryFrom((string)($row['order'] ?? $row['playback_order'] ?? '')) ?? PlaylistOrders::Shuffle;
                $playlist->weight = (int)($row['weight'] ?? 3);
                $playlist->is_enabled = (bool)($row['is_enabled'] ?? true);
                $playlist->is_jingle = (bool)($row['is_jingle'] ?? false);
                $playlist->avoid_duplicates = (bool)($row['avoid_duplicates'] ?? false);
                $playlist->include_in_requests = (bool)($row['include_in_requests'] ?? true);
                $playlist->include_in_on_demand = (bool)($row['include_in_on_demand'] ?? false);
                $playlist->play_per_songs = (int)($row['play_per_songs'] ?? 0);
                $playlist->play_per_minutes = (int)($row['play_per_minutes'] ?? 0);
                $playlist->play_per_hour_minute = (int)($row['play_per_hour_minute'] ?? 0);
                if (isset($row['category']) && in_array($row['category'], ['music', 'program', 'jingle', 'commercial'], true)) {
                    $playlist->category = (string)$row['category'];
                }
                $this->em->persist($playlist);
                $this->em->flush();
                $playlistMap[(int)$row['id']] = $playlist;
                $counts['playlists']++;
            }

            if ($this->tableExists($source, 'station_playlist_folders')) {
                $fStmt = $source->prepare('SELECT f.* FROM station_playlist_folders f INNER JOIN station_playlists p ON p.id = f.playlist_id WHERE p.station_id = ?');
                $fStmt->execute([$stationId]);
                while ($row = $fStmt->fetch()) {
                    $playlist = $playlistMap[(int)$row['playlist_id']] ?? null;
                    if (!$playlist) continue;
                    $folder = new StationPlaylistFolder($target, $playlist, (string)$row['path']);
                    $this->em->persist($folder);
                    $counts['folders']++;
                }
            }

            if ($this->tableExists($source, 'station_playlist_media')) {
                $mStmt = $source->prepare('SELECT pm.* FROM station_playlist_media pm INNER JOIN station_playlists p ON p.id = pm.playlist_id WHERE p.station_id = ?');
                $mStmt->execute([$stationId]);
                while ($row = $mStmt->fetch()) {
                    $playlist = $playlistMap[(int)$row['playlist_id']] ?? null;
                    $media = $mediaMap[(int)$row['media_id']] ?? null;
                    if (!$playlist || !$media) continue;
                    $link = new StationPlaylistMedia($playlist, $media);
                    $link->weight = (int)($row['weight'] ?? 0);
                    $this->em->persist($link);
                    $counts['links']++;
                }
            }

            if ($importHistory && $this->tableExists($source, 'song_history')) {
                $hStmt = $source->prepare('SELECT * FROM song_history WHERE station_id = ? ORDER BY id ASC');
                $hStmt->execute([$stationId]);
                $counts['history'] = 0;
                while ($row = $hStmt->fetch()) {
                    $media = $mediaMap[(int)($row['media_id'] ?? 0)] ?? null;
                    if (!$media) {
                        continue;
                    }
                    $this->em->getConnection()->insert('song_history', [
                        'song_id' => (string)($row['song_id'] ?? ''),
                        'station_id' => $target->id,
                        'timestamp_start' => (string)($row['timestamp_start'] ?? date('Y-m-d H:i:s')),
                        'listeners_start' => $row['listeners_start'] ?? null,
                        'timestamp_end' => $row['timestamp_end'] ?? null,
                        'listeners_end' => $row['listeners_end'] ?? null,
                        'delta_total' => (int)($row['delta_total'] ?? 0),
                        'delta_positive' => (int)($row['delta_positive'] ?? 0),
                        'delta_negative' => (int)($row['delta_negative'] ?? 0),
                        'delta_points' => $row['delta_points'] ?? null,
                        'playlist_id' => isset($row['playlist_id'], $playlistMap[(int)$row['playlist_id']]) ? $playlistMap[(int)$row['playlist_id']]->id : null,
                        'request_id' => null,
                        'unique_listeners' => $row['unique_listeners'] ?? null,
                        'media_id' => $media->id,
                        'duration' => $row['duration'] ?? null,
                        'streamer_id' => null,
                        'text' => $row['text'] ?? null,
                        'artist' => $row['artist'] ?? null,
                        'title' => $row['title'] ?? null,
                        'album' => $row['album'] ?? null,
                        'is_visible' => (int)($row['is_visible'] ?? 1),
                        'playlist_chain' => $row['playlist_chain'] ?? null,
                    ]);
                    $counts['history']++;
                }
            }

            if ($this->tableExists($source, 'station_schedules')) {
                $sStmt = $source->prepare('SELECT s.* FROM station_schedules s INNER JOIN station_playlists p ON p.id = s.playlist_id WHERE p.station_id = ?');
                $sStmt->execute([$stationId]);
                while ($row = $sStmt->fetch()) {
                    $playlist = $playlistMap[(int)$row['playlist_id']] ?? null;
                    if (!$playlist) continue;
                    $schedule = new StationSchedule($playlist);
                    $schedule->start_time = (int)($row['start_time'] ?? 0);
                    $schedule->end_time = (int)($row['end_time'] ?? 0);
                    $schedule->start_date = $row['start_date'] ?? null;
                    $schedule->end_date = $row['end_date'] ?? null;
                    $schedule->days = array_map('intval', array_filter(explode(',', (string)($row['days'] ?? ''))));
                    $this->em->persist($schedule);
                    $counts['schedules']++;
                }
            }

            if ($this->tableExists($source, 'station_mounts')) {
                $existingMounts = [];
                foreach ($this->em->getRepository(\App\Entity\StationMount::class)->findBy(['station' => $target]) as $emount) {
                    $existingMounts[(string)$emount->name] = $emount;
                }
                $mStmt = $source->prepare('SELECT * FROM station_mounts WHERE station_id = ? ORDER BY id ASC');
                $mStmt->execute([$stationId]);
                $counts['mounts'] = 0;
                while ($row = $mStmt->fetch()) {
                    $mountName = trim((string)($row['name'] ?? '/radio.mp3')) ?: '/radio.mp3';
                    $mount = $existingMounts[$mountName] ?? new \App\Entity\StationMount($target);
                    $mount->name = $mountName;
                    if (array_key_exists('display_name', $row)) {
                        $mount->display_name = $row['display_name'] !== null ? (string)$row['display_name'] : null;
                    }
                    $mount->is_default = (bool)($row['is_default'] ?? false);
                    $mount->enable_autodj = (bool)($row['enable_autodj'] ?? true);
                    $fmt = \App\Radio\Enums\StreamFormats::tryFrom((string)($row['autodj_format'] ?? 'mp3'))
                        ?? \App\Radio\Enums\StreamFormats::Mp3;
                    $mount->autodj_format = $fmt;
                    $mount->autodj_bitrate = (int)($row['autodj_bitrate'] ?? 128) ?: 128;
                    if (array_key_exists('is_public', $row)) {
                        $mount->is_public = (bool)$row['is_public'];
                    }
                    if (array_key_exists('is_visible_on_public_pages', $row)) {
                        $mount->is_visible_on_public_pages = (bool)$row['is_visible_on_public_pages'];
                    }
                    $this->em->persist($mount);
                    $existingMounts[$mountName] = $mount;
                    $counts['mounts']++;
                }
            }

            $this->em->flush();

            if ($this->tableExists($source, 'podcast')) {
                $podCounts = $this->importPodcasts($source, $target, $stationId);
                $counts['podcasts'] = $podCounts['podcasts'];
                $counts['podcast_episodes'] = $podCounts['episodes'];
            }

            if ($importUsers) {
                $userImport = $this->importUsers($source, $target, $includeAdminRoles);
                $counts['users'] = (int)($userImport['imported'] ?? 0);
                $counts['user_details'] = $userImport;
            }

            if ($testRollback) {
                $conn->rollBack();
                $counts['mode'] = 'TEST_ROLLBACK_OK';
            } else {
                $conn->commit();
            }
        } catch (\Throwable $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }
            foreach ($createdFiles as $file) {
                try { $fs->delete($file); } catch (\Throwable) {}
            }
            throw $e;
        }

        if (!$testRollback && $scanMedia) {
            try {
                $counts['scan'] = $this->checkMediaTask->importMusic($target->media_storage_location, false) ?? [];
            } catch (\Throwable $scanErr) {
                // DB is already committed; do NOT delete committed media files on scanner failure.
                $counts['scan_error'] = $scanErr->getMessage();
            }
        }

        if ($testRollback) {
            foreach ($createdFiles as $file) {
                try { $fs->delete($file); } catch (\Throwable) {}
            }
        }
        return $counts;
    }

    /** @return array{imported: int, skipped: int, roles: int, admin_roles_skipped: int} */
    /**
     * @return array{podcasts: int, episodes: int}
     */
    private function importPodcasts(PDO $source, \App\Entity\Station $target, int $sourceStationId): array
    {
        $conn = $this->em->getConnection();

        // Hydrate station metadata & frontend_config passwords/port from source station (preserving origin credentials).
        $srcStationStmt = $source->prepare('SELECT name, description, timezone, frontend_config, backend_config FROM station WHERE id = ?');
        $srcStationStmt->execute([$stationId]);
        $srcStationRow = $srcStationStmt->fetch();
        if (is_array($srcStationRow)) {
            if (!empty($srcStationRow['name'])) {
                $target->name = (string)$srcStationRow['name'];
            }
            if (isset($srcStationRow['description'])) {
                $target->description = (string)$srcStationRow['description'];
            }
            if (!empty($srcStationRow['timezone'])) {
                $target->timezone = (string)$srcStationRow['timezone'];
            }
            $srcFc = json_decode((string)($srcStationRow['frontend_config'] ?? ''), true);
            $fc = $target->frontend_config;
            if (is_array($srcFc)) {
                foreach (['source_pw', 'admin_pw', 'relay_pw', 'streamer_pw', 'custom_config', 'allowed_ips', 'banned_ips', 'banned_user_agents', 'sc_license_id', 'sc_user_id'] as $k) {
                    if (isset($srcFc[$k]) && $srcFc[$k] !== '') {
                        $fc->$k = (string)$srcFc[$k];
                    }
                }
                if (isset($srcFc['port']) && (int)$srcFc['port'] > 0) {
                    $fc->port = (int)$srcFc['port'];
                }
                if (isset($srcFc['max_listeners']) && $srcFc['max_listeners'] !== null) {
                    $fc->max_listeners = (int)$srcFc['max_listeners'];
                }
            }
            $fc->ensurePasswordsAreSet();
            $target->frontend_config = $fc;

            $srcBc = json_decode((string)($srcStationRow['backend_config'] ?? ''), true);
            if (is_array($srcBc)) {
                $bc = $target->backend_config;
                if (array_key_exists('duplicate_prevention_artist_time_range', $srcBc)) {
                    $bc->duplicate_prevention_artist_time_range = (int)$srcBc['duplicate_prevention_artist_time_range'];
                }
                if (array_key_exists('duplicate_prevention_time_range', $srcBc)) {
                    $bc->duplicate_prevention_time_range = (int)$srcBc['duplicate_prevention_time_range'];
                }
                $target->backend_config = $bc;
            }
            $this->em->persist($target);
        }
        $podcastsImported = 0;
        $episodesImported = 0;
        $podcastStorageId = $target->podcasts_storage_location?->id;
        if (null === $podcastStorageId) {
            return ['podcasts' => 0, 'episodes' => 0];
        }

        // Source podcasts can be linked either by storage_location_id or station_id depending on AzuraCast version.
        $srcPodStorageId = null;
        if ($this->tableExists($source, 'station')) {
            $stStmt = $source->prepare('SELECT podcasts_storage_location_id FROM station WHERE id = ?');
            $stStmt->execute([$sourceStationId]);
            $val = $stStmt->fetchColumn();
            if (false !== $val && null !== $val) {
                $srcPodStorageId = (int)$val;
            }
        }

        $pRows = [];
        if (null !== $srcPodStorageId) {
            $pStmt = $source->prepare('SELECT * FROM podcast WHERE storage_location_id = ?');
            $pStmt->execute([$srcPodStorageId]);
            $pRows = $pStmt->fetchAll() ?: [];
        }
        if ([] === $pRows) {
            try {
                $pStmt = $source->prepare('SELECT * FROM podcast WHERE station_id = ?');
                $pStmt->execute([$sourceStationId]);
                $pRows = $pStmt->fetchAll() ?: [];
            } catch (\Throwable) {
                $pRows = [];
            }
        }

        $importedPodcastIds = [];
        foreach ($pRows as $row) {
            $podId = (string)($row['id'] ?? '');
            if ('' === $podId) {
                continue;
            }
            $exists = (int)$conn->fetchOne('SELECT COUNT(*) FROM podcast WHERE id = ?', [$podId]);
            if ($exists > 0) {
                $importedPodcastIds[] = $podId;
                continue;
            }
            $conn->insert('podcast', [
                'id' => $podId,
                'storage_location_id' => $podcastStorageId,
                'source' => (string)($row['source'] ?? 'manual'),
                'playlist_id' => null,
                'playlist_auto_publish' => (int)($row['playlist_auto_publish'] ?? 0),
                'title' => (string)($row['title'] ?? 'Podcast'),
                'link' => $row['link'] ?? null,
                'description' => (string)($row['description'] ?? ''),
                'description_short' => (string)($row['description_short'] ?? ''),
                'is_enabled' => (int)($row['is_enabled'] ?? 1),
                'branding_config' => $row['branding_config'] ?? null,
                'language' => (string)($row['language'] ?? 'en'),
                'author' => $row['author'] ?? null,
                'email' => $row['email'] ?? null,
                'art_updated_at' => (int)($row['art_updated_at'] ?? 0),
                'is_published' => (int)($row['is_published'] ?? 1),
            ]);
            $importedPodcastIds[] = $podId;
            $podcastsImported++;
        }

        if ([] !== $importedPodcastIds && $this->tableExists($source, 'podcast_category')) {
            $cStmt = $source->prepare('SELECT * FROM podcast_category WHERE podcast_id = ?');
            foreach ($importedPodcastIds as $podId) {
                $cStmt->execute([$podId]);
                while ($cRow = $cStmt->fetch()) {
                    $conn->insert('podcast_category', [
                        'podcast_id' => $podId,
                        'category' => (string)($cRow['category'] ?? ''),
                    ]);
                }
            }
        }

        if ([] !== $importedPodcastIds && $this->tableExists($source, 'podcast_episode')) {
            $eStmt = $source->prepare('SELECT * FROM podcast_episode WHERE podcast_id = ?');
            foreach ($importedPodcastIds as $podId) {
                $eStmt->execute([$podId]);
                while ($eRow = $eStmt->fetch()) {
                    $epId = (string)($eRow['id'] ?? '');
                    if ('' === $epId) {
                        continue;
                    }
                    $epExists = (int)$conn->fetchOne('SELECT COUNT(*) FROM podcast_episode WHERE id = ?', [$epId]);
                    if ($epExists > 0) {
                        continue;
                    }
                    $conn->insert('podcast_episode', [
                        'id' => $epId,
                        'podcast_id' => $podId,
                        'playlist_media_id' => null,
                        'title' => (string)($eRow['title'] ?? 'Episode'),
                        'link' => $eRow['link'] ?? null,
                        'description' => (string)($eRow['description'] ?? ''),
                        'description_short' => (string)($eRow['description_short'] ?? ''),
                        'explicit' => (int)($eRow['explicit'] ?? 0),
                        'season_number' => $eRow['season_number'] ?? null,
                        'episode_number' => $eRow['episode_number'] ?? null,
                        'created_at' => (int)($eRow['created_at'] ?? time()),
                        'publish_at' => (int)($eRow['publish_at'] ?? time()),
                        'art_updated_at' => (int)($eRow['art_updated_at'] ?? 0),
                    ]);
                    $episodesImported++;
                }
            }
        }

        return ['podcasts' => $podcastsImported, 'episodes' => $episodesImported];
    }

    private function importUsers(PDO $source, \App\Entity\Station $target, bool $includeAdminRoles): array
    {
        $out = ['imported' => 0, 'skipped' => 0, 'roles' => 0, 'admin_roles_skipped' => 0];
        $table = $this->tableExists($source, 'users') ? 'users' : ($this->tableExists($source, 'user') ? 'user' : null);
        if (null === $table) {
            return $out;
        }
        $idCol = $this->hasColumn($source, $table, 'id') ? 'id' : 'uid';
        $db = $this->em->getConnection();

        $roleRows = [];
        if ($this->tableExists($source, 'role') && $this->tableExists($source, 'user_has_role')) {
            $stmt = $source->query("SELECT uhr.user_id, r.name FROM user_has_role uhr INNER JOIN role r ON r.id = uhr.role_id");
            while ($row = $stmt->fetch()) {
                $roleRows[(int)$row['user_id']][] = (string)$row['name'];
            }
        }
        $targetRoles = [];
        foreach ($db->fetchAllAssociative('SELECT id, name FROM role') as $role) {
            $targetRoles[(string)$role['name']] = (int)$role['id'];
        }

        $stmt = $source->query("SELECT * FROM {$table} ORDER BY {$idCol} ASC");
        while ($row = $stmt->fetch()) {
            $email = mb_strtolower(trim((string)($row['email'] ?? '')), 'UTF-8');
            if ('' === $email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out['skipped']++;
                continue;
            }
            $existing = $db->fetchOne('SELECT id FROM users WHERE email = ?', [$email]);
            if (false !== $existing && null !== $existing) {
                $out['skipped']++;
                continue;
            }
            $db->insert('users', [
                'email' => $email,
                'auth_password' => (string)($row['auth_password'] ?? ''),
                'name' => isset($row['name']) ? (string)$row['name'] : null,
                'locale' => $row['locale'] ?? null,
                'created_at' => (int)($row['created_at'] ?? time()),
                'updated_at' => (int)($row['updated_at'] ?? time()),
                'two_factor_secret' => null,
                'show_24_hour_time' => isset($row['show_24_hour_time']) ? (int)$row['show_24_hour_time'] : null,
            ]);
            $userId = (int)$db->lastInsertId();
            $out['imported']++;

            foreach ($roleRows[(int)$row[$idCol]] ?? [] as $roleName) {
                $isAdmin = in_array($roleName, ['Super Administrator', 'Administrator'], true);
                if ($isAdmin && !$includeAdminRoles) {
                    $out['admin_roles_skipped']++;
                    continue;
                }
                if (isset($targetRoles[$roleName])) {
                    $db->insert('user_has_role', [
                        'user_id' => $userId,
                        'role_id' => $targetRoles[$roleName],
                    ]);
                    $out['roles']++;
                }
            }
        }
        return $out;
    }

    /** @return array{copied: int, skipped: int, bytes: int} */
    private function copyMedia(PDO $db, string $sourceDir, string $destDir, int $stationId): array
    {
        $out = ['copied' => 0, 'skipped' => 0, 'bytes' => 0];
        [$where, $params] = $this->mediaWhere($db, $stationId);
        $stmt = $db->prepare('SELECT path FROM station_media WHERE ' . $where . ' ORDER BY path ASC');
        $stmt->execute($params);
        $realSourceRoot = realpath($sourceDir);
        while ($row = $stmt->fetch()) {
            $rawPath = (string)$row['path'];
            if (str_contains($rawPath, "\0") || preg_match('#(^|/)\.\.(/|$)#', str_replace('\\', '/', $rawPath))) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', $rawPath), '/');
            $source = rtrim($sourceDir, '/') . '/' . $relative;
            $realSource = realpath($source);
            if ($realSource === false || $realSourceRoot === false || !str_starts_with($realSource, $realSourceRoot . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $dest = rtrim($destDir, '/') . '/' . $relative;
            if (!is_file($source)) {
                continue;
            }
            $parent = dirname($dest);
            if (!is_dir($parent) && !@mkdir($parent, 0775, true) && !is_dir($parent)) {
                throw new \RuntimeException('Não foi possível criar o diretório de staging: ' . $parent);
            }
            if (is_file($dest) && filesize($dest) === filesize($source)) {
                $out['skipped']++;
                continue;
            }
            if (!@copy($source, $dest)) {
                throw new \RuntimeException('Falha ao copiar mídia para staging: ' . $relative);
            }
            $out['copied']++;
            $out['bytes'] += (int)filesize($dest);
        }
        return $out;
    }

    /** @return array<string, mixed> */
    private function buildPlan(PDO $db, int $stationId, array $report): array
    {
        $plan = ['station' => $report['source_station'], 'counts' => $report['counts'], 'media' => [], 'playlists' => [], 'schedules' => []];
        if ($this->tableExists($db, 'station_media')) {
            [$where, $params] = $this->mediaWhere($db, $stationId);
            $stmt = $db->prepare('SELECT id, path, title, artist, album, genre, size FROM station_media WHERE ' . $where . ' ORDER BY path ASC');
            $stmt->execute($params);
            $plan['media'] = $stmt->fetchAll();
        }
        if ($this->tableExists($db, 'station_playlists')) {
            $stmt = $db->prepare('SELECT * FROM station_playlists WHERE station_id = ? ORDER BY id ASC');
            $stmt->execute([$stationId]);
            $plan['playlists'] = $stmt->fetchAll();
        }
        if ($this->tableExists($db, 'station_schedules')) {
            $stmt = $db->prepare('SELECT s.* FROM station_schedules s INNER JOIN station_playlists p ON p.id = s.playlist_id WHERE p.station_id = ?');
            $stmt->execute([$stationId]);
            $plan['schedules'] = $stmt->fetchAll();
        }
        return $plan;
    }

    private function startImportedStation(Station $target): bool
    {
        $stationId = $target->id;
        $target->has_started = true;
        $this->em->persist($target);
        $this->em->flush();

        // Reload Station from DB so mounts, playlists, media and configs are fully hydrated before Queue/Liquidsoap.
        $this->em->clear();
        $fresh = $this->em->find(Station::class, $stationId);
        if (!$fresh instanceof Station) {
            throw new \RuntimeException('Failed to reload imported station before startup.');
        }

        $this->queue->buildQueue($fresh);
        $this->configuration->writeConfiguration($fresh, true);
        $this->nginx->writeConfiguration($fresh, true);

        $this->adapters->getFrontendAdapter($fresh)->restart($fresh);
        $this->adapters->getBackendAdapter($fresh)->restart($fresh);

        return true;
    }

    private function selectSourceStation(PDO $db, ?string $shortName): array
    {
        if (null !== $shortName && '' !== $shortName) {
            $stmt = $db->prepare('SELECT * FROM station WHERE short_name = ? OR id = ? LIMIT 1');
            $stmt->execute([$shortName, (int)$shortName]);
        } else {
            $stmt = $db->query('SELECT * FROM station ORDER BY id ASC LIMIT 1');
        }
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new PDOException('Nenhuma estação encontrada no banco de origem.');
        }
        return $row;
    }

    private function runSelfTest(SymfonyStyle $io): int
    {
        $dir = sys_get_temp_dir() . '/mcast_migrate_selftest_' . bin2hex(random_bytes(4));
        $mediaDir = $dir . '/media';
        $stagingDir = $dir . '/staging';
        @mkdir($mediaDir . '/Musicas/Ação', 0775, true);
        $fixture = $dir . '/source.sqlite';
        try {
            $db = new PDO('sqlite:' . $fixture, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $db->exec('CREATE TABLE station (id INTEGER PRIMARY KEY, name TEXT, short_name TEXT)');
            $db->exec('CREATE TABLE station_media (id INTEGER PRIMARY KEY, path TEXT, title TEXT, artist TEXT, album TEXT, genre TEXT, size INTEGER)');
            $db->exec('CREATE TABLE station_playlists (id INTEGER PRIMARY KEY, station_id INTEGER, name TEXT)');
            $db->exec('CREATE TABLE station_playlist_folders (id INTEGER PRIMARY KEY, station_id INTEGER, playlist_id INTEGER, path TEXT)');
            $db->exec('CREATE TABLE station_playlist_media (id INTEGER PRIMARY KEY, playlist_id INTEGER, media_id INTEGER)');
            $db->exec('CREATE TABLE station_schedules (id INTEGER PRIMARY KEY, playlist_id INTEGER, start_time INTEGER, end_time INTEGER, days TEXT)');
            $db->exec('CREATE TABLE user (id INTEGER PRIMARY KEY, email TEXT)');
            $db->exec("INSERT INTO station VALUES (1,'Fixture','fixture')");
            $db->exec("INSERT INTO station_media VALUES (1,'Musicas/Ação/01 - Teste ç.mp3','Teste ç','Artista','Album','Genre',12345)");
            $db->exec("INSERT INTO station_playlists VALUES (10,1,'Playlist')");
            $db->exec("INSERT INTO station_playlist_folders VALUES (1,1,10,'Musicas/Ação')");
            $db->exec("INSERT INTO station_playlist_media VALUES (1,10,1)");
            $db->exec("INSERT INTO station_schedules VALUES (1,10,600,1200,'1,2,3,4,5')");
            $db->exec("INSERT INTO user VALUES (1,'fixture@example.invalid')");

            $file = $mediaDir . '/Musicas/Ação/01 - Teste ç.mp3';
            if (false === file_put_contents($file, str_repeat('x', 12345))) {
                throw new \RuntimeException('Não foi possível criar a mídia de teste.');
            }

            $counts = $this->countSource($db, 1);
            $media = $this->checkMedia($db, $mediaDir, 1);
            $copy = $this->copyMedia($db, $mediaDir, $stagingDir, 1);
            $plan = $this->buildPlan($db, 1, ['source_station' => ['id' => 1, 'name' => 'Fixture', 'short_name' => 'fixture'], 'counts' => $counts]);

            $checks = [
                'media_count' => 1 === ($counts['media'] ?? 0),
                'playlist_count' => 1 === ($counts['playlists'] ?? 0),
                'schedule_count' => 1 === ($counts['schedules'] ?? 0),
                'no_missing' => 0 === ($media['missing'] ?? -1),
                'bytes' => 12345 === ($media['bytes'] ?? 0),
                'copied' => 1 === ($copy['copied'] ?? 0) && is_file($stagingDir . '/Musicas/Ação/01 - Teste ç.mp3'),
                'plan_media' => 1 === count($plan['media'] ?? []),
            ];
            foreach ($checks as $name => $ok) {
                $io->writeln(($ok ? '[OK] ' : '[FAIL] ') . $name);
            }
            if (in_array(false, $checks, true)) {
                return self::FAILURE;
            }
            $io->success('Self-test de migração concluído.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $io->error('Self-test falhou: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            $this->removeTree($dir);
        }
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function hasColumn(PDO $db, string $table, string $column): bool
    {
        try {
            if ('sqlite' === $db->getAttribute(PDO::ATTR_DRIVER_NAME)) {
                foreach ($db->query('PRAGMA table_info(' . $table . ')') as $row) {
                    if (($row['name'] ?? '') === $column) {
                        return true;
                    }
                }
                return false;
            }
            foreach ($db->query('SHOW COLUMNS FROM ' . $table) as $row) {
                if (($row['Field'] ?? '') === $column) {
                    return true;
                }
            }
        } catch (PDOException) {
        }
        return false;
    }

    /** @return array{0: string, 1: list<int>} */
    private function mediaWhere(PDO $db, int $stationId): array
    {
        if ($this->hasColumn($db, 'station_media', 'station_id')) {
            return ['station_id = ?', [$stationId]];
        }
        if (
            $this->hasColumn($db, 'station_media', 'storage_location_id')
            && $this->hasColumn($db, 'station', 'media_storage_location_id')
        ) {
            $stmt = $db->prepare('SELECT media_storage_location_id FROM station WHERE id = ? LIMIT 1');
            $stmt->execute([$stationId]);
            $slId = (int)$stmt->fetchColumn();
            if ($slId > 0) {
                return ['storage_location_id = ?', [$slId]];
            }
        }
        return ['1 = 1', []];
    }

    private function countMedia(PDO $db, int $stationId): int
    {
        if (!$this->tableExists($db, 'station_media')) {
            return 0;
        }
        [$where, $params] = $this->mediaWhere($db, $stationId);
        $stmt = $db->prepare('SELECT COUNT(*) FROM station_media WHERE ' . $where);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    private function countSource(PDO $db, int $stationId): array
    {
        return [
            'media' => $this->countMedia($db, $stationId),
            'playlists' => $this->tableCount($db, 'station_playlists', $stationId),
            'playlist_folders' => $this->tableCount($db, 'station_playlist_folders', $stationId),
            'playlist_media' => $this->tableCount($db, 'station_playlist_media', $stationId, true),
            'schedules' => $this->tableCount($db, 'station_schedules', $stationId, true),
            'users' => $this->tableExists($db, 'users')
                ? (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()
                : ($this->tableExists($db, 'user') ? (int)$db->query('SELECT COUNT(*) FROM user')->fetchColumn() : 0),
        ];
    }

    private function tableCount(PDO $db, string $table, int $stationId, bool $viaPlaylist = false): int
    {
        if (!$this->tableExists($db, $table)) {
            return 0;
        }
        if ($viaPlaylist) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM {$table} t INNER JOIN station_playlists p ON p.id = t.playlist_id WHERE p.station_id = ?");
        } else {
            $stmt = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE station_id = ?");
        }
        $stmt->execute([$stationId]);
        return (int)$stmt->fetchColumn();
    }

    private function tableExists(PDO $db, string $table): bool
    {
        try {
            $db->query("SELECT 1 FROM {$table} LIMIT 1");
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    private function checkMedia(PDO $db, ?string $mediaSource, int $stationId): array
    {
        $out = ['checked' => 0, 'missing' => 0, 'bytes' => 0, 'sample_missing' => []];
        if (null === $mediaSource || '' === $mediaSource) {
            return $out;
        }
        $mediaRoot = realpath($mediaSource);
        if (false === $mediaRoot || !is_dir($mediaRoot)) {
            return $out;
        }
        $mediaPrefix = rtrim($mediaRoot, '/') . '/';
        [$where, $params] = $this->mediaWhere($db, $stationId);
        $sizeCol = $this->hasColumn($db, 'station_media', 'size') ? 'size' : '0 AS size';
        $stmt = $db->prepare('SELECT path, ' . $sizeCol . ' FROM station_media WHERE ' . $where . ' ORDER BY path ASC');
        $stmt->execute($params);
        while ($row = $stmt->fetch()) {
            $out['checked']++;
            $rel = (string)$row['path'];
            $isInvalid = '' === $rel || str_contains($rel, "\0") || str_contains($rel, '..');
            $real = $isInvalid ? false : realpath($mediaPrefix . ltrim($rel, '/'));
            if (false === $real || !is_file($real) || !str_starts_with($real, $mediaPrefix)) {
                $out['missing']++;
                if (count($out['sample_missing']) < 10) {
                    $out['sample_missing'][] = $rel;
                }
            } else {
                $out['bytes'] += (int)filesize($real);
            }
        }
        return $out;
    }
}
