<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Requests;

use App\Container\EntityManagerAwareTrait;
use App\Controller\SingleActionInterface;
use App\Entity\Api\Status;
use App\Entity\Repository\StationMediaRepository;
use App\Entity\Repository\StationRequestRepository;
use App\Entity\Station;
use App\Entity\StationRequest;
use App\Entity\User;
use App\Enums\StationFeatures;
use App\Enums\StationPermissions;
use App\Exception\Http\CannotCompleteActionException;
use App\Exception\Http\InvalidRequestAttribute;
use App\Http\Response;
use App\Http\ServerRequest;
use App\OpenApi;
use App\Radio\Frontend\Blocklist\BlocklistParser;
use App\Service\AiAnnouncers\RequestModerationService;
use App\Service\AiAnnouncers\Store as AiAnnouncersStore;
use App\Service\Requests\PublicRequestPolicy;
use App\Service\DeviceDetector;
use App\Utilities\Time;
use App\Utilities\Types;
use Carbon\CarbonImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;

#[
    OA\Post(
        path: '/station/{station_id}/request/{request_id}',
        operationId: 'submitSongRequest',
        summary: 'Submit a song request.',
        security: [],
        tags: [OpenApi::TAG_PUBLIC_STATIONS],
        parameters: [
            new OA\Parameter(ref: OpenApi::REF_STATION_ID_REQUIRED),
            new OA\Parameter(
                name: 'request_id',
                description: 'The requestable song ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string')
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
final class SubmitAction implements SingleActionInterface
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationMediaRepository $mediaRepo,
        private readonly StationRequestRepository $requestRepo,
        private readonly DeviceDetector $deviceDetector,
        private readonly BlocklistParser $blocklistParser,
        private readonly AiAnnouncersStore $aiStore,
        private readonly RequestModerationService $requestModeration,
        private readonly PublicRequestPolicy $publicRequestPolicy
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $trackId = Types::string($params['media_id']);

        $settings = $request->getSettings();

        // Verify that the station supports requests.
        $station = $request->getStation();
        StationFeatures::Requests->assertSupportedForStation($station, $settings);

        try {
            $user = $request->getUser();
        } catch (InvalidRequestAttribute) {
            $user = null;
        }

        $loggedInName = ($user instanceof User) ? trim((string)$user->getName()) : '';

        // Only operators of THIS station bypass public request rules; a logged-in
        // user without station permission must follow the same rules as listeners.
        $isOperator = ($user instanceof User)
            && $request->getAcl()->isAllowed(StationPermissions::Broadcasting, $station);

        $ip = $settings->getIp($request);
        $userAgent = $request->getHeaderLine('User-Agent');

        // Forbid web crawlers from using this feature.
        $dd = $this->deviceDetector->parse($userAgent);

        if ($dd->isBot) {
            throw CannotCompleteActionException::submitRequest(
                $request,
                __('Search engine crawlers are not permitted to use this feature.')
            );
        }

        // Check frontend blocklist and apply it to requests.
        if (!$this->blocklistParser->isAllowed($station, $ip, $userAgent)) {
            throw CannotCompleteActionException::submitRequest(
                $request,
                __('You are not permitted to submit requests.')
            );
        }

        // Verify that Track ID exists with station.
        $mediaItem = $this->mediaRepo->requireByUniqueId($trackId, $station);

        if (!$mediaItem->isRequestable()) {
            throw CannotCompleteActionException::submitRequest(
                $request,
                __('This track is not requestable.')
            );
        }

        // Public listener rules: program policy + off-block throttle (ZERO restrictions for internal/authenticated operators).
        if (!$isOperator) {
            $this->assertPublicRequestPolicy($request, $station, $mediaItem);
        }

        // Check if the song is already enqueued as a request.
        if ($this->requestRepo->isTrackPending($mediaItem, $station)) {
            throw CannotCompleteActionException::submitRequest(
                $request,
                __('This song was already requested and will play soon.')
            );
        }

        // Check the most recent song history.
        if ($this->requestRepo->hasPlayedRecently($mediaItem, $station)) {
            throw CannotCompleteActionException::submitRequest(
                $request,
                __('This song or artist has been played too recently. Wait a while before requesting it again.')
            );
        }

        if (!$isOperator) {
            // Check for any request (on any station) within the last $threshold_seconds.
            $thresholdMins = $station->request_delay ?? 5;
            $thresholdSeconds = $thresholdMins * 60;

            // Always have a minimum threshold to avoid flooding.
            if ($thresholdSeconds < 60) {
                $thresholdSeconds = 15;
            }

            $now = Time::nowUtc();

            /** @var StationRequest|null $latestRequest */
            $latestRequest = $this->em->createQuery(
                <<<'DQL'
                    SELECT sr FROM App\Entity\StationRequest sr
                    WHERE sr.ip = :user_ip
                    AND sr.timestamp >= :threshold
                    ORDER BY sr.timestamp DESC
                DQL
            )->setParameter('user_ip', $ip)
                ->setParameter('threshold', $now->subSeconds($thresholdSeconds))
                ->setMaxResults(1)
                ->getOneOrNullResult();

            if ($latestRequest !== null) {
                $requestsAvailableTime = CarbonImmutable::instance($latestRequest->timestamp)
                    ->addSeconds($thresholdSeconds);

                $requestsAvailableIn = $now->diffInUTCMinutes($requestsAvailableTime, true);

                throw CannotCompleteActionException::submitRequest(
                    $request,
                    sprintf(
                        __(
                            'You have submitted a request too recently! '
                            . 'Please wait %d minutes before submitting another one.'
                        ),
                        round($requestsAvailableIn, 2)
                    ),
                );
            }
        }

        // Parse optional personalized announcement payload (public untrusted data).
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            $body = [];
        }
        $announceEnabled = (bool)($body['announce_enabled'] ?? false);
        $rawRequester = is_string($body['requester_name'] ?? null) ? $body['requester_name'] : '';
        if ($announceEnabled && '' === trim($rawRequester) && '' !== $loggedInName) {
            $rawRequester = $loggedInName;
        }
        $hasDedication = $announceEnabled && (bool)($body['has_dedication'] ?? false);
        $rawDedicatee = $hasDedication && is_string($body['dedicatee_name'] ?? null) ? $body['dedicatee_name'] : '';
        $idempotencyKey = is_string($body['idempotency_key'] ?? null)
            ? substr(trim($body['idempotency_key']), 0, 80)
            : '';

        $configDir = $station->getRadioConfigDir();

        // Idempotency guard against duplicate clicks / retries.
        if ($idempotencyKey !== '' && $this->aiStore->findRequestMetaByIdempotencyKey($configDir, $idempotencyKey) !== null) {
            return $response->withJson(
                new Status(true, __('Your request has been submitted and will be played soon.'))
            );
        }

        $aiConfig = $this->aiStore->read($configDir);
        $stationAllowsRequestAnnouncements = (bool)($aiConfig['automation']['request_announcements_enabled'] ?? true)
            && !empty($aiConfig['announcers']);

        $meta = null;
        $fallbackNotice = false;

        if ($announceEnabled && $stationAllowsRequestAnnouncements) {
            if (trim($rawRequester) === '') {
                throw CannotCompleteActionException::submitRequest(
                    $request,
                    __('Please enter your name so the announcer can mention your request, or uncheck the announcement option.')
                );
            }
            if ($hasDedication && trim($rawDedicatee) === '') {
                throw CannotCompleteActionException::submitRequest(
                    $request,
                    __('Please enter who you want to dedicate this song to, or uncheck the dedication option.')
                );
            }

            $autoFilterEnabled = !isset($aiConfig['automation']['request_filter_auto_enabled'])
                || (bool)$aiConfig['automation']['request_filter_auto_enabled'];
            $aiFilterEnabled = !isset($aiConfig['automation']['request_filter_ai_enabled'])
                || (bool)$aiConfig['automation']['request_filter_ai_enabled'];
            $filterAction = (string)($aiConfig['automation']['request_filter_action'] ?? 'block_with_notice');
            $customTerms = is_array($aiConfig['automation']['request_blocked_terms'] ?? null)
                ? $aiConfig['automation']['request_blocked_terms']
                : [];

            $reqCheck = $this->requestModeration->validateName($rawRequester, $customTerms, $autoFilterEnabled);
            $dedCheck = $hasDedication
                ? $this->requestModeration->validateName($rawDedicatee, $customTerms, $autoFilterEnabled)
                : ['ok' => true, 'name' => '', 'reason' => 'ok'];

            $approved = false;
            $moderationReason = 'ok';
            if (!$reqCheck['ok']) {
                $moderationReason = 'local_requester_' . $reqCheck['reason'];
            } elseif (!$dedCheck['ok']) {
                $moderationReason = 'local_dedicatee_' . $dedCheck['reason'];
            } elseif ($aiFilterEnabled) {
                $deepseekKey = (string)($aiConfig['keys']['deepseek'] ?? '');
                $aiMod = $this->requestModeration->moderateNamesWithAiDetailed(
                    $reqCheck['name'],
                    $hasDedication ? $dedCheck['name'] : null,
                    $deepseekKey
                );
                $approved = $aiMod['ok'];
                $moderationReason = $aiMod['reason'];
            } else {
                $approved = true;
            }

            if ($approved) {
                $meta = [
                    'announce_enabled' => true,
                    'requester_name' => $reqCheck['name'],
                    'has_dedication' => $hasDedication,
                    'dedicatee_name' => $hasDedication ? $dedCheck['name'] : '',
                    'moderation_status' => 'approved',
                    'moderation_reason' => 'ok',
                    'idempotency_key' => $idempotencyKey,
                    'created_at' => time(),
                ];
            } else {
                // External moderation outage -> safe generic announcement WITHOUT reading names.
                // Local validation failure or AI UNSAFE -> block with notice or strip and accept per station setting.
                $isExternalOutage = in_array(
                    $moderationReason,
                    ['ai_moderation_missing_key', 'ai_moderation_timeout', 'ai_moderation_http_error', 'ai_moderation_invalid_response'],
                    true
                );

                if (!$isExternalOutage && 'block_with_notice' === $filterAction) {
                    throw CannotCompleteActionException::submitRequest(
                        $request,
                        $this->buildFilterNotice($moderationReason)
                    );
                }

                $fallbackNotice = true;
                $meta = [
                    'announce_enabled' => false,
                    'requester_name' => '',
                    'has_dedication' => false,
                    'dedicatee_name' => '',
                    'moderation_status' => $isExternalOutage ? 'generic_no_names' : 'fallback_no_announcement',
                    'moderation_reason' => $moderationReason, // PII-free technical reason
                    'idempotency_key' => $idempotencyKey,
                    'created_at' => time(),
                ];
            }
        } elseif ($idempotencyKey !== '') {
            $meta = [
                'announce_enabled' => false,
                'requester_name' => '',
                'has_dedication' => false,
                'dedicatee_name' => '',
                'moderation_status' => 'disabled_by_user_or_station',
                'idempotency_key' => $idempotencyKey,
                'created_at' => time(),
            ];
        }

        // Save request locally (authenticated operators may pass skip_delay=true to jump straight to the top of the queue).
        $skipDelay = $isOperator && (bool)($body['skip_delay'] ?? false);
        $record = new StationRequest($station, $mediaItem, $ip, $skipDelay);
        if ($skipDelay) {
            // Mark played_at immediately so AutoDJ Queue builder never enqueues a duplicate copy at the tail.
            $record->played_at = \App\Utilities\Time::nowUtc();
        }
        $this->em->persist($record);
        $this->em->flush();

        if (!$isOperator) {
            // Two concurrent submits could both pass the pre-insert delay check.
            // Re-count after the insert; if both landed, drop this one.
            $thresholdSeconds = max(60, ((int)($station->request_delay ?? 5)) * 60);
            $nowCheck = Time::nowUtc();
            $recentCount = (int)$this->em->createQuery(
                'SELECT COUNT(sr.id) FROM App\Entity\StationRequest sr WHERE sr.ip = :ip AND sr.timestamp >= :threshold'
            )->setParameter('ip', $ip)
                ->setParameter('threshold', $nowCheck->subSeconds($thresholdSeconds))
                ->getSingleScalarResult();

            if ($recentCount > 1) {
                $this->em->remove($record);
                $this->em->flush();

                throw CannotCompleteActionException::submitRequest(
                    $request,
                    __('You have submitted a request too recently! Please wait before submitting another one.')
                );
            }
        }

        if ($meta !== null && $record->id !== null) {
            $this->aiStore->saveRequestMeta($configDir, $record->id, $meta);
        }

        if (
            !$isOperator
            && $station->backend_config->public_chat_enabled
            && $station->backend_config->public_chat_show_request_events
        ) {
            try {
                $reqBy = trim((string)($meta['requester_name'] ?? ''));
                if ('' === $reqBy && '' !== $loggedInName) {
                    $reqBy = $loggedInName;
                }
                if ('' === $reqBy) {
                    $rawBodyName = trim((string)($body['requester_name'] ?? ''));
                    if ('' !== $rawBodyName) {
                        $reqBy = mb_substr($rawBodyName, 0, 40, 'UTF-8');
                    }
                }
                $reqTo = (!empty($meta['has_dedication']) && '' !== trim((string)($meta['dedicatee_name'] ?? '')))
                    ? trim((string)$meta['dedicatee_name'])
                    : '';
                $titleStr = trim((string)($mediaItem->title ?? ''));
                $artistStr = trim((string)($mediaItem->artist ?? ''));
                $songLabel = '' !== $artistStr ? "{$titleStr} – {$artistStr}" : $titleStr;
                $who = '' !== $reqBy ? $reqBy : 'Um ouvinte';
                $sysText = '' !== $reqTo
                    ? "🎵 {$who} pediu \"{$songLabel}\" para {$reqTo}"
                    : "🎵 {$who} pediu \"{$songLabel}\"";
                (new \App\Service\PublicChat\PublicChatStore())->appendMessage($configDir, [
                    'type' => 'system',
                    'author' => (string)($station->name ?: 'Rádio'),
                    'text' => $sysText,
                ]);
            } catch (\Throwable) {
            }
        }

        if ($skipDelay) {
            $nextUnsent = $this->em->createQuery(
                'SELECT sq FROM App\Entity\StationQueue sq WHERE sq.station = :station AND sq.is_played = 0 AND sq.sent_to_autodj = 0 ORDER BY sq.timestamp_cued ASC'
            )->setParameter('station', $station)->setMaxResults(1)->getOneOrNullResult();
            $ts = ($nextUnsent instanceof \App\Entity\StationQueue)
                ? $nextUnsent->timestamp_cued->modify('-10 seconds')
                : \App\Utilities\Time::nowUtc();

            $queueRow = \App\Entity\StationQueue::fromRequest($record);
            $queueRow->timestamp_cued = $ts;
            $queueRow->timestamp_played = $ts;
            $queueRow->is_visible = true;
            $this->em->persist($queueRow);
            $this->em->flush();

            // Prepare AI request announcement immediately for this top-of-queue track (mixed or separated).
            try {
                $http = new \GuzzleHttp\Client();
                $interventions = new \App\Service\AiAnnouncers\InterventionService(
                    $this->aiStore,
                    new \App\Service\AiAnnouncers\TextGenerator($http),
                    new \App\Service\AiAnnouncers\VoiceGenerator($http),
                    $this->em,
                );
                $gen = $interventions->prepareForTrack(
                    $configDir,
                    ($station->timezone ?? '') ?: 'UTC',
                    [
                        'target_song_id' => (string)$queueRow->song_id,
                        'target_queue_id' => $queueRow->id,
                        'request_id' => $record->id,
                        'artist' => (string)($mediaItem->artist ?? ''),
                        'title' => (string)($mediaItem->title ?? ''),
                        'intro_seconds' => $mediaItem->extra_metadata->intro_seconds,
                        'active_programs' => $this->collectActivePrograms($station),
                    ],
                );
                if (is_array($gen) && ($gen['effective_mode'] ?? 'separated') === 'separated' && !empty($gen['path'])) {
                    $annName = (string)($gen['announcer_name'] ?? 'MCast IA');
                    $songAnn = \App\Entity\Song::createFromText('Pedido do Ouvinte - ' . $annName);
                    $songAnn->artist = 'Pedido do Ouvinte';
                    $songAnn->title = $annName;
                    $voiceRow = new \App\Entity\StationQueue($station, $songAnn);
                    $voiceRow->autodj_custom_uri = (string)$gen['path'];
                    $voiceRow->duration = (float)($gen['duration'] ?? 8.0);
                    $voiceRow->timestamp_cued = $ts->modify('-5 seconds');
                    $voiceRow->timestamp_played = $ts->modify('-5 seconds');
                    $voiceRow->is_visible = true;
                    $this->em->persist($voiceRow);
                    $this->em->flush();
                }
            } catch (\Throwable) {
                // Never block the play-next song if AI generation fails.
            }

            return $response->withJson(new Status(true, __('Your request has been placed at the top of the queue to play next.')));
        }

        [$minMins, $maxMins] = $this->estimateWaitMinutes($station);

        $topOfHourNotice = false;
        if ($station->backend_config->request_top_of_hour_guard_enabled) {
            $guardMin = max(1, min(15, (int)$station->backend_config->request_top_of_hour_guard_minutes));
            $nowLocal = new \DateTimeImmutable('now', $station->getTimezoneObject());
            $estMin = $nowLocal->modify("+{$minMins} minutes");
            $estMinMinute = (int)$estMin->format('i');

            if ($estMinMinute >= (60 - $guardMin) || $estMinMinute < $guardMin) {
                $extraMins = ($estMinMinute >= (60 - $guardMin))
                    ? ((60 - $estMinMinute) + $guardMin)
                    : ($guardMin - $estMinMinute);
                $minMins += $extraMins;
                $maxMins += $extraMins;
                $topOfHourNotice = true;
            }
        }

        $message = $fallbackNotice
            ? sprintf(
                __('Pedido aceito, mas o nome/dedicatória não foi aprovado pelo filtro da rádio — a música tocará sem anúncio personalizado (espera estimada: %d a %d minutos).'),
                $minMins,
                $maxMins
            )
            : sprintf(
                __('Your request has been submitted and will play soon (estimated wait: about %d to %d minutes).'),
                $minMins,
                $maxMins
            );

        if ($topOfHourNotice) {
            $message .= ' ' . __('Seu pedido entrará logo após a virada da hora!');
        }

        return $response->withJson(new Status(true, $message));
    }

    /**
     * Estimate approximate wait range in minutes before the newly submitted request plays.
     *
     * @return array{0: int, 1: int}
     */
    private function estimateWaitMinutes(\App\Entity\Station $station): array
    {
        $delayMins = max(0, (int)($station->request_delay ?? 5));

        $queuedSeconds = 0.0;
        try {
            $queuedSeconds = (float)$this->em->createQuery(
                <<<'DQL'
                    SELECT COALESCE(SUM(sq.duration), 0)
                    FROM App\Entity\StationQueue sq
                    WHERE sq.station = :station
                    AND sq.is_played = 0
                DQL
            )->setParameter('station', $station)
                ->getSingleScalarResult();
        } catch (\Throwable) {
            $queuedSeconds = 0.0;
        }

        $pendingRequestsAhead = 0;
        try {
            $pendingRequestsAhead = max(0, ((int)$this->em->createQuery(
                <<<'DQL'
                    SELECT COUNT(sr.id)
                    FROM App\Entity\StationRequest sr
                    WHERE sr.station = :station
                    AND sr.played_at IS NULL
                DQL
            )->setParameter('station', $station)
                ->getSingleScalarResult()) - 1);
        } catch (\Throwable) {
            $pendingRequestsAhead = 0;
        }

        $queueMins = (int)round($queuedSeconds / 60);
        $aheadMins = (int)round($pendingRequestsAhead * 3.5);

        $minMins = max(2, $delayMins + $queueMins + $aheadMins);
        $maxMins = max($minMins + 3, ($delayMins * 2) + $queueMins + $aheadMins + 3);

        return [$minMins, $maxMins];
    }

    private function assertPublicRequestPolicy(
        ServerRequest $request,
        Station $station,
        \App\Entity\StationMedia $mediaItem
    ): void {
        $violation = $this->publicRequestPolicy->violation($station, $mediaItem, $this->em);

        if (null !== $violation) {
            throw CannotCompleteActionException::submitRequest($request, $violation);
        }
    }

    /**
     * Collect currently active composed/live programs ordered by shortest window then lowest ID.
     *
     * @return list<array{id: int, name: string, is_enabled: bool}>
     */
    private function collectActivePrograms(Station $station): array
    {
        $now = CarbonImmutable::now($station->getTimezoneObject());
        $curDay = (int)$now->format('N');
        $curHhmm = ((int)$now->format('H') * 100) + (int)$now->format('i');
        $collected = [];

        foreach ($station->playlists as $candPl) {
            if (!$candPl->is_enabled || 'program' !== $candPl->category || !is_array($candPl->program_config)) {
                continue;
            }
            if ('recorded' === ($candPl->program_config['mode'] ?? null)) {
                continue;
            }
            $minWindow = PHP_INT_MAX;
            foreach ($candPl->schedule_items as $sched) {
                $days = $sched->days;
                if ([] !== $days && !in_array($curDay, $days, true)) {
                    continue;
                }
                $sStart = $sched->start_time;
                $sEnd = $sched->end_time;
                $inWindow = ($sStart <= $sEnd)
                    ? ($curHhmm >= $sStart && $curHhmm < $sEnd)
                    : ($curHhmm >= $sStart || $curHhmm < $sEnd);
                if (!$inWindow) {
                    continue;
                }
                $startMin = (intdiv($sStart, 100) * 60) + ($sStart % 100);
                $endMin = (intdiv($sEnd, 100) * 60) + ($sEnd % 100);
                $windowMin = ($sStart <= $sEnd) ? ($endMin - $startMin) : ((1440 - $startMin) + $endMin);
                if ($windowMin > 0 && $windowMin < $minWindow) {
                    $minWindow = $windowMin;
                }
            }
            if ($minWindow === PHP_INT_MAX) {
                continue;
            }
            $collected[] = [
                'id' => (int)$candPl->id,
                'name' => (string)$candPl->name,
                'is_enabled' => true,
                '_window' => $minWindow,
            ];
        }

        usort($collected, static function (array $a, array $b): int {
            return ($a['_window'] <=> $b['_window']) ?: ($a['id'] <=> $b['id']);
        });

        return array_map(static function (array $p): array {
            unset($p['_window']);
            return $p;
        }, $collected);
    }

    private function buildFilterNotice(string $moderationReason): string
    {
        if (str_contains($moderationReason, 'manual_blocked_term')) {
            return __('O nome ou dedicatória contém um termo bloqueado pela rádio. Altere o texto ou desmarque a opção de anúncio pelo locutor.');
        }
        if (str_contains($moderationReason, 'prank_or_double_entendre') || 'ai_moderation_unsafe' === $moderationReason) {
            return __('O nome ou dedicatória não foi aprovado pelo filtro da rádio (conteúdo impróprio ou trocadilho não permitido no ar). Informe um nome real ou desmarque a opção de anúncio pelo locutor.');
        }
        if (
            str_contains($moderationReason, 'blocked_content')
            || str_contains($moderationReason, 'injection_or_link')
            || str_contains($moderationReason, 'disallowed_symbols')
        ) {
            return __('O nome ou dedicatória contém termos ou caracteres não permitidos pela rádio. Corrija o texto ou desmarque a opção de anúncio pelo locutor.');
        }

        return __('O nome ou dedicatória informado é inválido. Use apenas letras (2 a 40 caracteres) ou desmarque a opção de anúncio pelo locutor.');
    }
}
