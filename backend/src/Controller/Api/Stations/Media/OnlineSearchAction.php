<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Media;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Online\InternetArchiveProvider;
use App\Media\Online\JamendoProvider;
use App\Media\Online\OnlineConfigStore;
use App\Media\Online\SearchProviderInterface;
use App\Media\Online\YouTubeProvider;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Searches the configured online catalogs (Internet Archive and Jamendo).
 */
final readonly class OnlineSearchAction implements SingleActionInterface
{
    public function __construct(
        private Client $client,
        private OnlineConfigStore $store
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $keys = $this->store->getKeys($station->getRadioConfigDir());

        $query = trim((string)$request->getQueryParam('q', ''));
        $requestedSources = array_values(array_filter(array_map(
            static fn(mixed $value): string => is_string($value) ? trim($value) : '',
            explode(',', (string)$request->getQueryParam('sources', ''))
        )));

        /** @var list<SearchProviderInterface> $providers */
        $providers = [
            new InternetArchiveProvider($this->client),
            new JamendoProvider($this->client),
            new YouTubeProvider(),
        ];

        $rows = [];
        $errors = [];
        $sources = [];

        foreach ($providers as $provider) {
            $source = $provider->getSource();
            if ([] !== $requestedSources && !in_array($source, $requestedSources, true)) {
                continue;
            }

            $configured = $provider->isConfigured($keys);
            $sources[] = [
                'source' => $source,
                'configured' => $configured,
            ];

            if (!$configured || mb_strlen($query) < 2) {
                continue;
            }

            try {
                foreach ($provider->search($query, 20, $keys) as $track) {
                    $rows[] = $track->toArray();
                }
            } catch (Throwable) {
                $errors[$source] = 'search_failed';
            }
        }

        return $response->withJson([
            'query' => $query,
            'rows' => $rows,
            'errors' => $errors,
            'sources' => $sources,
        ]);
    }
}
