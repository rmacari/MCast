<?php
/**
 * Run: php tests/Standalone/OnlineMediaTest.php (no Composer install or API calls).
 */
declare(strict_types=1);

namespace GuzzleHttp {
    final class Client
    {
        /** @var list<array{0: string, 1: string, 2: array}> */
        public array $requests = [];

        /** @var list<array{status: int, body: string}> */
        public array $responses = [];

        public function request(string $method, string $url, array $options = []): object
        {
            $this->requests[] = [$method, $url, $options];
            $next = array_shift($this->responses) ?? ['status' => 200, 'body' => '{}'];

            return new class($next['status'], $next['body']) {
                public function __construct(private int $status, private string $body) {}

                public function getStatusCode(): int
                {
                    return $this->status;
                }

                public function getBody(): object
                {
                    $body = $this->body;

                    return new class($body) {
                        public function __construct(private string $body) {}

                        public function __toString(): string
                        {
                            return $this->body;
                        }

                        public function eof(): bool
                        {
                            return true;
                        }

                        public function read(int $length): string
                        {
                            return '';
                        }

                        public function close(): void {}
                    };
                }

                public function getHeaderLine(string $name): string
                {
                    return '';
                }
            };
        }
    }
}

namespace {
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/TrackSources.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/OnlineTrack.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/UrlGuard.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/QualityGate.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/TargetPath.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/OnlineConfigStore.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/SearchProviderInterface.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/InternetArchiveProvider.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/JamendoProvider.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/SpotifyResolver.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/YouTubeProvider.php';
    require dirname(__DIR__, 2) . '/backend/src/Media/Online/WebAudioResolver.php';

    use App\Media\Online\InternetArchiveProvider;
    use App\Media\Online\JamendoProvider;
    use App\Media\Online\OnlineConfigStore;
    use App\Media\Online\OnlineTrack;
    use App\Media\Online\QualityGate;
    use App\Media\Online\SpotifyResolver;
    use App\Media\Online\TargetPath;
    use App\Media\Online\TrackSources;
    use App\Media\Online\UrlGuard;
    use App\Media\Online\WebAudioResolver;
    use App\Media\Online\YouTubeProvider;
    use GuzzleHttp\Client;

    $checks = 0;

    function check(bool $condition, string $message): void
    {
        global $checks;
        $checks++;

        if (!$condition) {
            throw new RuntimeException('FAIL: ' . $message);
        }
    }

    function expectException(callable $callback, string $needle, string $message): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            check(str_contains($e->getMessage(), $needle), $message . ' (got: ' . $e->getMessage() . ')');

            return;
        }

        throw new RuntimeException('FAIL (no exception): ' . $message);
    }

    // ---- OnlineTrack -------------------------------------------------------
    $track = new OnlineTrack(
        source: TrackSources::SPOTIFY,
        sourceId: '4uLU6hMCjMI75M1A2tKUQC',
        title: 'How You Remind Me',
        artist: 'Nickelback',
        durationSeconds: 220,
        coverUrl: 'https://i.scdn.co/image/abc',
    );

    $roundTrip = OnlineTrack::fromArray($track->toArray());
    check($roundTrip->title === 'How You Remind Me', 'OnlineTrack round-trips the title');
    check($roundTrip->durationSeconds === 220, 'OnlineTrack round-trips the duration');
    check($roundTrip->getKey() === 'spotify:4uLU6hMCjMI75M1A2tKUQC', 'OnlineTrack builds the dedupe key');

    expectException(
        fn() => new OnlineTrack(source: 'piracy', sourceId: 'x', title: 'x'),
        'Unknown online media source',
        'OnlineTrack rejects unknown sources'
    );
    expectException(
        fn() => new OnlineTrack(source: TrackSources::URL, sourceId: 'x', title: ''),
        'no title',
        'OnlineTrack requires a title'
    );
    expectException(
        fn() => new OnlineTrack(
            source: TrackSources::URL,
            sourceId: 'x',
            title: 'x',
            audioUrl: 'javascript:alert(1)'
        ),
        'Invalid online media URL',
        'OnlineTrack only accepts http(s) URLs'
    );

    // ---- TargetPath --------------------------------------------------------
    check(
        TargetPath::sanitizeDirectory('../etc/../Rock') === 'etc/Rock',
        'TargetPath removes traversal segments'
    );
    check(
        TargetPath::sanitizeDirectory('Rock/Sub Folder') === 'Rock/Sub Folder',
        'TargetPath keeps regular nested folders'
    );
    check(
        TargetPath::sanitizeDirectory('Rock\\..\\x') === 'Rock/x',
        'TargetPath handles Windows separators and traversal'
    );
    check(
        TargetPath::buildFilename('AC/DC', 'Back: in Black', 'mp3') === 'ACDC - Back in Black.mp3',
        'TargetPath strips filesystem reserved characters'
    );
    check(
        TargetPath::buildFilename('', '', 'exe') === 'audio.mp3',
        'TargetPath falls back to audio.mp3 for unsafe extensions'
    );
    check(
        TargetPath::buildFilename('Artist', 'Title', 'flac') === 'Artist - Title.flac',
        'TargetPath keeps known extensions'
    );

    $existing = [
        'Rock/Artist - Title.mp3' => true,
        'Rock/Artist - Title (2).mp3' => true,
    ];
    check(
        TargetPath::uniquePath(
            static fn(string $path): bool => isset($existing[$path]),
            'Rock',
            'Artist - Title.mp3'
        ) === 'Rock/Artist - Title (3).mp3',
        'TargetPath resolves duplicate file names'
    );

    // ---- UrlGuard ----------------------------------------------------------
    $guard = new UrlGuard();
    $resolver = static fn(string $host): array => ['93.184.216.34'];

    check(
        $guard->assertSafe('https://example.com/a.mp3?x=1', [], $resolver)
            === 'https://example.com/a.mp3?x=1',
        'UrlGuard accepts a public https URL'
    );

    expectException(
        fn() => $guard->assertSafe('ftp://example.com/a.mp3', [], $resolver),
        'invalid_scheme',
        'UrlGuard rejects non-http schemes'
    );
    expectException(
        fn() => $guard->assertSafe('https://user:pass@example.com/a.mp3', [], $resolver),
        'invalid_credentials',
        'UrlGuard rejects credentials in the URL'
    );
    expectException(
        fn() => $guard->assertSafe('http://localhost/a.mp3', [], $resolver),
        'blocked_host',
        'UrlGuard blocks localhost'
    );
    expectException(
        fn() => $guard->assertSafe('http://127.0.0.1/a.mp3', [], $resolver),
        'blocked_ip',
        'UrlGuard blocks loopback IPs'
    );
    expectException(
        fn() => $guard->assertSafe('http://169.254.169.254/latest/meta-data', [], $resolver),
        'blocked_ip',
        'UrlGuard blocks cloud metadata IPs'
    );
    expectException(
        fn() => $guard->assertSafe('http://10.0.0.5/a.mp3', [], $resolver),
        'blocked_ip',
        'UrlGuard blocks private IPv4 ranges'
    );
    expectException(
        fn() => $guard->assertSafe('http://[::1]/a.mp3', [], $resolver),
        'blocked_ip',
        'UrlGuard blocks IPv6 loopback'
    );
    expectException(
        fn() => $guard->assertSafe('http://example.com/a.mp3', [], static fn(string $host): array => []),
        'unresolved_host',
        'UrlGuard refuses hosts that do not resolve'
    );
    expectException(
        fn() => $guard->assertSafe('https://evil.example/a.mp3', ['archive.org'], $resolver),
        'host_not_allowed',
        'UrlGuard enforces the source allowlist'
    );
    check(
        $guard->assertSafe('https://archive.org/download/x/a.mp3', ['archive.org'], $resolver)
            === 'https://archive.org/download/x/a.mp3',
        'UrlGuard accepts allowlisted hosts'
    );
    expectException(
        fn() => $guard->assertSafe(
            'http://[::ffff:127.0.0.1]/a.mp3',
            [],
            $resolver
        ),
        'blocked_ip',
        'UrlGuard blocks IPv4-mapped IPv6 loopback'
    );

    // ---- QualityGate -------------------------------------------------------
    $gate = new QualityGate();
    $probe = [
        'audio_streams' => 1,
        'video_streams' => 0,
        'duration' => 180.0,
        'bitrate_kbps' => 192,
        'sample_rate' => 44100,
        'lossless' => false,
    ];

    check($gate->check($probe, 5_000_000)['ok'] === true, 'QualityGate accepts a healthy MP3');
    check(
        $gate->check(['bitrate_kbps' => 96] + $probe, 5_000_000) === [
            'ok' => false,
            'code' => 'bitrate_low',
            'detail' => '96 kbps',
        ],
        'QualityGate rejects low bitrate and reports the measured value'
    );
    check(
        $gate->check(['bitrate_kbps' => 192] + $probe, 5_000_000)['ok'] === true,
        'QualityGate accepts exactly 192 kbps (minimum)'
    );
    check(
        $gate->check(['bitrate_kbps' => 191] + $probe, 5_000_000)['code'] === 'bitrate_low',
        'QualityGate rejects 191 kbps'
    );
    check(
        $gate->check(['bitrate_kbps' => 320] + $probe, 5_000_000)['preferred'] === true,
        'QualityGate marks 320 kbps as preferred'
    );
    check(
        $gate->check(['bitrate_kbps' => 192] + $probe, 5_000_000)['preferred'] === false,
        'QualityGate does not mark 192 kbps as preferred'
    );
    check(
        $gate->check(['bitrate_kbps' => 160] + $probe, 5_000_000)['code'] === 'bitrate_low',
        'QualityGate still rejects 160 kbps without the resolver exception'
    );
    $resolverGate = $gate->check(
        ['bitrate_kbps' => 160] + $probe,
        5_000_000,
        \App\Media\Online\QualityGate::MIN_RESOLVER_BITRATE_KBPS
    );
    check($resolverGate['ok'] === true, 'QualityGate accepts 160 kbps for the Spotify resolver');
    check(
        $resolverGate['source_below_standard'] === true,
        'QualityGate flags the Spotify resolver source as below the standard'
    );
    check(
        $gate->check(
            ['bitrate_kbps' => 159] + $probe,
            5_000_000,
            \App\Media\Online\QualityGate::MIN_RESOLVER_BITRATE_KBPS
        )['code'] === 'bitrate_low',
        'QualityGate rejects 159 kbps even for the Spotify resolver'
    );
    check(
        $gate->check(['bitrate_kbps' => 0, 'lossless' => true] + $probe, 20_000_000)['ok'] === true,
        'QualityGate exempts lossless files from the bitrate floor'
    );
    check(
        $gate->check(['video_streams' => 1] + $probe, 5_000_000)['code'] === 'video_stream',
        'QualityGate rejects files with a video stream'
    );
    check(
        $gate->check(['audio_streams' => 0] + $probe, 5_000_000)['code'] === 'no_audio_stream',
        'QualityGate rejects files without audio'
    );
    check(
        $gate->check(['duration' => 10.0] + $probe, 5_000_000)['code'] === 'duration_short',
        'QualityGate rejects short clips'
    );
    check(
        $gate->check(['duration' => 2000.0] + $probe, 5_000_000)['code'] === 'duration_long',
        'QualityGate rejects longer than 30 minutes'
    );
    check(
        $gate->check(['sample_rate' => 22050] + $probe, 5_000_000)['code'] === 'sample_rate_low',
        'QualityGate rejects low sample rates'
    );
    check(
        $gate->check($probe, 200_000_000)['code'] === 'file_too_large',
        'QualityGate rejects files above the size limit'
    );

    // ---- InternetArchiveProvider ------------------------------------------
    $searchJson = [
        'response' => [
            'docs' => [
                ['identifier' => 'item-a', 'title' => 'Track A', 'creator' => 'Artist A', 'year' => '1999'],
                ['identifier' => '', 'title' => 'Invalid'],
            ],
        ],
    ];
    $docs = InternetArchiveProvider::documents($searchJson, 10);
    check(count($docs) === 1 && $docs[0]['identifier'] === 'item-a', 'IA parser drops documents without identifier');

    $iaTrack = InternetArchiveProvider::trackFromMetadata(
        ['identifier' => 'item-a', 'title' => 'Track A', 'creator' => 'Artist A', 'year' => '1999'],
        [
            'metadata' => ['title' => 'Track A', 'creator' => ['Artist A'], 'licenseurl' => 'https://cc/by'],
            'files' => [
                ['name' => 'cover.jpg', 'format' => 'JPEG'],
                ['name' => 'track a.mp3', 'format' => 'VBR MP3', 'length' => '3:45', 'size' => '5242880'],
            ],
        ]
    );

    check(null !== $iaTrack, 'IA builder produces a track');
    check($iaTrack->title === 'Track A', 'IA reads the title');
    check($iaTrack->artist === 'Artist A', 'IA joins creator arrays');
    check($iaTrack->durationSeconds === 225, 'IA parses m:ss durations');
    check($iaTrack->sizeBytes === 5242880, 'IA parses sizes');
    check(
        $iaTrack->audioUrl === 'https://archive.org/download/item-a/track%20a.mp3',
        'IA builds the download URL'
    );
    check($iaTrack->coverUrl === 'https://archive.org/services/img/item-a', 'IA builds the cover URL');
    check(InternetArchiveProvider::parseLength('213.45') === 213, 'IA parses numeric lengths');
    check(InternetArchiveProvider::parseLength('1:02:03') === 3723, 'IA parses h:mm:ss lengths');

    // ---- JamendoProvider ---------------------------------------------------
    $jamendoJson = [
        'results' => [
            [
                'id' => 123,
                'name' => 'Jam Track',
                'artist_name' => 'Jam Artist',
                'album_name' => 'Jam Album',
                'duration' => 201,
                'image' => 'https://usercontent.jamendo.com/cover.jpg',
                'audio' => 'https://prod-1.storage.jamendo.com/audio.mp3',
                'audiodownload' => 'https://prod-1.storage.jamendo.com/download.mp3',
                'audiodownload_allowed' => true,
                'license_ccurl' => 'https://creativecommons.org/licenses/by/4.0/',
                'releasedate' => '2024-05-01',
                'musicinfo' => ['tags' => ['genres' => ['rock']]],
            ],
            ['id' => 124, 'name' => 'No audio'],
        ],
    ];
    $jamendoTracks = JamendoProvider::tracksFromResponse($jamendoJson);
    check(count($jamendoTracks) === 1, 'Jamendo parser skips tracks without audio');
    check($jamendoTracks[0]->source === 'jamendo', 'Jamendo sets the source');
    check($jamendoTracks[0]->audioUrl === 'https://prod-1.storage.jamendo.com/download.mp3', 'Jamendo prefers the download URL');
    check($jamendoTracks[0]->year === '2024', 'Jamendo reads the release year');
    check($jamendoTracks[0]->genre === 'rock', 'Jamendo reads the genre');
    check($jamendoTracks[0]->durationSeconds === 201, 'Jamendo reads the duration');

    $jamendo = new JamendoProvider(new Client());
    check($jamendo->isConfigured([]) === false, 'Jamendo reports itself unconfigured without a key');
    check($jamendo->isConfigured(['jamendo_client_id' => 'abc']) === true, 'Jamendo reports itself configured with a key');

    // ---- SpotifyResolver ---------------------------------------------------
    $spotify = new SpotifyResolver(new Client());

    check(
        SpotifyResolver::parseUrl('https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC') === [
            'type' => 'track',
            'id' => '4uLU6hMCjMI75M1A2tKUQC',
        ],
        'Spotify parses track links'
    );
    check(
        SpotifyResolver::parseUrl('https://open.spotify.com/intl-pt/track/4uLU6hMCjMI75M1A2tKUQC?si=abc')['type'] === 'track',
        'Spotify parses localized links'
    );
    check(
        SpotifyResolver::parseUrl('spotify:album:1DFixLWuPkv3KT3TnV35m3')['type'] === 'album',
        'Spotify parses spotify: URIs'
    );

    expectException(
        fn() => SpotifyResolver::parseUrl('https://soundcloud.com/artist/track'),
        'invalid_spotify_url',
        'Spotify rejects foreign hosts'
    );
    expectException(
        fn() => SpotifyResolver::parseUrl('https://open.spotify.com/artist/123'),
        'invalid_spotify_url',
        'Spotify rejects artist links'
    );

    $spotifyClient = new Client();
    $spotifyClient->responses = [
        ['status' => 200, 'body' => json_encode(['access_token' => 'token-1', 'expires_in' => 3600])],
        [
            'status' => 200,
            'body' => json_encode([
                'id' => '4uLU6hMCjMI75M1A2tKUQC',
                'name' => 'How You Remind Me',
                'duration_ms' => 220000,
                'external_ids' => ['isrc' => 'USRC10100920'],
                'external_urls' => ['spotify' => 'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC'],
                'artists' => [['name' => 'Nickelback']],
                'album' => [
                    'name' => 'Silver Side Up',
                    'release_date' => '2001-09-11',
                    'images' => [['url' => 'https://i.scdn.co/image/abc']],
                ],
            ]),
        ],
    ];
    $resolverClient = new SpotifyResolver($spotifyClient);
    $resolved = $resolverClient->resolve(
        'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC',
        ['spotify_client_id' => 'id', 'spotify_client_secret' => 'secret']
    );

    check(count($resolved) === 1, 'Spotify resolves one track');
    check($resolved[0]->title === 'How You Remind Me', 'Spotify maps the title');
    check($resolved[0]->artist === 'Nickelback', 'Spotify maps the artist');
    check($resolved[0]->album === 'Silver Side Up', 'Spotify maps the album');
    check($resolved[0]->durationSeconds === 220, 'Spotify maps the duration');
    check($resolved[0]->year === '2001', 'Spotify maps the release year');
    check($resolved[0]->coverUrl === 'https://i.scdn.co/image/abc', 'Spotify maps the cover');
    check(str_contains($resolved[0]->license, 'USRC10100920'), 'Spotify keeps the ISRC as metadata');

    expectException(
        fn() => (new SpotifyResolver(new Client()))->resolve(
            'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC',
            []
        ),
        'spotify_not_configured',
        'Spotify refuses to resolve without credentials'
    );

    $premiumClient = new Client();
    $premiumClient->responses = [
        ['status' => 200, 'body' => json_encode(['access_token' => 'token-2', 'expires_in' => 3600])],
        [
            'status' => 403,
            'body' => json_encode([
                'error' => [
                    'status' => 403,
                    'message' => 'Active premium subscription required for the owner of the app.',
                ],
            ]),
        ],
    ];
    expectException(
        fn() => (new SpotifyResolver($premiumClient))->resolve(
            'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC',
            ['spotify_client_id' => 'id2', 'spotify_client_secret' => 'secret2']
        ),
        'spotify_premium_required',
        'Spotify maps the premium requirement to a dedicated error'
    );

    // ---- OnlineConfigStore -------------------------------------------------
    $storeDir = sys_get_temp_dir() . '/mcast-online-test-' . bin2hex(random_bytes(4));
    mkdir($storeDir, 0777, true);

    $store = new OnlineConfigStore();
    check($store->getKeys($storeDir) === [], 'Store starts with no keys');
    check($store->findImported($storeDir, 'spotify', 'abc') === null, 'Store starts with no duplicates');

    $store->saveKey($storeDir, 'jamendo_client_id', 'client-123');
    check($store->getKeys($storeDir)['jamendo_client_id'] === 'client-123', 'Store saves a key');
    check(
        (fileperms($storeDir . '/mcast-online-search.json') & 0777) === 0600,
        'Store writes the state file with mode 0600'
    );

    $store->saveKey($storeDir, 'jamendo_client_id', '', true);
    check(!isset($store->getKeys($storeDir)['jamendo_client_id']), 'Store removes a key');

    $job = $store->createJob($storeDir, [
        'source' => 'archive',
        'source_id' => 'item-a',
        'title' => 'Title',
        'artist' => 'Artist',
    ]);
    check(16 === strlen((string)$job['id']), 'Store generates a 16-char job id');
    check('queued' === $job['status'], 'Store creates jobs as queued');

    $store->updateJob($storeDir, (string)$job['id'], [
        'status' => 'done',
        'path' => 'Artist - Title.mp3',
        'media_id' => 42,
    ]);

    $jobs = $store->readJobs($storeDir);
    check(1 === count($jobs), 'Store lists the created job');
    check('done' === $jobs[0]['status'], 'Store persists job updates');
    check(42 === $jobs[0]['media_id'], 'Store persists media ids');

    $store->rememberImported($storeDir, 'archive', 'item-a', [
        'path' => 'Artist - Title.mp3',
        'media_id' => 42,
    ]);
    $duplicate = $store->findImported($storeDir, 'archive', 'item-a');
    check(is_array($duplicate) && $duplicate['path'] === 'Artist - Title.mp3', 'Store remembers imported tracks');

    expectException(
        fn() => $store->saveKey($storeDir, 'unknown_provider', 'x'),
        'Unknown online provider',
        'Store rejects unknown providers'
    );

    // A corrupted state file must never be silently overwritten.
    file_put_contents($storeDir . '/mcast-online-search.json', '{broken json');
    $corrupt = file_get_contents($storeDir . '/mcast-online-search.json');
    expectException(
        fn() => $store->saveKey($storeDir, 'jamendo_client_id', 'x'),
        'invalid',
        'Store refuses to overwrite a corrupted state file'
    );
    check(
        file_get_contents($storeDir . '/mcast-online-search.json') === $corrupt,
        'Store leaves the corrupted state file untouched'
    );

    // YouTube cookies storage (0600, private file).
    $cookiesFile = $storeDir . '/youtube-cookies.txt';
    $cookieContent = "# Netscape HTTP Cookie File\n.youtube.com\tTRUE\t/\tTRUE\t1999999999\tSID\tabc\n";
    $store->saveYouTubeCookies($storeDir, $cookieContent);
    check($store->hasYouTubeCookies($storeDir) && is_file($cookiesFile), 'Store persists youtube cookies in a private file');
    check((fileperms($cookiesFile) & 0777) === 0600, 'YouTube cookies file is 0600');
    expectException(
        fn() => $store->saveYouTubeCookies($storeDir, 'invalid-cookie-content'),
        'invalid_youtube_cookies',
        'Store rejects cookies without Netscape tabs'
    );
    $store->deleteYouTubeCookies($storeDir);
    check(!$store->hasYouTubeCookies($storeDir) && !is_file($cookiesFile), 'Store removes youtube cookies');

    // YouTube provider metadata parsing (no network).
    $ytJson = json_encode([
        'id' => 'abc123',
        'title' => 'Tempo Perdido',
        'uploader' => 'Legião Urbana - Topic',
        'duration' => 234,
        'thumbnails' => [['url' => 'https://i.ytimg.com/vi/abc123/hq.jpg']],
    ]) . "\n" . json_encode([
        'id' => 'def456',
        'title' => 'Outra',
        'uploader' => 'Canal',
        'duration' => 100,
    ]);
    $ytTracks = YouTubeProvider::tracksFromJsonLines($ytJson, 2);
    check(count($ytTracks) === 2, 'YouTube provider parses flat-playlist JSON lines');
    check($ytTracks[0]->source === TrackSources::YOUTUBE && $ytTracks[0]->artist === 'Legião Urbana', 'YouTube strips the - Topic suffix from the uploader');
    check($ytTracks[0]->sourcePage === 'https://www.youtube.com/watch?v=abc123', 'YouTube source page is built from the video id');
    check(TrackSources::isValid(TrackSources::YOUTUBE), 'YouTube is a valid track source');

    // Web page audio extraction.
    $html = '<html><head><meta property="og:audio" content="/media/tema.mp3"></head><body>'
        . '<audio src="audio/voz.m4a"></audio>'
        . '<script type="application/ld+json">{"@type":"AudioObject","contentUrl":"https://cdn.example.com/x.flac"}</script>'
        . '</body></html>';
    $candidates = WebAudioResolver::extractAudioCandidates($html, 'https://example.com/pagina/');
    check(in_array('https://example.com/media/tema.mp3', $candidates, true), 'WebAudioResolver resolves og:audio relative URLs');
    check(in_array('https://example.com/pagina/audio/voz.m4a', $candidates, true), 'WebAudioResolver resolves <audio> relative URLs');
    check(in_array('https://cdn.example.com/x.flac', $candidates, true), 'WebAudioResolver reads JSON-LD contentUrl');

    // 160 kbps resolver exception applies to YouTube as well.
    $gate = new QualityGate();
    $resolverGate = $gate->check([
        'audio_streams' => 1,
        'video_streams' => 0,
        'duration' => 200.0,
        'bitrate_kbps' => 161,
        'sample_rate' => 44100,
        'lossless' => false,
    ], 1000000, QualityGate::MIN_RESOLVER_BITRATE_KBPS);
    check($resolverGate['ok'] === true && $resolverGate['source_below_standard'] === true, 'YouTube resolver accepts 161 kbps with a low-source warning');

    array_map('unlink', glob($storeDir . '/*') ?: []);
    @unlink($storeDir . '/.mcast-online-search.lock');
    @rmdir($storeDir);

    echo "PASS: {$checks} assertions (online media domain + providers + store).\n";
}
