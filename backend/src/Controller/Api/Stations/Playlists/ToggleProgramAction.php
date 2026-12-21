<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Playlists;

use App\Container\EntityManagerAwareTrait;
use App\Entity\Repository\StationPlaylistRepository;
use App\Http\Response;
use App\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;

/**
 * MCast: Toggle a Radio Program (and all its linked Intro/Outro/Insertion playlists) ON or OFF together.
 */
final class ToggleProgramAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationPlaylistRepository $playlistRepo
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $id = (int)($params['id'] ?? 0);

        $playlist = $this->playlistRepo->requireForStation($id, $station);
        $newState = !$playlist->is_enabled;
        $playlist->is_enabled = $newState;
        $this->em->persist($playlist);

        $cfg = $playlist->program_config ?? [];
        $linkedIds = [];
        if (!empty($cfg['intro_playlist_id'])) {
            $linkedIds[] = (int)$cfg['intro_playlist_id'];
        }
        if (!empty($cfg['outro_playlist_id'])) {
            $linkedIds[] = (int)$cfg['outro_playlist_id'];
        }
        foreach ((array)($cfg['insertions'] ?? []) as $ins) {
            if (!empty($ins['playlist_id'])) {
                $linkedIds[] = (int)$ins['playlist_id'];
            }
        }
        foreach ((array)($cfg['extra_music_sources'] ?? []) as $src) {
            if (!empty($src['playlist_id'])) {
                $linkedIds[] = (int)$src['playlist_id'];
            }
        }

        foreach (array_unique($linkedIds) as $linkedId) {
            if ($linkedId <= 0 || $linkedId === $playlist->id) {
                continue;
            }
            $linked = $this->playlistRepo->findForStation($linkedId, $station);
            if (null !== $linked) {
                $linked->is_enabled = $newState;
                $this->em->persist($linked);
            }
        }

        $this->em->flush();

        return $response->withJson([
            'success' => true,
            'is_enabled' => $newState,
            'message' => $newState
                ? sprintf('Programa "%s" ativado.', $playlist->name)
                : sprintf('Programa "%s" desativado.', $playlist->name),
        ]);
    }
}
