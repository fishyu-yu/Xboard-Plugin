<?php

declare(strict_types=1);

// Runs suites in separate processes because Xboard model fixtures intentionally differ.
$php = escapeshellarg(PHP_BINARY);
$extension = '';
if (!extension_loaded('pdo_sqlite')) {
    if (PHP_OS_FAMILY === 'Windows' && is_file(dirname(PHP_BINARY) . '/ext/php_pdo_sqlite.dll')) {
        $extension = ' -d extension=pdo_sqlite';
    } else {
        fwrite(STDERR, "Enable PDO SQLite in your development PHP installation first.\n");
        exit(1);
    }
}
foreach (['domain.php', 'domain_edges.php', 'integration.php', 'boundaries.php', 'commands.php', 'diagnostics.php', 'admin.php', 'theme.php', 'onboarding.php'] as $suite) {
    passthru($php . $extension . ' ' . escapeshellarg(__DIR__ . '/' . $suite), $status);
    if ($status !== 0) exit($status);
}
