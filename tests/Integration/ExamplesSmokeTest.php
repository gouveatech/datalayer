<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class ExamplesSmokeTest extends TestCase
{
    public function testEveryExecutableExampleCompletesSuccessfully(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/examples/*.php');
        self::assertIsArray($files);
        self::assertNotSame([], $files);

        foreach ($files as $file) {
            $process = proc_open(
                [PHP_BINARY, $file],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
                dirname(__DIR__, 2),
            );

            self::assertIsResource($process, 'Could not start example ' . basename($file));
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            self::assertSame(
                0,
                $exitCode,
                basename($file) . ' failed: ' . (string) $stderr . (string) $stdout,
            );
        }
    }
}
