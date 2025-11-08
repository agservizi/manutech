<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$phpBinary = PHP_BINARY;
$lintFailures = [];

if (!function_exists('exec')) {
    fwrite(STDERR, "exec() non disponibile: impossibile eseguire il lint\n");
    exit(1);
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $fileInfo) {
    if ($fileInfo->getExtension() !== 'php') {
        continue;
    }

    $path = $fileInfo->getPathname();
    if (str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
        continue;
    }

    $command = escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($path);
    exec($command, $output, $exitCode);
    if ($exitCode !== 0) {
        $lintFailures[$path] = implode(PHP_EOL, $output);
    }
}

if ($lintFailures) {
    fwrite(STDERR, "Lint errors detected:\n");
    foreach ($lintFailures as $file => $message) {
        fwrite(STDERR, sprintf("- %s\n%s\n", $file, $message));
    }
    exit(1);
}

require $root . '/src/Support/Totp.php';

$secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
$cases = [
    ['timestamp' => 59, 'code' => '287082'],
    ['timestamp' => 1111111109, 'code' => '081804'],
    ['timestamp' => 1111111111, 'code' => '050471'],
    ['timestamp' => 1234567890, 'code' => '005924'],
    ['timestamp' => 2000000000, 'code' => '279037'],
    ['timestamp' => 20000000000, 'code' => '353130'],
];

foreach ($cases as $case) {
    $generated = \App\Support\Totp::generateCode($secret, $case['timestamp']);
    if ($generated !== $case['code']) {
        fwrite(STDERR, sprintf("Totp::generateCode mismatch for timestamp %d. Expected %s got %s\n", $case['timestamp'], $case['code'], $generated));
        exit(1);
    }

    if (!\App\Support\Totp::verifyAtTime($secret, $case['code'], $case['timestamp'], 0)) {
        fwrite(STDERR, sprintf("Totp::verifyAtTime failed for timestamp %d\n", $case['timestamp']));
        exit(1);
    }
}

echo "All tests passed\n";
