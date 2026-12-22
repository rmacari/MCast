<?php

declare(strict_types=1);

namespace App\Console\Command\Setup;

use App\Console\Command\CommandAbstract;
use App\Container\EntityManagerAwareTrait;
use App\Entity\Enums\StorageLocationAdapters;
use App\Entity\Enums\StorageLocationTypes;
use App\Entity\Repository\StationRepository;
use App\Entity\Song;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationMount;
use App\Entity\StationPlaylist;
use App\Entity\StationPlaylistMedia;
use App\Entity\StorageLocation;
use App\Nginx\Nginx;
use App\Radio\Adapters;
use App\Radio\AutoDJ\Queue;
use App\Radio\Configuration;
use App\Radio\Enums\AudioProcessingMethods;
use App\Radio\Enums\BackendAdapters;
use App\Radio\Enums\FrontendAdapters;
use App\Radio\Enums\StreamFormats;
use App\Radio\StereoTool;
use App\Radio\StereoToolInstaller;
use App\Service\Flow\UploadedFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'mcast:setup:demo-station',
    description: 'Create an idempotent MCast Demo station with CC BY 4.0 tracks from manifest (no jingles/TTS).'
)]
final class CreateDemoStationCommand extends CommandAbstract
{
    use EntityManagerAwareTrait;

    /** @var array<int, array{file: string, title: string, isrc: string}> */
    private const array DEMO_TRACKS = [
        ['file' => '04_Laser_Groove.mp3', 'title' => 'Laser Groove', 'isrc' => 'USUAN1700017'],
        ['file' => '05_Local_Forecast.mp3', 'title' => 'Local Forecast', 'isrc' => 'USUAN1300010'],
        ['file' => '06_Chill_Wave.mp3', 'title' => 'Chill Wave', 'isrc' => 'USUAN1600048'],
        ['file' => '07_Carefree.mp3', 'title' => 'Carefree', 'isrc' => 'USUAN1400037'],
        ['file' => '08_George_Street_Shuffle.mp3', 'title' => 'George Street Shuffle', 'isrc' => 'USUAN1300035'],
        ['file' => '09_Lobby_Time.mp3', 'title' => 'Lobby Time', 'isrc' => 'USUAN1600054'],
        ['file' => '10_Late_Night_Radio.mp3', 'title' => 'Late Night Radio', 'isrc' => 'USUAN2100003'],
    ];

    /**
     * @return array<int, array{file: string, title: string, isrc: string}>
     */
    public static function loadDemoTracks(string $demoSrcDir): array
    {
        $manifestPath = $demoSrcDir . '/manifest.json';
        if (is_file($manifestPath)) {
            $decoded = json_decode((string)file_get_contents($manifestPath), true);
            if (is_array($decoded) && $decoded !== []) {
                return $decoded;
            }
        }
        return self::DEMO_TRACKS;
    }

    public function __construct(
        private readonly Configuration $configuration,
        private readonly Queue $queue,
        private readonly StationRepository $stationRepo,
        private readonly Adapters $adapters,
        private readonly Nginx $nginx,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'if-empty',
            null,
            InputOption::VALUE_NONE,
            'Only create the demo station if no stations exist yet.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $existingDemo = $this->em->createQuery(
            'SELECT s FROM App\Entity\Station s WHERE s.short_name = :sn'
        )->setParameter('sn', 'mcast_demo')->setMaxResults(1)->getOneOrNullResult();

        $recoveringStation = null;
        if ($existingDemo instanceof Station) {
            $doneMarker = $existingDemo->getRadioConfigDir() . '/.mcast_demo_provisioned';
            $inProgressMarker = $existingDemo->getRadioConfigDir() . '/.mcast_demo_provisioning';
            $existingMediaCount = (int)$this->em->createQuery(
                'SELECT COUNT(m.id) FROM App\Entity\StationMedia m WHERE m.storage_location = :sl'
            )->setParameter('sl', $existingDemo->media_storage_location)->getSingleScalarResult();

            // 1. Explicitly completed Demo -> preserve 100% untouched (including user edits/stops).
            if (is_file($doneMarker)) {
                $io->success(__('Station "MCast Demo" already exists and is provisioned (idempotent, preserving user settings).'));
                return self::SUCCESS;
            }

            // 2. Explicitly interrupted provisioning (.mcast_demo_provisioning present, even after 1..10 tracks)
            //    OR legacy partial with 0 tracks -> resume IN-PLACE on the same station ID without duplicating media.
            if (is_file($inProgressMarker) || $existingMediaCount === 0) {
                $io->note(sprintf(
                    __('Interrupted provisioning of "MCast Demo" (ID %d, %d tracks already present); resuming on the same ID...'),
                    (int)$existingDemo->id,
                    $existingMediaCount
                ));
                $recoveringStation = $existingDemo;
            } else {
                // 3. Legacy completed Demo (no markers, >0 tracks) -> preserve untouched.
                $io->success(__('Station "MCast Demo" already exists (legacy with media, preserving user settings).'));
                return self::SUCCESS;
            }
        }

        if (null === $recoveringStation && $input->getOption('if-empty')) {
            $totalStations = (int)$this->em->createQuery(
                'SELECT COUNT(s.id) FROM App\Entity\Station s'
            )->getSingleScalarResult();
            if ($totalStations > 0) {
                $io->note(__('Stations already exist; skipping demo station creation.'));
                return self::SUCCESS;
            }
        }

        $demoSrcDir = '/var/azuracast/www/resources/demo_audio';
        if (!is_dir($demoSrcDir)) {
            $io->error(__('Demo audio directory not found: ') . $demoSrcDir);
            return self::FAILURE;
        }

        $baseDir = '/var/azuracast/stations/mcast_demo';
        $mediaDir = $baseDir . '/media';

        if ($recoveringStation instanceof Station) {
            $station = $recoveringStation;
            $slMedia = $station->media_storage_location;
            $mediaDir = $slMedia->path ?: $mediaDir;
        } else {
            $station = new Station();
            $station->name = 'MCast Demo';
            $station->short_name = 'mcast_demo';
            $station->description = Station::DEMO_DEFAULT_DESCRIPTION;
            $station->radio_base_dir = $baseDir;
            $station->is_enabled = true;
            $station->enable_autodj = true;
            $station->enable_streamers = false;
            $station->enable_public_page = true;
            $station->frontend_type = FrontendAdapters::Icecast;
            $station->backend_type = BackendAdapters::Liquidsoap;
            $station->frontend_config = ['port' => 8000];

            $rawLocale = strtolower((string)(getenv('MCAST_LOCALE') ?: getenv('LANG') ?: ''));
            $demoSiteLang = str_starts_with($rawLocale, 'pt')
                ? 'pt-BR'
                : (str_starts_with($rawLocale, 'es') ? 'es-ES' : 'en-US');
            $backendCfg = $station->backend_config;
            $backendCfg->station_language = $demoSiteLang;
            $station->backend_config = $backendCfg;

            $slMedia = new StorageLocation(StorageLocationTypes::StationMedia, StorageLocationAdapters::Local);
            $slMedia->path = $mediaDir;
            $slRec = new StorageLocation(StorageLocationTypes::StationRecordings, StorageLocationAdapters::Local);
            $slRec->path = $baseDir . '/recordings';
            $slPod = new StorageLocation(StorageLocationTypes::StationPodcasts, StorageLocationAdapters::Local);
            $slPod->path = $baseDir . '/podcasts';

            $this->em->persist($slMedia);
            $this->em->persist($slRec);
            $this->em->persist($slPod);

            $station->media_storage_location = $slMedia;
            $station->recordings_storage_location = $slRec;
            $station->podcasts_storage_location = $slPod;
            $this->em->persist($station);
            $this->em->flush();
        }

        $existingMount = $this->em->createQuery(
            'SELECT m FROM App\Entity\StationMount m WHERE m.station = :st'
        )->setParameter('st', $station)->setMaxResults(1)->getOneOrNullResult();
        if (!$existingMount instanceof StationMount) {
            $mount = new StationMount($station);
            $mount->name = '/radio.mp3';
            $mount->is_default = true;
            $mount->enable_autodj = true;
            $mount->autodj_format = StreamFormats::Mp3;
            $mount->autodj_bitrate = 128;
            $this->em->persist($mount);
        }

        $playlist = $this->em->createQuery(
            'SELECT p FROM App\Entity\StationPlaylist p WHERE p.station = :st ORDER BY p.id ASC'
        )->setParameter('st', $station)->setMaxResults(1)->getOneOrNullResult();
        if (!$playlist instanceof StationPlaylist) {
            $playlist = new StationPlaylist($station);
            $playlist->name = 'MCast Demo Playlist';
            $playlist->is_enabled = true;
            $playlist->weight = 3;
            $this->em->persist($playlist);
        }
        $this->em->flush();

        $station->ensureDirectoriesExist();
        // Record explicit in-progress provisioning state BEFORE importing tracks, so any crash
        // (after 0, 1..9, or 10 tracks before completion) is reliably resumed in-place.
        @file_put_contents($station->getRadioConfigDir() . '/.mcast_demo_provisioning', date(DATE_ATOM) . "\n");
        $this->configuration->initializeConfiguration($station);

        // Enable Stereo Tool with the official MCast default preset automatically,
        // and allow consecutive tracks by the same artist ONLY on MCast Demo
        // (all 10 CC BY 4.0 tracks are by Kevin MacLeod) while preserving track-level duplicate prevention.
        $backendConfig = $station->backend_config;
        $backendConfig->duplicate_prevention_artist_time_range = 0;

        $presetPath = '/var/azuracast/www/resources/stereo_tool/mcast-default.sts';
        if (is_file($presetPath)) {
            if (!StereoTool::isInstalled()) {
                $io->writeln(__('Installing official Stereo Tool library (Thimeo)...'));
                try {
                    $stVersion = StereoToolInstaller::installOfficialBinary();
                    $io->writeln(sprintf(__('Stereo Tool installed (%s).'), $stVersion));
                } catch (\Throwable $e) {
                    $io->warning(sprintf(__('Stereo Tool could not be installed automatically: %s'), $e->getMessage()));
                }
            }
            $tmpCopy = $station->getRadioTempDir() . '/mcast-default-' . uniqid('', true) . '.sts';
            if (@copy($presetPath, $tmpCopy)) {
                $this->stationRepo->setStereoToolConfiguration(
                    $station,
                    new UploadedFile('mcast-default.sts', $tmpCopy, $station->getRadioTempDir())
                );
                $backendConfig = $station->backend_config;
                $backendConfig->duplicate_prevention_artist_time_range = 0;
                $backendConfig->audio_processing_method = AudioProcessingMethods::StereoTool->value;
            }
        }
        $station->backend_config = $backendConfig;
        $this->em->persist($station);
        $this->em->flush();

        if (!is_dir($mediaDir) && !@mkdir($mediaDir, 0775, true) && !is_dir($mediaDir)) {
            $io->error(__('Could not create Demo station media directory: ') . $mediaDir);
            return self::FAILURE;
        }

        $demoTracks = self::loadDemoTracks($demoSrcDir);
        $totalTracks = count($demoTracks);
        $imported = 0;
        foreach ($demoTracks as $idx => $track) {
            $io->writeln(sprintf(
                __('Importing track %d of %d: %s'),
                $idx + 1,
                $totalTracks,
                $track['title']
            ));
            $src = $demoSrcDir . '/' . $track['file'];
            if (!is_file($src)) {
                $io->error(__('Demo audio file missing from image: ') . $src);
                return self::FAILURE;
            }
            $dest = $mediaDir . '/' . $track['file'];
            if (!is_file($dest) || (int)@filesize($dest) !== (int)@filesize($src)) {
                if (!@copy($src, $dest) || !is_file($dest) || (int)@filesize($dest) <= 0) {
                    $io->error(sprintf(__('Failed to copy Demo track to %s.'), $dest));
                    return self::FAILURE;
                }
            }
            @chmod($dest, 0644);
            $dur = (float)trim((string)@shell_exec(
                'ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 ' . escapeshellarg($dest)
            ));

            $media = $this->em->createQuery(
                'SELECT m FROM App\Entity\StationMedia m WHERE m.storage_location = :sl AND m.path = :path'
            )->setParameter('sl', $slMedia)->setParameter('path', $track['file'])->setMaxResults(1)->getOneOrNullResult();

            if (!$media instanceof StationMedia) {
                $media = new StationMedia($slMedia, $track['file']);
                $media->setSong(Song::createFromArray([
                    'artist' => 'Kevin MacLeod',
                    'title' => $track['title'],
                ]));
                $media->album = 'MCast Demo (CC BY 4.0)';
                $media->isrc = $track['isrc'];
                $media->length = $dur > 0 ? $dur : 180.0;
                $media->mtime = filemtime($dest) ?: time();
                $this->em->persist($media);
                $this->em->flush();
            }

            $existingLink = $this->em->createQuery(
                'SELECT spm FROM App\Entity\StationPlaylistMedia spm WHERE spm.playlist = :pl AND spm.media = :m'
            )->setParameter('pl', $playlist)->setParameter('m', $media)->setMaxResults(1)->getOneOrNullResult();

            if (!$existingLink instanceof StationPlaylistMedia) {
                $spm = new StationPlaylistMedia($playlist, $media);
                $spm->weight = $idx + 1;
                $this->em->persist($spm);
            }
            $imported++;
        }
        $this->em->flush();

        if (0 === $imported) {
            $io->error(__('No demo tracks were imported.'));
            return self::FAILURE;
        }

        $io->writeln(sprintf(__('Imported %d of %d tracks and linked to playlist.'), $imported, $totalTracks));

        $station->has_started = true;
        $this->em->persist($station);
        $this->em->flush();

        // Reload Station from DB so playlists, mounts and Stereo Tool config are hydrated before Queue/Liquidsoap.
        $stationId = $station->id;
        $this->em->clear();
        $station = $this->em->find(Station::class, $stationId);
        if (!$station instanceof Station) {
            $io->error(__('Failed to reload MCast Demo station after creation.'));
            return self::FAILURE;
        }

        $io->writeln(__('Building AutoDJ queue and starting station services (Icecast & Liquidsoap)...'));
        $this->queue->buildQueue($station);
        $this->configuration->writeConfiguration($station, true);
        $this->nginx->writeConfiguration($station, true);

        // Explicitly restart frontend (Icecast) and backend (Liquidsoap) so the stream goes live immediately.
        $this->adapters->getFrontendAdapter($station)->restart($station);
        $this->adapters->getBackendAdapter($station)->restart($station);

        // Mark managed Demo provisioning as completed and remove in-progress marker.
        @file_put_contents($station->getRadioConfigDir() . '/.mcast_demo_provisioned', date(DATE_ATOM) . "\n");
        @unlink($station->getRadioConfigDir() . '/.mcast_demo_provisioning');

        $io->success(sprintf(__('Station "MCast Demo" created with %d CC BY 4.0 tracks and AutoDJ started.'), $imported));
        return self::SUCCESS;
    }
}
