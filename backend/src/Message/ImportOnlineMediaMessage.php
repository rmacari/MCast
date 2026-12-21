<?php

declare(strict_types=1);

namespace App\Message;

use App\MessageQueue\QueueNames;

/**
 * Asks the media worker to download, validate and import one online track.
 */
final class ImportOnlineMediaMessage extends AbstractMessage
{
    public int $station_id = 0;

    public string $job_id = '';

    /** @var array<string, mixed> */
    public array $track = [];

    public string $target_directory = '';

    /** @var list<int> */
    public array $playlist_ids = [];

    public function getQueue(): QueueNames
    {
        return QueueNames::SlowMedia;
    }
}
