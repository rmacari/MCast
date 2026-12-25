<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Http\Response;
use App\Http\ServerRequest;
use App\Radio\Adapters;
use App\Radio\Backend\Liquidsoap;
use App\Service\Network\ExternalProcessorMonitorService;
use Psr\Http\Message\ResponseInterface;

/**
 * MCast: Network Diagnostics & Configurable External Processor Auto-Failover API.
 */
final class NetworkDiagnosticsAction
{
    public function __construct(
        private readonly Adapters $adapters,
        private readonly ExternalProcessorMonitorService $monitor,
    ) {
    }

    public function __invoke(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $configDir = $station->getRadioConfigDir();
        $method = strtoupper($request->getMethod());

        if ('GET' === $method) {
            return $response->withJson([
                'failover' => $this->monitor->readStore($configDir),
                'external_processor' => [
                    'configured' => $station->backend_config->hasExternalProcessorConfigured(),
                    'enabled' => (bool)$station->backend_config->external_processor_enabled,
                    'return_url' => $station->backend_config->external_processor_return_url,
                ],
            ]);
        }

        $body = (array)$request->getParsedBody();
        $action = (string)($body['action'] ?? 'run');

        if ('save_config' === $action) {
            $cfgInput = is_array($body['config'] ?? null) ? $body['config'] : $body;
            $saved = $this->monitor->saveConfig($configDir, $cfgInput);
            return $response->withJson([
                'saved' => true,
                'failover' => $saved,
            ]);
        }

        if ('force_check' === $action) {
            $backend = $this->adapters->getBackendAdapter($station);
            $sendCmd = static function (string $cmd) use ($backend, $station): array {
                if ($backend instanceof Liquidsoap) {
                    return $backend->command($station, $cmd);
                }
                return [];
            };
            $res = $this->monitor->tick(
                $configDir,
                (bool)$station->backend_config->external_processor_enabled,
                $station->backend_config->external_processor_return_url,
                $sendCmd,
                null,
                null,
                true
            );
            return $response->withJson($res);
        }

        $diag = $this->monitor->runFullDiagnostics($station);
        if (
            !empty($diag['external_processor']['probe']['ok'])
            && !empty($diag['failover']['state']['auto_bypassed'])
            && (bool)$station->backend_config->external_processor_enabled
        ) {
            $backend = $this->adapters->getBackendAdapter($station);
            $sendCmd = static function (string $cmd) use ($backend, $station): array {
                if ($backend instanceof Liquidsoap) {
                    return $backend->command($station, $cmd);
                }
                return [];
            };
            $res = $this->monitor->tick(
                $configDir,
                (bool)$station->backend_config->external_processor_enabled,
                $station->backend_config->external_processor_return_url,
                $sendCmd,
                null,
                null,
                true
            );
            if (is_array($res['store'] ?? null)) {
                $diag['failover'] = $res['store'];
            }
        }

        return $response->withJson($diag);
    }
}
