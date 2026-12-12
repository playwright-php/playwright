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

namespace Playwright\Tests\Unit\Screenshot;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Playwright\Screenshot\ScreenshotHelper;

#[CoversClass(ScreenshotHelper::class)]
class ScreenshotHelperTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir().'/playwright-test-'.uniqid('', true);
        mkdir($this->testDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->testDir)) {
            array_map('unlink', glob($this->testDir.'/*') ?: []);
            rmdir($this->testDir);
        }
    }

    #[DataProvider('provideUrls')]
    public function testSlugifyUrl(string $input, string $expected, int $maxLength = 40): void
    {
        $result = ScreenshotHelper::slugifyUrl($input, $maxLength);
        $this->assertSame($expected, $result, "Failed for input: $input");
    }

    public static function provideUrls(): array
    {
        return [
            ['https://example.com', 'example-com'],
            ['https://www.github.com/user/repo', 'github-com-user-repo'],
            ['http://api.service.com/v1/users?id=123', 'api-service-com-v1-users'],
            ['https://sub.domain.co.uk/path/file.html', 'sub-domain-co-uk-path-file-html'],
            ['invalid-chars!@#$%^&*()', 'invalid-chars'],
            ['!@#$%^&*()', 'screenshot'],
            ['', 'screenshot'],
            ['https://sub.domain.co.uk/path/file.html', 'sub-domain', 11],
            ['https://example.com/very-long-path-that-exceeds-the-maximum-length-limit', 'example-com-very-lon', 20],
            ['http://localhost:8888/page2.html', 'localhost-8888-page2-html'],
            ['https://alice:password@example.com/private-token?key=query-secret#fragment-secret', 'example-com-private-token'],
            ['https://app.test/reset?token=abc123', 'app-test-reset'],
            ['about:blank', 'about-blank'],
            ['data:text/html,<h1>secret</h1>', 'data-text-html'],
        ];
    }

    public function testGenerateFilename(): void
    {
        $url = 'https://github.com/user/repo';
        $filename = ScreenshotHelper::generateFilename($url, $this->testDir);

        $basename = basename($filename);
        $this->assertMatchesRegularExpression(
            '/^\d{8}_\d{6}_\d{3}_github-com-user-repo\.png$/',
            $basename
        );

        $this->assertDirectoryExists($this->testDir);
        $this->assertSame($this->testDir.'/'.$basename, $filename);
    }

    public function testGenerateFilenameCreatesDirectory(): void
    {
        $nonExistentDir = $this->testDir.'/nested/subdir';
        $this->assertDirectoryDoesNotExist($nonExistentDir);

        $filename = ScreenshotHelper::generateFilename('https://example.com', $nonExistentDir);

        $this->assertDirectoryExists($nonExistentDir);
        $this->assertStringStartsWith($nonExistentDir.'/', $filename);
    }

    public function testEnsureDirectoryExists(): void
    {
        $newDir = $this->testDir.'/new/nested/directory';
        $this->assertDirectoryDoesNotExist($newDir);

        ScreenshotHelper::ensureDirectoryExists($newDir);

        $this->assertDirectoryExists($newDir);
    }

    public function testEnsureDirectoryExistsIdempotent(): void
    {
        ScreenshotHelper::ensureDirectoryExists($this->testDir);
        ScreenshotHelper::ensureDirectoryExists($this->testDir);

        $this->assertDirectoryExists($this->testDir);
    }

    public function testGetDirectoryInfoEmpty(): void
    {
        $info = ScreenshotHelper::getDirectoryInfo($this->testDir);

        $expected = [
            'count' => 0,
            'totalSize' => 0,
            'oldestFile' => null,
            'newestFile' => null,
        ];

        $this->assertSame($expected, $info);
    }

    public function testGetDirectoryInfoWithFiles(): void
    {
        $oldPath = $this->testDir.'/old.png';
        $newPath = $this->testDir.'/new.png';

        file_put_contents($oldPath, 'fake png data 1');
        file_put_contents($newPath, 'fake png data 2 longer');
        touch($oldPath, time() - 10);
        touch($newPath, time());
        file_put_contents($this->testDir.'/not-png.txt', 'should be ignored');

        $info = ScreenshotHelper::getDirectoryInfo($this->testDir);

        $this->assertEquals(2, $info['count']);
        $this->assertEquals(37, $info['totalSize']);
        $this->assertEquals('old.png', $info['oldestFile']);
        $this->assertEquals('new.png', $info['newestFile']);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideExtensionForCases(): iterable
    {
        yield 'no type' => [null, 'png'];
        yield 'png' => ['png', 'png'];
        yield 'jpeg' => ['jpeg', 'jpeg'];
        yield 'webp' => ['webp', 'webp'];
        yield 'unknown type' => ['gif', 'png'];
        yield 'path-like value' => ['../evil', 'png'];
    }

    #[DataProvider('provideExtensionForCases')]
    public function testExtensionFor(mixed $type, string $expected): void
    {
        $this->assertSame($expected, ScreenshotHelper::extensionFor($type));
    }

    public function testGetDirectoryInfoCountsEveryScreenshotFormat(): void
    {
        foreach (['a.png', 'b.jpeg', 'c.jpg', 'd.webp', 'e.PNG', 'f.txt'] as $name) {
            file_put_contents($this->testDir.'/'.$name, 'x');
        }

        $info = ScreenshotHelper::getDirectoryInfo($this->testDir);

        $this->assertSame(5, $info['count']);
    }

    public function testCleanupRemovesOldScreenshotsOfEveryFormat(): void
    {
        foreach (['a.png', 'b.jpeg', 'c.jpg', 'd.webp', 'e.txt'] as $name) {
            file_put_contents($this->testDir.'/'.$name, 'x');
            touch($this->testDir.'/'.$name, time() - 7200);
        }

        $cleaned = ScreenshotHelper::cleanupOldScreenshots($this->testDir, 3600);

        $this->assertSame(4, $cleaned);
        $this->assertSame(['e.txt'], array_map('basename', glob($this->testDir.'/*') ?: []));
    }

    public function testCleanupOldScreenshots(): void
    {
        $oldFile = $this->testDir.'/old.png';
        $newFile = $this->testDir.'/new.png';

        file_put_contents($oldFile, 'old');
        file_put_contents($newFile, 'new');

        touch($oldFile, time() - 7200);

        $cleaned = ScreenshotHelper::cleanupOldScreenshots($this->testDir, 3600);

        $this->assertSame(1, $cleaned);
        $this->assertFileDoesNotExist($oldFile);
        $this->assertFileExists($newFile);
    }

    public function testCleanupOldScreenshotsByCount(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $file = $this->testDir."/file{$i}.png";
            file_put_contents($file, "data $i");
            touch($file, time() - $i);
            usleep(1000);
        }

        $cleaned = ScreenshotHelper::cleanupOldScreenshots($this->testDir, 86400, 3);

        $this->assertSame(2, $cleaned);

        $remaining = glob($this->testDir.'/*.png');
        $this->assertCount(3, $remaining);

        $this->assertFileExists($this->testDir.'/file1.png');
        $this->assertFileExists($this->testDir.'/file2.png');
        $this->assertFileExists($this->testDir.'/file3.png');
        $this->assertFileDoesNotExist($this->testDir.'/file4.png');
        $this->assertFileDoesNotExist($this->testDir.'/file5.png');
    }

    public function testCleanupNonExistentDirectory(): void
    {
        $cleaned = ScreenshotHelper::cleanupOldScreenshots('/non/existent/directory');
        $this->assertEquals(0, $cleaned);
    }

    public function testGetDirectoryInfoNonExistent(): void
    {
        $info = ScreenshotHelper::getDirectoryInfo('/non/existent/directory');

        $expected = [
            'count' => 0,
            'totalSize' => 0,
            'oldestFile' => null,
            'newestFile' => null,
        ];

        $this->assertEquals($expected, $info);
    }

    public function testFilenameUniqueness(): void
    {
        $url = 'https://example.com';

        $filenames = [];
        for ($i = 0; $i < 5; ++$i) {
            $filenames[] = basename(ScreenshotHelper::generateFilename($url, $this->testDir));
            usleep(1000);
        }

        $uniqueFilenames = array_unique($filenames);
        $this->assertCount(5, $uniqueFilenames, 'Generated filenames should be unique');
    }
}
