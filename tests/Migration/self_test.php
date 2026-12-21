<?php

declare(strict_types=1);

// Standalone migration test: no application boot, no external database.
$root = sys_get_temp_dir() . '/mcast_migration_ci_' . bin2hex(random_bytes(4));
$media = $root . '/media';
$staging = $root . '/staging';
$checks = [];
try {
    if (!mkdir($media . '/Musicas/Ação', 0775, true) && !is_dir($media . '/Musicas/Ação')) {
        throw new RuntimeException('mkdir failed');
    }
    $file = $media . '/Musicas/Ação/01 - Teste ç.mp3';
    file_put_contents($file, str_repeat('x', 12345));

    $db = new PDO('sqlite:' . $root . '/source.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $db->exec('CREATE TABLE station (id INTEGER PRIMARY KEY, name TEXT, short_name TEXT)');
    $db->exec('CREATE TABLE station_media (id INTEGER PRIMARY KEY, path TEXT, size INTEGER)');
    $db->exec('CREATE TABLE station_playlists (id INTEGER PRIMARY KEY, station_id INTEGER, name TEXT)');
    $db->exec('CREATE TABLE station_schedules (id INTEGER PRIMARY KEY, playlist_id INTEGER, start_time INTEGER, end_time INTEGER)');
    $db->exec("INSERT INTO station VALUES (1,'Fixture','fixture')");
    $db->exec("INSERT INTO station_media VALUES (1,'Musicas/Ação/01 - Teste ç.mp3',12345)");
    $db->exec("INSERT INTO station_playlists VALUES (10,1,'Playlist')");
    $db->exec('INSERT INTO station_schedules VALUES (1,10,600,1200)');

    $checks['media'] = 1 === (int)$db->query('SELECT COUNT(*) FROM station_media')->fetchColumn();
    $checks['playlist'] = 1 === (int)$db->query('SELECT COUNT(*) FROM station_playlists')->fetchColumn();
    $checks['schedule'] = 1 === (int)$db->query('SELECT COUNT(*) FROM station_schedules')->fetchColumn();
    $checks['path_utf8'] = is_file($media . '/Musicas/Ação/01 - Teste ç.mp3');

    $dest = $staging . '/Musicas/Ação/01 - Teste ç.mp3';
    if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0775, true) && !is_dir(dirname($dest))) {
        throw new RuntimeException('staging mkdir failed');
    }
    $checks['copy'] = copy($media . '/Musicas/Ação/01 - Teste ç.mp3', $dest) && filesize($dest) === 12345;
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    $checks['exception'] = false;
} finally {
    if (is_dir($root)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($root);
    }
}

foreach ($checks as $name => $ok) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . PHP_EOL;
}
if (in_array(false, $checks, true) || empty($checks)) {
    exit(1);
}
echo '[OK] migration self-test' . PHP_EOL;
