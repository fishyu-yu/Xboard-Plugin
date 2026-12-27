<?php

declare(strict_types=1);

// Run from the repository root: php tools/package.php <Plugin> [--check]
$root = dirname(__DIR__);
$plugin = $argv[1] ?? 'SubscriptionPage';
$checkOnly = ($argv[2] ?? null) === '--check';
$codes = [
    'SubscriptionPage' => 'subscription_page',
    'TelegramCheckin' => 'telegram_checkin',
    'RenewalBilling' => 'renewal_billing',
    'RealNameVerify' => 'real_name_verify',
    'SubscriptionGuard' => 'subscription_guard',
    'WhaleDevices' => 'whale_devices',
    'WhaleLoginDevices' => 'whale_login_devices',
    'SnellVless' => 'surge_vless',
    'SnellManager' => 'snell_manager',
];
if (!isset($codes[$plugin]) || $argc > 3 || (isset($argv[2]) && !$checkOnly)) {
    throw new InvalidArgumentException('Usage: php tools/package.php <' . implode('|', array_keys($codes)) . '> [--check]');
}
if (!class_exists(ZipArchive::class)) {
    throw new RuntimeException('PHP ext-zip is required.');
}
$source = $root . '/' . $plugin;
if (is_link($source)) throw new RuntimeException('Plugin directory must not be a symbolic link.');
$config = json_decode(file_get_contents($source . '/config.json'), true, 512, JSON_THROW_ON_ERROR);
$version = $config['version'] ?? '';
if (($config['code'] ?? '') !== $codes[$plugin] || !is_string($version)
    || !preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[0-9A-Za-z.-]+)?$/D', $version)) {
    throw new RuntimeException('Invalid plugin code or version.');
}

// Do not rely on .gitignore: the source directory is a separate distribution boundary.
$members = [];
$caseNames = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($iterator as $file) {
    if ($file->isLink()) throw new RuntimeException('Symbolic links are not permitted: ' . $file->getPathname());
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
    $folded = strtolower($relative);
    if (isset($caseNames[$folded]) || preg_match('/[:\x00-\x1f]/', $relative)) {
        throw new RuntimeException('Ambiguous distribution path: ' . $relative);
    }
    $caseNames[$folded] = true;
    foreach (['license', 'repository_third_party_notices.md'] as $reserved) {
        if ($folded === $reserved || str_starts_with($folded, $reserved . '/')) {
            throw new RuntimeException('Repository notice path is reserved: ' . $relative);
        }
    }
    if (!$file->isFile()) continue;
    if (preg_match('~(^|/)(\.[^/]*|vendor|node_modules|dist|tests|output|backups|storage|auth\.json)(/|$)~i', $relative)
        || !preg_match('~(?:\.(?:php|json|md|txt|css|js|svg|png|jpe?g|gif|webp|ico)|(?:^|/)(?:LICENSE|NOTICE))$~iD', $relative)) {
        throw new RuntimeException('Unexpected distribution file; inspect before packaging: ' . $relative);
    }
    $members[$plugin . '/' . $relative] = $file->getPathname();
}
foreach (['LICENSE' => 'LICENSE', 'REPOSITORY_THIRD_PARTY_NOTICES.md' => 'THIRD_PARTY_NOTICES.md'] as $name => $original) {
    if (isset($members[$plugin . '/' . $name]) || !is_file($root . '/' . $original) || is_link($root . '/' . $original)) {
        throw new RuntimeException('Missing or conflicting repository notice: ' . $original);
    }
    $members[$plugin . '/' . $name] = $root . '/' . $original;
}
ksort($members, SORT_STRING);
$requiredFiles = match ($plugin) {
    'SubscriptionPage' => ['config.json', 'Plugin.php', 'README.md', 'THIRD_PARTY_NOTICES.md', 'resources/views/page.blade.php', 'resources/assets/page.css', 'resources/assets/page.js'],
    'TelegramCheckin' => ['config.json', 'Plugin.php', 'README.md', 'Support/Reward.php', 'database/migrations/2026_10_26_000001_create_telegram_checkin_logs.php'],
    'RenewalBilling' => ['config.json', 'Plugin.php', 'README.md', 'Support/Billing.php', 'Jobs/DeliverBillingMail.php', 'Controllers/BillingController.php', 'routes/web.php', 'resources/views/invoice.blade.php', 'resources/views/receipt.blade.php', 'database/migrations/2026_10_26_000001_create_renewal_billing_tables.php'],
    'SubscriptionGuard' => ['config.json', 'Plugin.php', 'README.md', 'Support/BlockedSubscription.php'],
    'WhaleDevices' => ['config.json', 'Plugin.php', 'README.md', 'OnlineDevices.php'],
    'WhaleLoginDevices' => ['config.json', 'Plugin.php', 'README.md', 'RouteScope.php', 'SessionMiddleware.php', 'Sessions.php', 'database/migrations/2026_11_20_000002_create_whale_login_devices_table.php'],
    'SnellManager' => [
        'config.json', 'Plugin.php', 'README.md', 'Controllers/AdminController.php', 'routes/api.php',
        'AdminBundle.php', 'routes/web.php', 'NodeInput.php', 'Nodes.php', 'ProtectNodes.php', 'ShadowTls.php', 'Subscription.php',
    ],
    'SnellVless' => [
        'config.json', 'Plugin.php', 'README.md', 'Clients.php', 'MetaProtocol.php', 'SingBoxProtocol.php', 'Snell.php',
        'Links.php', 'ProviderProtocol.php', 'RocketProtocol.php', 'StashProtocol.php', 'SurfboardProtocol.php',
        'YamlGroups.php', 'SurgeProtocol.php', 'SurgeProxy.php', 'XrayOptions.php', 'THIRD_PARTY_NOTICES.md',
    ],
    'RealNameVerify' => [
        'config.json', 'Plugin.php', 'README.md', 'Support/Verification.php', 'Support/DiditClient.php',
        'Support/DiditWebhook.php', 'Support/Runtime.php', 'Support/TelegramGate.php', 'Support/AttachClientGate.php',
        'Support/WebSocketMode.php', 'Support/ThemePage.php', 'Providers/PluginServiceProvider.php',
        'Controllers/VerificationController.php', 'Middleware/RequireVerification.php', 'Middleware/InjectThemeGuard.php',
        'Middleware/RequireClientVerification.php', 'Middleware/TelegramJoinGate.php', 'Middleware/BillingVerification.php',
        'Commands/SyncVerifications.php', 'Commands/ResetVerification.php', 'routes/web.php', 'routes/api.php',
        'resources/views/verify.blade.php', 'resources/assets/auth.js', 'resources/assets/verify.js',
        'resources/assets/verify.css', 'resources/assets/guard.js', 'resources/assets/guard.css',
        'resources/assets/appearance.js', 'resources/assets/whale-logo.svg', 'ThirdParty/WhaleTheme/LICENSE',
        'database/migrations/2026_11_13_000001_create_real_name_verifications.php',
        'database/migrations/2026_11_14_000001_add_admin_fields_to_real_name_verifications.php',
        'Controllers/AdminController.php', 'Middleware/AdminAuth.php',
        'Support/IdentityVault.php', 'routes/admin.php',
        'ThirdParty/Didit/Webhooks/Webhook.php', 'ThirdParty/Didit/Webhooks/CanonicalJson.php',
        'ThirdParty/Didit/LICENSE', 'THIRD_PARTY_NOTICES.md',
    ],
};
$runtimeManifest = json_decode(file_get_contents(__DIR__ . '/package-files.json'), true, 512, JSON_THROW_ON_ERROR);
if (!isset($runtimeManifest[$plugin]) || !is_array($runtimeManifest[$plugin]) || $runtimeManifest[$plugin] === []) {
    throw new RuntimeException('Missing release file manifest for ' . $plugin);
}
foreach (array_merge($requiredFiles, $runtimeManifest[$plugin]) as $requiredFile) {
    if (!is_string($requiredFile) || !isset($members[$plugin . '/' . $requiredFile])) throw new RuntimeException('Missing required source: ' . (string) $requiredFile);
}
$declared = array_fill_keys($runtimeManifest[$plugin], true);
foreach (array_keys($members) as $member) {
    $relative = substr($member, strlen($plugin) + 1);
    if (!in_array($relative, ['LICENSE', 'REPOSITORY_THIRD_PARTY_NOTICES.md'], true) && !isset($declared[$relative])) {
        throw new RuntimeException('Undeclared release file; review and update tools/package-files.json: ' . $relative);
    }
}

/** Verify the whole inventory, duplicate names, and every member's uncompressed bytes. */
function verifyArchive(string $path, array $members): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Cannot verify ZIP: ' . $path);
    try {
        if ($zip->numFiles !== count($members)) throw new RuntimeException('ZIP member count does not match source.');
        $seen = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || isset($seen[$name]) || !isset($members[$name])) {
                throw new RuntimeException('Unexpected or duplicate ZIP entry: ' . (string) $name);
            }
            $seen[$name] = true;
            if (!$zip->getExternalAttributesIndex($i, $system, $attributes)) {
                throw new RuntimeException('Cannot inspect ZIP entry attributes: ' . $name);
            }
            $type = ($attributes >> 16) & 0170000;
            if (($type !== 0 && $type !== 0100000) || ($attributes & 0x10) !== 0) {
                throw new RuntimeException('ZIP entry is not a regular file: ' . $name);
            }
            $expected = file_get_contents($members[$name]);
            if ($expected === false || $zip->getFromIndex($i) !== $expected) {
                throw new RuntimeException('ZIP content differs from source: ' . $name);
            }
        }
    } finally {
        $zip->close();
    }
}

$destination = $root . '/dist';
if (is_link($destination)) throw new RuntimeException('Output directory must not be a symbolic link.');
if (!is_dir($destination) && !mkdir($destination, 0777, true) && !is_dir($destination)) {
    throw new RuntimeException('Cannot create output directory.');
}
$filename = $plugin . '-' . $version . '.zip';
$path = $destination . '/' . $filename;
$checksumPath = $path . '.sha256';
if (is_link($path) || is_link($checksumPath)) throw new RuntimeException('Output must not be a symbolic link.');
$lockPath = $destination . '/.' . $filename . '.lock';
if (is_link($lockPath)) throw new RuntimeException('Lock must not be a symbolic link.');
$lock = fopen($lockPath, 'c');
if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock package version.');
// Hold the per-version lock until process exit, including --check and checksum publication.
if ($checkOnly || file_exists($path) || file_exists($checksumPath)) {
    // Never silently overwrite a released or historical version, including an old MIT package.
    if (!is_file($path) || !is_file($checksumPath)) throw new RuntimeException('Both ZIP and checksum must exist.');
    verifyArchive($path, $members);
    $hash = hash_file('sha256', $path);
    if (trim((string) file_get_contents($checksumPath)) !== $hash . '  ' . $filename) {
        throw new RuntimeException('SHA-256 sidecar does not match ZIP.');
    }
    echo 'Verified existing ' . $filename . ' (' . count($members) . ' files)' . PHP_EOL;
    echo 'SHA256: ' . $hash . PHP_EOL;
    exit(0);
}
$temp = tempnam($destination, '.package-');
if ($temp === false) throw new RuntimeException('Cannot create temporary ZIP.');
try {
    $zip = new ZipArchive();
    if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create plugin archive.');
    foreach ($members as $name => $original) {
        if (!$zip->addFile($original, $name)) throw new RuntimeException('Cannot add member: ' . $name);
    }
    if (!$zip->close()) throw new RuntimeException('Cannot finish plugin archive.');
    verifyArchive($temp, $members);
    $hash = hash_file('sha256', $temp);
    // A hard link is atomic and fails if the destination already exists; rename() can overwrite.
    if (!@link($temp, $path)) throw new RuntimeException('Cannot publish ZIP without replacing an existing file.');
    $sidecar = @fopen($checksumPath, 'x');
    if ($sidecar === false) throw new RuntimeException('Cannot create checksum exclusively; ZIP is not a complete release pair.');
    try {
        $checksum = $hash . '  ' . $filename . "\n";
        if (fwrite($sidecar, $checksum) !== strlen($checksum) || !fflush($sidecar)) {
            throw new RuntimeException('Cannot finish SHA-256 sidecar.');
        }
    } finally {
        fclose($sidecar);
    }
    echo $filename . ' (' . filesize($path) . ' bytes, ' . count($members) . ' files; content verified)' . PHP_EOL;
    echo 'SHA256: ' . $hash . PHP_EOL;
} finally {
    if (is_file($temp)) unlink($temp);
}
