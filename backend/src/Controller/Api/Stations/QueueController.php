<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Cache\QueueLogCache;
use App\Entity\Api\StationQueueDetailed;
use App\Entity\Api\Status;
use App\Entity\ApiGenerator\StationQueueApiGenerator;
use App\Entity\Repository\StationQueueRepository;
use App\Entity\StationMedia;
use App\Entity\StationQueue;
use App\Http\Response;
use App\Http\ServerRequest;
use App\OpenApi;
use App\Utilities\Types;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @extends AbstractStationApiCrudController<StationQueue> */
#[
    OA\Get(
        path: '/station/{station_id}/queue',
        operationId: 'getQueue',
        summary: 'Return information about the upcoming song playback queue.',
        tags: [OpenApi::TAG_STATIONS_QUEUE],
        parameters: [
            new OA\Parameter(ref: OpenApi::REF_STATION_ID_REQUIRED),
        ],
        responses: [
            new OpenApi\Response\Success(
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        allOf: [
                            new OA\Schema(ref: StationQueue::class),
                            new OA\Schema(ref: StationQueueDetailed::class),
                        ]
                    )
                )
            ),
            new OpenApi\Response\AccessDenied(),
            new OpenApi\Response\NotFound(),
            new OpenApi\Response\GenericError(),
        ]
    ),
    OA\Get(
        path: '/station/{station_id}/queue/{id}',
        operationId: 'getQueueItem',
        summary: 'Retrieve details of a single queued item.',
        tags: [OpenApi::TAG_STATIONS_QUEUE],
        parameters: [
            new OA\Parameter(ref: OpenApi::REF_STATION_ID_REQUIRED),
            new OA\Parameter(
                name: 'id',
                description: 'Queue Item ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer', format: 'int64')
            ),
        ],
        responses: [
            new OpenApi\Response\Success(
                content: new OA\JsonContent(
                    allOf: [
                        new OA\Schema(ref: StationQueue::class),
                        new OA\Schema(ref: StationQueueDetailed::class),
                    ]
                )
            ),
            new OpenApi\Response\AccessDenied(),
            new OpenApi\Response\NotFound(),
            new OpenApi\Response\GenericError(),
        ]
    ),
    OA\Delete(
        path: '/station/{station_id}/queue/{id}',
        operationId: 'deleteQueueItem',
        summary: 'Delete a single queued item.',
        tags: [OpenApi::TAG_STATIONS_QUEUE],
        parameters: [
            new OA\Parameter(ref: OpenApi::REF_STATION_ID_REQUIRED),
            new OA\Parameter(
                name: 'id',
                description: 'Queue Item ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer', format: 'int64')
            ),
        ],
        responses: [
            new OpenApi\Response\Success(),
            new OpenApi\Response\AccessDenied(),
            new OpenApi\Response\NotFound(),
            new OpenApi\Response\GenericError(),
        ]
    )
]
final class QueueController extends AbstractStationApiCrudController
{
    protected string $entityClass = StationQueue::class;
    protected string $resourceRouteName = 'api:stations:queue:record';
    /** @var array<string, list<array<string, mixed>>> */
    private array $mixedOverlayCache = [];
    /** @var array<string, array<string, true>> */
    private array $matchedOverlayIds = [];

    public function __construct(
        private readonly StationQueueApiGenerator $queueApiGenerator,
        private readonly StationQueueRepository $queueRepo,
        private readonly QueueLogCache $queueLogCache,
        Serializer $serializer,
        ValidatorInterface $validator
    ) {
        parent::__construct($serializer, $validator);
    }

    public function listAction(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $qb = $this->queueRepo->getUnplayedBaseQuery($station);

        $searchPhrase = Types::stringOrNull($request->getQueryParam('searchPhrase'), true);
        if (null !== $searchPhrase) {
            $qb->andWhere('(sm.title LIKE :query OR sm.artist LIKE :query OR sm.text LIKE :query)')
                ->setParameter('query', '%' . $searchPhrase . '%');
        }

        return $this->listPaginatedFromQuery(
            $request,
            $response,
            $qb->getQuery()
        );
    }

    protected function viewRecord(object $record, ServerRequest $request): array
    {
        $isInternal = $request->isInternal();
        $router = $request->getRouter();

        $row = $this->queueApiGenerator->__invoke($record);

        $apiResponse = new StationQueueDetailed();
        $apiResponse->sent_to_autodj = $record->sent_to_autodj;
        $apiResponse->is_played = $record->is_played;
        $apiResponse->autodj_custom_uri = $record->autodj_custom_uri;
        // Only attach verbose AutoDJ debug logs on single-record inspection, not on the polled queue list (saves ~500KB/request).
        $apiResponse->log = str_ends_with($request->getUri()->getPath(), '/queue')
            ? null
            : $this->queueLogCache->getLog($record);

        $apiResponse->links = [
            'self' => $router->fromHere(
                $this->resourceRouteName,
                ['id' => $record->id],
                [],
                !$isInternal
            ),
            'replace' => $router->fromHere(
                'api:stations:queue:replace',
                ['id' => $record->id],
                [],
                !$isInternal
            ),
        ];

        $isAiAnnouncer = false;
        if (null !== $record->media) {
            $apiResponse->links['play'] = $router->fromHere(
                'api:stations:files:play',
                ['id' => $record->media->id],
                [],
                !$isInternal
            );
        } elseif (
            is_string($record->autodj_custom_uri)
            && preg_match('#/mcast-ai-interventions/([a-zA-Z0-9_-]+)\.wav#', $record->autodj_custom_uri, $m)
        ) {
            $isAiAnnouncer = true;
            $aiInterventionId = $m[1];
            $apiResponse->links['play'] = '/api/station/' . $record->station->id . '/ai-announcers/interventions/' . $m[1] . '/audio';
        } elseif (
            is_string($record->autodj_custom_uri)
            && preg_match('#/mcast-ai-manual-queued/([a-f0-9]{16})\.wav#', $record->autodj_custom_uri, $m)
        ) {
            $isAiAnnouncer = true;
            $apiResponse->links['play'] = '/api/station/' . $record->station->id . '/ai-announcers/manual/' . $m[1] . '/audio';
        }

        $mixedVoice = null;
        if (!$isAiAnnouncer && null !== $record->media) {
            $stationId = (int)$record->station->id;
            $dir = $record->station->getRadioConfigDir();
            $cacheKey = $stationId . ':' . spl_object_id($request);
            if (!isset($this->mixedOverlayCache[$cacheKey])) {
                $this->mixedOverlayCache[$cacheKey] = \App\Service\AiAnnouncers\InterventionService::readSafeMixedOverlays($dir, $stationId);
                $this->matchedOverlayIds[$cacheKey] = [];
            }
            $overlays = $this->mixedOverlayCache[$cacheKey];
            $matched = null;
            foreach ($overlays as $ov) {
                if (isset($this->matchedOverlayIds[$cacheKey][$ov['id']])) {
                    continue;
                }
                if (null !== $ov['target_queue_id'] && $ov['target_queue_id'] === $record->id) {
                    $matched = $ov;
                    break;
                }
            }
            if (null === $matched) {
                foreach ($overlays as $ov) {
                    if (isset($this->matchedOverlayIds[$cacheKey][$ov['id']])) {
                        continue;
                    }
                    if (null === $ov['target_queue_id'] && '' !== $ov['target_song_id'] && $ov['target_song_id'] === (string)$record->song_id) {
                        $matched = $ov;
                        break;
                    }
                }
            }
            if (null !== $matched) {
                $this->matchedOverlayIds[$cacheKey][$matched['id']] = true;
                $mixedVoice = [
                    'id' => $matched['id'],
                    'announcer_name' => $matched['announcer_name'],
                    'type' => $matched['type'],
                    'is_manual' => $matched['is_manual'],
                    'mix_delay_seconds' => $matched['mix_delay_seconds'],
                    'mix_duck_percent' => $matched['mix_duck_percent'],
                    'duration' => $matched['duration'],
                    'status' => !$matched['file_ready'] ? 'failed' : ((($matched['stage'] ?? '') === 'sent' || $record->sent_to_autodj) ? 'sent' : 'queued'),
                    'audio_url' => $matched['audio_url'],
                ];
            }
        }

        $result = [
            ...get_object_vars($row),
            ...get_object_vars($apiResponse),
            'id' => $record->id,
            'media_path' => $record->media?->path,
            'is_ai_announcer' => $isAiAnnouncer,
            'ai_intervention_id' => $aiInterventionId ?? null,
            'mcast_mixed_voice' => $mixedVoice,
        ];
        if ($isAiAnnouncer) {
            $result['playlist'] = str_contains((string)$record->autodj_custom_uri, '/mcast-ai-manual-queued/')
                ? 'Locução Solicitada'
                : 'MCast IA';
        }
        return $result;
    }

    public function replaceAction(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $id = (int)($params['id'] ?? 0);

        $record = $this->em->getRepository(StationQueue::class)->findOneBy([
            'id' => $id,
            'station' => $station,
        ]);

        if (!$record instanceof StationQueue) {
            return $response->withStatus(404)->withJson(
                new Status(false, 'Item da fila não encontrado.')
            );
        }

        if ($record->sent_to_autodj) {
            return $response->withStatus(400)->withJson(
                new Status(false, 'Este áudio já foi enviado para o AutoDJ e não pode mais ser substituído.')
            );
        }

        $body = (array)$request->getParsedBody();
        $path = trim((string)($body['path'] ?? ''));

        if ('' === $path) {
            return $response->withStatus(400)->withJson(
                new Status(false, 'Caminho do novo áudio não informado.')
            );
        }

        $newMedia = $this->em->getRepository(StationMedia::class)->findOneBy([
            'storage_location' => $station->media_storage_location,
            'path' => $path,
        ]);

        if (!$newMedia instanceof StationMedia) {
            return $response->withStatus(404)->withJson(
                new Status(false, 'Áudio selecionado não encontrado na biblioteca.')
            );
        }

        $record->media = $newMedia;
        $record->setSong($newMedia);
        $record->autodj_custom_uri = null;
        $record->playlist = null;

        $this->em->persist($record);
        $this->em->flush();

        return $response->withJson(new Status(true, 'Áudio substituído na fila com sucesso!'));
    }

    public function removeMixedVoiceAction(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $id = (int)($params['id'] ?? 0);

        $record = $this->em->getRepository(StationQueue::class)->findOneBy([
            'id' => $id,
            'station' => $station,
        ]);

        if (!$record instanceof StationQueue) {
            return $response->withStatus(404)->withJson(
                new Status(false, 'Item da fila não encontrado.')
            );
        }

        if ($record->sent_to_autodj) {
            return $response->withStatus(400)->withJson(
                new Status(false, 'Esta locução já foi enviada para o AutoDJ e não pode mais ser removida.')
            );
        }

        $query = $request->getQueryParams();
        $overlayId = is_string($query['overlay_id'] ?? null) ? trim($query['overlay_id']) : null;
        $detached = \App\Service\AiAnnouncers\InterventionService::detachPendingMixedOverlay(
            $station->getRadioConfigDir(),
            (int)$record->id,
            (string)$record->song_id,
            '' !== (string)$overlayId ? $overlayId : null,
        );

        if (!$detached) {
            return $response->withStatus(404)->withJson(
                new Status(false, 'Nenhuma locução pendente encontrada para esta música.')
            );
        }

        return $response->withJson(new Status(true, 'Locução removida! A música permanece na fila.'));
    }

    public function clearAction(
        ServerRequest $request,
        Response $response
    ): ResponseInterface {
        $station = $request->getStation();
        $this->queueRepo->clearUpcomingQueue($station);

        return $response->withJson(Status::deleted());
    }

    public function enqueueManualVoiceAction(
        ServerRequest $request,
        Response $response
    ): ResponseInterface {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $draftId = is_string($body['draft_id'] ?? null) ? trim($body['draft_id']) : '';
        $mode = is_string($body['mode'] ?? null) ? trim($body['mode']) : 'normal';
        $deliveryMode = is_string($body['delivery_mode'] ?? null) ? trim($body['delivery_mode']) : 'separated';
        if (!in_array($deliveryMode, ['separated', 'mixed_over_music'], true)) {
            $deliveryMode = 'separated';
        }
        if (!preg_match('/^[a-f0-9]{16}$/D', $draftId)) {
            return $response->withJson(['message' => __('Invalid voice draft.')], 400);
        }

        $dir = $station->getRadioConfigDir();
        $previewWav = $dir . '/mcast-ai-manual-previews/' . $draftId . '.wav';
        $previewMeta = $dir . '/mcast-ai-manual-previews/' . $draftId . '.json';
        if (!is_file($previewWav) || !is_file($previewMeta)) {
            return $response->withJson(['message' => __('This voice draft was already queued or expired.')], 409);
        }

        $meta = json_decode((string)file_get_contents($previewMeta), true);
        $title = (string)($meta['announcer_name'] ?? 'Locução');
        $duration = (float)($meta['duration'] ?? 5.0);

        if ('mixed_over_music' === $deliveryMode) {
            $existingOverlays = \App\Service\AiAnnouncers\InterventionService::readSafeMixedOverlays($dir, (int)$station->id);
            $busyQueueIds = [];
            $busySongIds = [];
            foreach ($existingOverlays as $ov) {
                if (($ov['stage'] ?? '') !== 'queued') {
                    continue;
                }
                if (null !== $ov['target_queue_id']) {
                    $busyQueueIds[(int)$ov['target_queue_id']] = true;
                } elseif ('' !== (string)$ov['target_song_id']) {
                    $busySongIds[(string)$ov['target_song_id']] = true;
                }
            }
            $unplayed = $this->queueRepo->getUnplayedQueue($station);
            $eligible = array_values(array_filter(
                $unplayed,
                static function (\App\Entity\StationQueue $q) use ($busyQueueIds, $busySongIds): bool {
                    if ($q->sent_to_autodj || null === $q->media || $q->force_hidden) {
                        return false;
                    }
                    $pl = $q->playlist;
                    if (null !== $pl && ($pl->is_jingle || in_array($pl->category ?? 'music', ['jingle', 'commercial'], true))) {
                        return false;
                    }
                    // Never talk over short clips (< 60s) or jingle/vinheta/commercial files even when queued under a music playlist.
                    $trackLen = (float)($q->duration ?? $q->media->length ?? 0);
                    if ($trackLen > 0 && $trackLen < 60.0) {
                        return false;
                    }
                    $mPath = strtolower((string)($q->media->path ?? ''));
                    if (preg_match('/\b(vinheta|jingle|comercial|commercial|spot|sweeper|ident|stinger)\b/i', $mPath)) {
                        return false;
                    }
                    $sid = (string)$q->song_id;
                    if ('' === $sid) {
                        return false;
                    }
                    // Avoid stacking multiple mixed voices on the same track.
                    if (isset($busyQueueIds[$q->id]) || isset($busySongIds[$sid])) {
                        return false;
                    }
                    return true;
                }
            ));
            if ([] === $eligible) {
                return $response->withJson([
                    'message' => __('No free eligible music track is available in the queue to mix over.'),
                ], 400);
            }
            /** @var \App\Entity\StationQueue $target */
            $target = ('play_next' === $mode) ? $eligible[0] : $eligible[count($eligible) - 1];

            $queuedDir = $dir . '/mcast-ai-manual-queued';
            if (!is_dir($queuedDir) && !mkdir($queuedDir, 0700, true) && !is_dir($queuedDir)) {
                return $response->withJson(['message' => __('Could not queue the voice audio.')], 500);
            }
            $queuedWav = $queuedDir . '/' . $draftId . '.wav';
            if (!@rename($previewWav, $queuedWav)) {
                return $response->withJson(['message' => __('This voice draft was already queued.')], 409);
            }
            @unlink($previewMeta);

            $store = new \App\Service\AiAnnouncers\Store();
            $auto = $store->read($dir)['automation'] ?? [];
            $duckPercent = max(5, min(50, (int)($auto['mix_duck_percent'] ?? 20)));
            $mixDelay = round(max(0.0, min(30.0, (float)($auto['mix_delay_seconds'] ?? 1.0))), 2);

            $http = new \GuzzleHttp\Client();
            $interventions = new \App\Service\AiAnnouncers\InterventionService(
                $store,
                new \App\Service\AiAnnouncers\TextGenerator($http),
                new \App\Service\AiAnnouncers\VoiceGenerator($http),
                $this->em,
            );
            $interventions->bindManualMixedOverlay(
                $dir,
                $draftId,
                $queuedWav,
                (string)$target->song_id,
                $duckPercent / 100.0,
                $mixDelay,
                $title,
                $duration,
                $target->id,
            );

            return $response->withJson([
                'success' => true,
                'delivery_mode' => 'mixed_over_music',
                'target_song_id' => (string)$target->song_id,
                'target_title' => (string)($target->title ?? ''),
                'target_artist' => (string)($target->artist ?? ''),
                'mix_delay_seconds' => $mixDelay,
                'mix_duck_percent' => $duckPercent,
            ]);
        }

        $queuedDir = $dir . '/mcast-ai-manual-queued';
        if (!is_dir($queuedDir) && !mkdir($queuedDir, 0700, true) && !is_dir($queuedDir)) {
            return $response->withJson(['message' => __('Could not queue the voice audio.')], 500);
        }

        $queuedWav = $queuedDir . '/' . $draftId . '.wav';
        if (!@rename($previewWav, $queuedWav)) {
            return $response->withJson(['message' => __('This voice draft was already queued.')], 409);
        }
        @unlink($previewMeta);
        $song = \App\Entity\Song::createFromText('Locução - ' . $title);
        $song->artist = 'Locução';
        $song->title = $title;

        $queueRow = new \App\Entity\StationQueue($station, $song);
        $queueRow->autodj_custom_uri = $queuedWav;
        $queueRow->duration = $duration;
        $queueRow->force_hidden = false;
        $queueRow->is_visible = true;

        $now = \App\Utilities\Time::nowUtc();
        if ('play_next' === $mode) {
            $nextItem = $this->queueRepo->getNextToSendToAutoDj($station);
            $ts = ($nextItem instanceof \App\Entity\StationQueue)
                ? $nextItem->timestamp_cued->modify('-10 seconds')
                : $now;
            $queueRow->timestamp_cued = $ts;
            $queueRow->timestamp_played = $ts;
        } else {
            $unplayed = $this->queueRepo->getUnplayedQueue($station);
            $last = end($unplayed);
            $addSec = ($last instanceof \App\Entity\StationQueue) ? (int)ceil($last->duration ?? 10) : 0;
            $ts = ($last instanceof \App\Entity\StationQueue)
                ? $last->timestamp_cued->modify("+{$addSec} seconds")
                : $now;
            $queueRow->timestamp_cued = $ts;
            $queueRow->timestamp_played = $ts;
        }

        $this->em->persist($queueRow);
        $this->em->flush();

        return $response->withJson(['id' => $queueRow->id, 'success' => true]);
    }
}
