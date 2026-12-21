<?php

declare(strict_types=1);

/**
 * Installs the package as a consumer would: archives the committed HEAD with `git archive` (what GitHub serves
 * as the dist ZIP of a tag, honouring export-ignore), installs it in a temporary project without path or VCS
 * repositories, and runs every distributed example from the installed copy. Commit first: uncommitted changes
 * are not part of the archive. Usage: php scripts/consumer-check.php
 */

$root = dirname(__DIR__);
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-datalayer-consumer-' . bin2hex(random_bytes(4));
if (!mkdir($work . DIRECTORY_SEPARATOR . 'app', 0700, true)) {
    fwrite(STDERR, "Could not create the consumer directory.\n");
    exit(2);
}

/**
 * @param list<string> $command
 * @return array{int, string}
 */
function runCommand(array $command, string $cwd): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($process)) {
        fwrite(STDERR, 'Could not start: ' . $command[0] . "\n");
        exit(2);
    }
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out];
}

function failCheck(string $message, string $output = ''): never
{
    fwrite(STDERR, $message . "\n" . $output . "\n");
    exit(1);
}

function composerBinary(): string
{
    $names = PHP_OS_FAMILY === 'Windows' ? ['composer.bat', 'composer.cmd', 'composer.exe'] : ['composer'];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
        foreach ($names as $name) {
            $candidate = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name;
            if ($directory !== '' && is_file($candidate)) {
                return $candidate;
            }
        }
    }
    failCheck('Composer was not found on PATH.');
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . DIRECTORY_SEPARATOR . $entry);
        }
    }
    @rmdir($path);
}

$composer = composerBinary();
$zip = $work . DIRECTORY_SEPARATOR . 'datalayer.zip';
[$code, $out] = runCommand(['git', 'archive', '--format=zip', '--prefix=datalayer/', '--output=' . $zip, 'HEAD'], $root);
if ($code !== 0 || !is_file($zip)) {
    failCheck('git archive failed', $out);
}

$metadata = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($metadata)) {
    failCheck('composer.json is not an object');
}
$consumer = [
    'name' => 'consumer/datalayer-check',
    'repositories' => [['type' => 'package', 'package' => [
        'name' => $metadata['name'],
        'version' => '0.2.0',
        'dist' => ['type' => 'zip', 'url' => $zip],
        'require' => $metadata['require'],
        'autoload' => $metadata['autoload'],
    ]]],
    'require' => ['gouveatech/datalayer' => '0.2.0'],
    'config' => ['allow-plugins' => false],
];
file_put_contents($work . '/app/composer.json', json_encode($consumer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
[$code, $out] = runCommand([$composer, 'install', '--no-interaction', '--no-progress', '--prefer-dist'], $work . '/app');
if ($code !== 0) {
    failCheck('consumer install failed', $out);
}

$installed = $work . '/app/vendor/gouveatech/datalayer';
foreach (['src/QueryBuilder.php', 'src/Conditions.php', 'README.md', 'LICENSE', 'SECURITY.md'] as $expected) {
    if (!is_file($installed . '/' . $expected)) {
        failCheck('missing from the distributed package: ' . $expected);
    }
}
foreach (['tests', 'scripts', '.github', 'composer.lock', 'phpunit.xml', 'phpstan.neon', 'docs/mission', 'vendor', '.phpunit.cache', '.gt-agentes'] as $unexpected) {
    if (file_exists($installed . '/' . $unexpected)) {
        failCheck('must not be distributed: ' . $unexpected);
    }
}

$examples = glob($installed . '/examples/*.php') ?: [];
if ($examples === []) {
    failCheck('no examples were distributed');
}
foreach ($examples as $example) {
    [$code, $out] = runCommand([PHP_BINARY, $example], $work . '/app');
    if ($code !== 0) {
        failCheck('example failed from the installed package: ' . basename($example), $out);
    }
    echo 'ok  ', basename($example), PHP_EOL;
}

removeTree($work);
echo "consumer check passed\n";
