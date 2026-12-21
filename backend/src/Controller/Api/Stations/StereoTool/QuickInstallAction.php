<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\StereoTool;

use App\Controller\SingleActionInterface;
use App\Entity\Repository\StationRepository;
use App\Environment;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Radio\StereoTool;
use App\Radio\StereoToolInstaller;
use App\Service\Flow\UploadedFile;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

final readonly class QuickInstallAction implements SingleActionInterface
{
    public function __construct(
        private StationRepository $stationRepo,
        private EntityManagerInterface $em,
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $installedNow = false;

        if (!StereoTool::isInstalled()) {
            StereoToolInstaller::installOfficialBinary();
            $installedNow = true;
        }

        $baseDir = Environment::getInstance()->getBaseDirectory();
        $presetPath = $baseDir . '/resources/stereo_tool/mcast-default.sts';
        if (!is_file($presetPath)) {
            throw new RuntimeException('MCast default Stereo Tool preset (mcast-default.sts) not found.');
        }

        $tmpCopy = $station->getRadioTempDir() . '/mcast-default-' . uniqid('', true) . '.sts';
        if (!@copy($presetPath, $tmpCopy)) {
            throw new RuntimeException('Failed to stage MCast default Stereo Tool preset.');
        }

        $uploadedFile = new UploadedFile('mcast-default.sts', $tmpCopy);
        $this->stationRepo->setStereoToolConfiguration($station, $uploadedFile);

        $backendConfig = $station->backend_config;
        $backendConfig->setStereoToolEnabled(true);
        $station->backend_config = $backendConfig;
        $station->needs_restart = true;

        $this->em->persist($station);
        $this->em->flush();

        return $response->withJson([
            'success' => true,
            'binary_installed_now' => $installedNow,
            'version' => StereoTool::getVersion(),
            'needs_restart' => true,
            'message' => $installedNow
                ? 'Binário oficial do Stereo Tool instalado e preset MCast aplicado com sucesso.'
                : 'Preset MCast (.sts) aplicado e Stereo Tool ativado nesta estação.',
        ]);
    }
}
