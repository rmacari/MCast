<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin\StereoTool;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Radio\StereoToolInstaller;
use Psr\Http\Message\ResponseInterface;

final readonly class AutoInstallAction implements SingleActionInterface
{
    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $version = StereoToolInstaller::installOfficialBinary();

        return $response->withJson([
            'success' => true,
            'version' => $version . ' (Plugin)',
            'message' => sprintf('Stereo Tool %s installed successfully from Thimeo.', $version),
        ]);
    }
}
