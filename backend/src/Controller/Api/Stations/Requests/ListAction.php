<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Requests;

use App\Controller\Api\Stations\AbstractSearchableListAction;
use App\Entity\Api\StationRequest;
use App\Entity\ApiGenerator\SongApiGenerator;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationPlaylist;
use App\Exception\StationUnsupportedException;
use App\Http\Response;
use App\Http\ServerRequest;
use App\OpenApi;
use App\Radio\AutoDJ\Scheduler;
use Carbon\CarbonImmutable;
use OpenApi\Attributes as OA;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Message\ResponseInterface;

#[
    OA\Get(
        path: '/station/{station_id}/requests',
        operationId: 'getRequestableSongs',
        summary: 'Return a list of requestable songs.',
        security: [],
        tags: [OpenApi::TAG_PUBLIC_STATIONS],
        parameters: [
            new OA\Parameter(ref: OpenApi::REF_STATION_ID_REQUIRED),
        ],
        responses: [
            new OpenApi\Response\Success(
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(ref: StationRequest::class)
                )
            ),
            new OpenApi\Response\AccessDenied(),
            new OpenApi\Response\NotFound(),
            new OpenApi\Response\GenericError(),
        ]
    )
]
final class ListAction extends AbstractSearchableListAction
{
    public function __construct(
        private readonly Scheduler $scheduler,
        SongApiGenerator $songApiGenerator,
        CacheItemPoolInterface $psr6Cache,
    ) {
        parent::__construct($songApiGenerator, $psr6Cache);
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $now = CarbonImmutable::now($station->getTimezoneObject());
        $activeProgram = $this->findActiveProgram($station, $now);
        $policy = is_array($activeProgram?->program_config)
            ? (string)($activeProgram->program_config['request_policy'] ?? 'all')
            : 'all';

        if ('disabled' === $policy && null !== $activeProgram) {
            return $response->withJson([
                'rows' => [],
                'total' => 0,
                'current' => 1,
                'total_pages' => 1,
                'requests_paused_reason' => sprintf(
                    __('Os pedidos de música estão pausados durante o programa %s.'),
                    $activeProgram->name
                ),
            ]);
        }

        $playlists = $this->getPlaylists($station, $activeProgram, $policy);
        if (empty($playlists)) {
            throw StationUnsupportedException::requests();
        }

        $paginator = $this->getPaginator($request, $playlists);

        $router = $request->getRouter();

        $paginator->setPostprocessor(
            function (StationMedia $media) use ($station, $router) {
                $row = new StationRequest();
                $row->song = ($this->songApiGenerator)($media, $station, $router->getBaseUrl());
                $row->request_id = $media->unique_id;
                $row->request_url = $router->named(
                    'api:requests:submit',
                    [
                        'station_id' => $station->id,
                        'media_id' => $media->unique_id,
                    ]
                );

                return $row;
            }
        );

        $outResponse = $paginator->write($response);

        $searchPhrase = trim((string)$request->getQueryParam('searchPhrase', ''));
        if (mb_strlen($searchPhrase, 'UTF-8') >= 3) {
            try {
                $decoded = json_decode((string)$outResponse->getBody(), true);
                if (is_array($decoded) && 0 === (int)($decoded['total'] ?? -1)) {
                    $ipHash = \App\Service\PublicChat\PublicChatStore::hashIp($request->getSettings()->getIp($request));
                    (new \App\Service\SongFeedback\SongFeedbackStore())->recordZeroSearch(
                        $station->getRadioConfigDir(),
                        $searchPhrase,
                        $ipHash
                    );
                }
            } catch (\Throwable) {
                // Never break song request search if analytics write fails.
            }
        }

        return $outResponse;
    }

    private function findActiveProgram(Station $station, CarbonImmutable $now): ?StationPlaylist
    {
        $matches = [];
        foreach ($station->playlists as $playlist) {
            if (
                !$playlist->is_enabled
                || 'program' !== $playlist->category
                || !is_array($playlist->program_config)
                || 0 === $playlist->schedule_items->count()
            ) {
                continue;
            }

            if (!$this->scheduler->isPlaylistScheduledToPlayNow($playlist, $now, true)) {
                continue;
            }

            $isRecorded = 'recorded' === ($playlist->program_config['mode'] ?? null);
            $policy = (string)($playlist->program_config['request_policy'] ?? 'all');
            $matches[] = [
                'playlist' => $playlist,
                'recorded' => $isRecorded ? 1 : 0,
                'policyRank' => 'all' === $policy ? 1 : 0,
                'id' => $playlist->id,
            ];
        }

        if (empty($matches)) {
            return null;
        }

        usort($matches, static function (array $a, array $b): int {
            return ($a['recorded'] <=> $b['recorded'])
                ?: ($a['policyRank'] <=> $b['policyRank'])
                ?: ($a['id'] <=> $b['id']);
        });

        return $matches[0]['playlist'];
    }

    /**
     * @param Station $station
     * @return int[]
     */
    private function getPlaylists(
        Station $station,
        ?StationPlaylist $activeProgram = null,
        string $policy = 'all'
    ): array {
        if ('program_only' === $policy && null !== $activeProgram) {
            $stationPlaylistIds = [];
            foreach ($station->playlists as $sp) {
                if ($sp->include_in_requests) {
                    $stationPlaylistIds[$sp->id] = true;
                }
            }

            $ids = [];
            if ($activeProgram->include_in_requests || $activeProgram->id > 0) {
                $ids[] = $activeProgram->id;
            }
            $extras = is_array($activeProgram->program_config['extra_music_sources'] ?? null)
                ? $activeProgram->program_config['extra_music_sources']
                : [];
            foreach ($extras as $src) {
                $extraId = (int)($src['playlist_id'] ?? 0);
                if ($extraId > 0 && isset($stationPlaylistIds[$extraId])) {
                    $ids[] = $extraId;
                }
            }

            return array_values(array_unique($ids));
        }

        $item = $this->psr6Cache->getItem('station_' . $station->id . '_requestable_playlists_all');

        if (!$item->isHit()) {
            $playlists = $this->em->createQuery(
                <<<DQL
                SELECT sp FROM App\Entity\StationPlaylist sp
                WHERE sp.station = :station
                AND sp.include_in_requests = 1
                DQL
            )->setParameter('station', $station)
                ->toIterable();

            $ids = [];
            $now = CarbonImmutable::now($station->getTimezoneObject());

            /** @var StationPlaylist $playlist */
            foreach ($playlists as $playlist) {
                if (
                    in_array($playlist->category, ['music', 'program'], true)
                    || ($playlist->is_enabled && $this->scheduler->isPlaylistScheduledToPlayNow($playlist, $now, true))
                ) {
                    $ids[] = $playlist->id;
                }
            }

            $item->set($ids);
            $item->expiresAfter(60);

            $this->psr6Cache->save($item);
        }

        return $item->get();
    }
}
