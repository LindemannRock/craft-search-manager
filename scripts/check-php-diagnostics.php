<?php
/**
 * Standalone compile-time diagnostics. Never bootstrap Craft or execute candidate files.
 *
 * @copyright Copyright (c) 2026 LindemannRock
 */

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $level, string $message): never {
    throw new RuntimeException($message);
});

// Walk the filesystem, including hidden and untracked sources. Never follow links.
function inventory(string $directory = '.'): array
{
    $files = [];
    foreach (scandir($directory) as $name) {
        if (in_array($name, ['.', '..', '.git', '.internal', 'vendor', 'node_modules', '.phpunit.cache', '.phpstan.cache', '.cache', '.ddev', 'playwright-report', 'test-results'], true)) {
            continue;
        }
        $path = "$directory/$name";
        if (is_link($path)) {
            throw new RuntimeException("Unverified symlink: $path");
        }
        if (is_dir($path)) {
            if (!file_exists("$path/.git") && !(is_file("$path/composer.json") && is_file("$path/vendor/autoload.php"))) {
                $files += inventory($path);
            }
            continue;
        }
        if (!is_file($path)) {
            throw new RuntimeException("Unexpected filesystem entry: $path");
        }
        if (!preg_match('/\.(?:php\d*|inc|phtml|phps|module)$/iD', $name)) {
            if (pathinfo($name, PATHINFO_EXTENSION) !== '' && !str_starts_with($name, '.')) {
                continue;
            }
            $prefix = file_get_contents($path, false, null, 0, 4096);
            if (!preg_match('~^(?:\xEF\xBB\xBF)?(?:\#![^\n]*\bphp[\d.]*\b|(?:\#![^\n]*\n)?\s*<\?(?:php|=))~i', $prefix)) {
                continue;
            }
        }
        $files[$path] = hash_file('sha256', $path);
    }
    ksort($files, SORT_STRING);
    return $files;
}

function lint(array $paths, array &$counts): void
{
    // One pipe avoids deadlock and retains diagnostics from either stream.
    $command = [PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr',
        '-d', 'display_startup_errors=1', '-d', 'log_errors=0', '-d', 'html_errors=0', '-l', ...$paths];
    $process = proc_open($command, [0 => STDIN, 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot launch ' . PHP_BINARY);
    }
    try {
        $output = stream_get_contents($pipes[1]);
        if ($output === false || !feof($pipes[1])) {
            throw new RuntimeException('Incomplete compiler output');
        }
    } finally {
        fclose($pipes[1]);
        $status = proc_close($process);
    }

    // Consume one exact acknowledgement per path, including embedded line breaks.
    $missing = [];
    foreach ($paths as $path) {
        $ok = "No syntax errors detected in $path\n";
        $offset = strpos($output, $ok);
        if ($offset === false) {
            $missing[] = $path;
            continue;
        }
        $output = substr_replace($output, '', $offset, strlen($ok));
        $counts['compiled']++;
    }
    if ($output === '' && !$missing && $status === 0) {
        return;
    }

    fwrite(STDERR, "Lint exit $status, missing acknowledgements: " . json_encode($missing, JSON_INVALID_UTF8_SUBSTITUTE) . "\n" . $output);
    $before = $counts;
    foreach (explode("\n", $output) as $line) {
        if ($line === '') {
            continue;
        }
        $owned = false;
        foreach ($paths as $path) {
            if (str_contains($line, " in $path on line ") || str_contains($line, ' in ' . realpath($path) . ' on line ')) {
                $owned = true;
                break;
            }
        }
        if (str_starts_with($line, 'Errors parsing ') && in_array(substr($line, strlen('Errors parsing ')), $missing, true)) {
            $counts['errors']++;
        } elseif (!$owned || str_contains($line, 'PHP Startup:')) {
            $counts['environment']++;
        } elseif (str_contains($line, 'Deprecated:')) {
            $counts['deprecations']++;
        } elseif (str_contains($line, 'Warning:')) {
            $counts['warnings']++;
        } elseif (!preg_match('/(?:Parse|Fatal|Compile) error:/', $line)) {
            $counts['unexpected']++;
        }
    }
    if ($before === $counts || $status < 0 || ($status !== 0 && !$missing) || count($missing) > $counts['errors'] - $before['errors']) {
        $counts['environment']++;
    }
}

$counts = ['compiled' => 0, 'deprecations' => 0, 'warnings' => 0, 'errors' => 0, 'environment' => 0, 'unexpected' => 0];
try {
    chdir(dirname(__DIR__));
    $files = inventory();
    if (!$files || array_keys($files) === ['./scripts/check-php-diagnostics.php']) {
        throw new RuntimeException('Empty package PHP inventory');
    }
    $digest = hash('sha256', serialize($files));
    // Distribution archives may omit tests, hooks and scripts. Stage only inventoried
    // bytes in a new directory owned and cleaned by the compatibility runner.
    if ($argc === 3 && $argv[1] === '--snapshot') {
        $destination = $argv[2];
        mkdir($destination, 0700);
        foreach ($files as $path => $hash) {
            $target = "$destination/$path";
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0700, true);
            }
            copy($path, $target);
        }
        echo $digest;
        exit(0);
    }
    if ($argc === 2 && $argv[1] === '--fingerprint') {
        echo $digest;
        exit(0);
    }
    if ($argc !== 1 && ($argc !== 3 || $argv[1] !== '--expect' || $argv[2] !== $digest)) {
        throw new RuntimeException("Candidate mismatch or invalid arguments, actual PHP inventory $digest");
    }

    // Multi-file lint first shipped in PHP 8.3. Bound argv well below ARG_MAX.
    foreach (array_chunk(array_keys($files), PHP_VERSION_ID >= 80300 ? 64 : 1) as $batch) {
        lint($batch, $counts);
    }
    clearstatcache();
    if (inventory() !== $files) {
        throw new RuntimeException('PHP inventory changed during compilation');
    }
} catch (Throwable $failure) {
    fwrite(STDERR, "Environment/inventory failure: {$failure->getMessage()}\n");
    $counts['environment']++;
}
$summary = ['php' => PHP_VERSION, 'binary' => PHP_BINARY, 'sha256' => $digest ?? null, 'discovered' => count($files ?? [])] + $counts;
echo json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
exit($counts['compiled'] !== $summary['discovered'] || array_sum($counts) !== $counts['compiled'] ? 1 : 0);
