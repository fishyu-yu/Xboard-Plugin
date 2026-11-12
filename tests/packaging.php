<?php

declare(strict_types=1);

// Exercise release guards in a new, disposable fixture; never mutate real plugin packages.
$root = dirname(__DIR__);
$output = __DIR__ . '/output';
if (!is_dir($output)) mkdir($output, 0777, true);
$sandbox = $output . '/packaging-' . bin2hex(random_bytes(8));
mkdir($sandbox . '/tools', 0777, true);
$plugin = $sandbox . '/TelegramCheckin';
mkdir($plugin . '/Support', 0777, true);
mkdir($plugin . '/database/migrations', 0777, true);
copy($root . '/tools/package.php', $sandbox . '/tools/package.php');
copy($root . '/tools/package-files.json', $sandbox . '/tools/package-files.json');
file_put_contents($sandbox . '/LICENSE', "Proprietary test fixture; not an authorization.\n");
file_put_contents($sandbox . '/THIRD_PARTY_NOTICES.md', "# Fixture notice\n");
$config = ['code' => 'telegram_checkin', 'version' => '1.2.3'];
file_put_contents($plugin . '/config.json', json_encode($config, JSON_THROW_ON_ERROR));
file_put_contents($plugin . '/Plugin.php', "<?php\n// Synthetic packaging fixture.\n");
file_put_contents($plugin . '/README.md', "# Synthetic plugin\n");
file_put_contents($plugin . '/Support/Reward.php', "<?php\n");
file_put_contents($plugin . '/database/migrations/2026_10_26_000001_create_telegram_checkin_logs.php', "<?php\n");
$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function runPackage(string $sandbox, string $arguments): int
{
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($sandbox . '/tools/package.php') . ' ' . $arguments . ' 2>&1';
    exec($command, $lines, $status);
    return $status;
}
function cleanFixture(string $directory): void
{
    foreach (new DirectoryIterator($directory) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir() && !$entry->isLink()) cleanFixture($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($directory);
}
try {
    check(runPackage($sandbox, 'TelegramCheckin') === 0, 'Clean fixture builds.');
    $archive = $sandbox . '/dist/TelegramCheckin-1.2.3.zip';
    $sidecar = $archive . '.sha256';
    check(is_file($archive) && is_file($sidecar), 'ZIP and checksum are produced.');
    $hash = hash_file('sha256', $archive);
    $checksum = file_get_contents($sidecar);
    check($checksum === $hash . '  TelegramCheckin-1.2.3.zip' . "\n", 'Sidecar uses standard sha256sum format.');
    check(runPackage($sandbox, 'TelegramCheckin --check') === 0, 'Existing ZIP verifies.');
    check(runPackage($sandbox, 'TelegramCheckin') === 0 && hash_file('sha256', $archive) === $hash, 'Repeated packaging does not overwrite a matching version.');
    $zip = new ZipArchive();
    $zip->open($archive);
    check($zip->numFiles === 7, 'Only plugin files and two repository notices are included.');
    check($zip->getFromName('TelegramCheckin/LICENSE') === file_get_contents($sandbox . '/LICENSE'), 'Current proprietary license is bundled.');
    check($zip->getFromName('TelegramCheckin/REPOSITORY_THIRD_PARTY_NOTICES.md') === file_get_contents($sandbox . '/THIRD_PARTY_NOTICES.md'), 'Repository third-party notice is bundled.');
    $zip->close();
    $originalZip = file_get_contents($archive);
    mkdir($plugin . '/LICENSE');
    file_put_contents($plugin . '/LICENSE/details.txt', 'fixture');
    check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject a directory occupying the injected LICENSE path.');
    unlink($plugin . '/LICENSE/details.txt');
    rmdir($plugin . '/LICENSE');
    file_put_contents($plugin . '/license', 'old fixture terms');
    check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject a case-insensitive alias of the injected LICENSE.');
    unlink($plugin . '/license');
    foreach (['.env', 'snapshot.sqlite', 'private.key', 'debug.log'] as $blocked) {
        file_put_contents($plugin . '/' . $blocked, 'fixture-only');
        check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject local or credential artifact: ' . $blocked);
        unlink($plugin . '/' . $blocked);
    }
    mkdir($plugin . '/vendor');
    file_put_contents($plugin . '/vendor/hidden.php', '<?php');
    check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject nested dependency directory.');
    unlink($plugin . '/vendor/hidden.php');
    rmdir($plugin . '/vendor');
    file_put_contents($plugin . '/README.md', "# Changed fixture\n");
    check(runPackage($sandbox, 'TelegramCheckin --check') !== 0, 'Detect changed source bytes.');
    check(runPackage($sandbox, 'TelegramCheckin') !== 0 && hash_file('sha256', $archive) === $hash, 'Refuse replacing a historical version with changed content.');
    file_put_contents($plugin . '/README.md', "# Synthetic plugin\n");
    file_put_contents($sidecar, str_repeat('0', 64) . '  TelegramCheckin-1.2.3.zip' . "\n");
    check(runPackage($sandbox, 'TelegramCheckin --check') !== 0, 'Detect a mismatched SHA-256 sidecar.');
    file_put_contents($sidecar, $checksum);
    $zip->open($archive);
    $zip->addFromString('TelegramCheckin/extra.php', '<?php');
    $zip->close();
    check(runPackage($sandbox, 'TelegramCheckin --check') !== 0, 'Reject extra ZIP entries.');
    file_put_contents($archive, $originalZip);
    $zip->open($archive);
    $zip->addFromString('TelegramCheckin/README.md', '# Tampered');
    $zip->close();
    check(runPackage($sandbox, 'TelegramCheckin --check') !== 0, 'Detect tampered ZIP content even with same inventory.');
    file_put_contents($archive, $originalZip);
    $zip->open($archive);
    $index = $zip->locateName('TelegramCheckin/Plugin.php');
    $zip->setExternalAttributesIndex($index, ZipArchive::OPSYS_UNIX, 0120777 << 16);
    $zip->close();
    file_put_contents($sidecar, hash_file('sha256', $archive) . '  TelegramCheckin-1.2.3.zip' . "\n");
    check(runPackage($sandbox, 'TelegramCheckin --check') !== 0, 'Reject a ZIP runtime file marked as a symbolic link.');
    file_put_contents($archive, $originalZip);
    file_put_contents($sidecar, $checksum);
    unlink($plugin . '/Support/Reward.php');
    check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject a missing declared runtime helper.');
    file_put_contents($plugin . '/Support/Reward.php', "<?php\n");
    file_put_contents($plugin . '/Support/Undeclared.php', "<?php\n");
    check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject an undeclared source file even when its type is allowed.');
    unlink($plugin . '/Support/Undeclared.php');
    check(runPackage($sandbox, 'UnknownPlugin') !== 0, 'Reject unknown plugin arguments.');
    check(runPackage($sandbox, 'TelegramCheckin --bogus') !== 0, 'Reject unknown flags.');
    $config['version'] = '../unsafe';
    file_put_contents($plugin . '/config.json', json_encode($config, JSON_THROW_ON_ERROR));
    check(runPackage($sandbox, 'TelegramCheckin') !== 0, 'Reject unsafe version paths.');
    echo 'Packaging: ' . $checks . ' checks passed.' . PHP_EOL;
} finally {
    cleanFixture($sandbox);
}
