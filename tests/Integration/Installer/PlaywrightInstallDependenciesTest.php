<?php

declare(strict_types=1);

/*
 * This file is part of the community-maintained Playwright PHP project.
 * It is not affiliated with or endorsed by Microsoft.
 *
 * (c) 2025-Present - Playwright PHP - https://github.com/playwright-php
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Playwright\Tests\Integration\Installer;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

#[CoversNothing]
final class PlaywrightInstallDependenciesTest extends TestCase
{
    private string $serverDir;

    private string $stubBinDir;

    protected function setUp(): void
    {
        $projectDir = \dirname(__DIR__, 3);

        $sandbox = sys_get_temp_dir().'/playwright-install-'.bin2hex(random_bytes(6));
        mkdir($sandbox, 0o777, true);
        $sandbox = realpath($sandbox);

        $this->serverDir = $sandbox.'/bin';
        $this->stubBinDir = $sandbox.'/stub-bin';
        mkdir($this->serverDir);
        mkdir($this->stubBinDir);

        copy($projectDir.'/bin/playwright-install', $this->serverDir.'/playwright-install');
        copy($projectDir.'/bin/package.json', $this->serverDir.'/package.json');
        symlink($projectDir.'/vendor', $this->serverDir.'/vendor');

        $this->stubCommand('node', 'v20.0.0');
        $this->stubCommand('npm', '10.0.0');
        $this->stubCommand('pnpm', '10.0.0');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory(\dirname($this->serverDir));
    }

    #[Test]
    public function itIsolatesThePnpmInstallFromAnOuterWorkspace(): void
    {
        $process = $this->runInstaller();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString(
            "'pnpm' 'install' '--prod' '--no-frozen-lockfile' '--ignore-workspace' '--lockfile-dir' '{$this->serverDir}'",
            $process->getOutput(),
        );
    }

    #[Test]
    public function itIsolatesThePnpmInstallFromAnOuterWorkspaceWhenALockfileExists(): void
    {
        touch($this->serverDir.'/pnpm-lock.yaml');

        $process = $this->runInstaller();

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString(
            "'pnpm' 'install' '--prod' '--frozen-lockfile' '--ignore-workspace' '--lockfile-dir' '{$this->serverDir}'",
            $process->getOutput(),
        );
    }

    #[Test]
    public function itExplainsAnOutdatedNpmLockWithoutChangingIt(): void
    {
        $lock = '{"lockfileVersion":3,"packages":{"node_modules/playwright":{"version":"1.0.0"}}}';
        file_put_contents($this->serverDir.'/package-lock.json', $lock);
        file_put_contents($this->stubBinDir.'/npm', <<<'SH'
            #!/bin/sh
            if [ "$1" = "--version" ]; then echo 10.0.0; exit 0; fi
            if [ "$1" = "ci" ]; then exit 1; fi
            exit 2
            SH);

        $process = new Process(
            [\PHP_BINARY, $this->serverDir.'/playwright-install', '--package-manager-bin='.$this->stubBinDir.'/npm'],
            env: ['PATH' => $this->stubBinDir.\PATH_SEPARATOR.getenv('PATH')],
        );
        $process->run();

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('package-lock.json pins Playwright 1.0.0', $process->getOutput());
        $this->assertStringContainsString('npm install --package-lock-only', $process->getOutput());
        $this->assertStringEqualsFile($this->serverDir.'/package-lock.json', $lock);
    }

    #[Test]
    public function itWarnsWhenTheCachedPlaywrightVersionDiffersFromThePin(): void
    {
        if (null === (new ExecutableFinder())->find('node')) {
            $this->markTestSkipped('Node.js executable not found.');
        }

        unlink($this->stubBinDir.'/node');
        touch($this->serverDir.'/playwright-server.js');
        touch($this->serverDir.'/pnpm-lock.yaml');
        $module = $this->serverDir.'/node_modules/playwright';
        mkdir($module, 0o777, true);
        touch($module.'/index.js');

        $expected = json_decode(file_get_contents($this->serverDir.'/package.json'), true, flags: \JSON_THROW_ON_ERROR)['dependencies']['playwright'];
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(-[\w.-]+)?$/D', $expected);
        $process = new Process(
            [\PHP_BINARY, $this->serverDir.'/playwright-install'],
            env: ['PATH' => $this->stubBinDir.\PATH_SEPARATOR.getenv('PATH')],
        );

        file_put_contents($module.'/package.json', '{"version":"1.0.0"}');
        $process->mustRun();
        $this->assertStringContainsString("Warning: expected Playwright $expected, found 1.0.0", $process->getOutput());

        file_put_contents($module.'/package.json', json_encode(['version' => $expected], \JSON_THROW_ON_ERROR));
        $process->mustRun();
        $this->assertStringNotContainsString('Warning:', $process->getOutput());
    }

    private function runInstaller(string ...$arguments): Process
    {
        $process = new Process(
            [\PHP_BINARY, $this->serverDir.'/playwright-install', '--dry-run', '--verbose', ...$arguments],
            env: ['PATH' => $this->stubBinDir.\PATH_SEPARATOR.getenv('PATH')],
        );
        $process->run();

        return $process;
    }

    private function stubCommand(string $name, string $version): void
    {
        $path = $this->stubBinDir.'/'.$name;

        file_put_contents($path, "#!/bin/sh\necho {$version}\n");
        \chmod($path, 0o755);
    }

    private function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }

            $path = $directory.'/'.$entry;

            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);

                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}
