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

namespace Playwright\Screenshot;

use Playwright\Exception\RuntimeException;

/**
 * Utility for generating screenshot filenames and managing screenshot directories.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class ScreenshotHelper
{
    /**
     * File extensions of the images a screenshot can produce.
     */
    private const EXTENSIONS = ['png', 'jpeg', 'jpg', 'webp'];

    /**
     * File extension matching a screenshot type option, png for any other value.
     *
     * @internal
     */
    public static function extensionFor(mixed $type): string
    {
        return match ($type) {
            'jpeg' => 'jpeg',
            'webp' => 'webp',
            default => 'png',
        };
    }

    /**
     * Generate an auto screenshot filename based on current datetime and URL.
     *
     * Format: YYYYMMDD_HHMMSS_mmm_url-slug.<extension>
     * Example: 20240811_143052_123_github-com-smnandre.png
     */
    public static function generateFilename(string $url, string $directory, string $extension = 'png'): string
    {
        $now = microtime(true);
        $datetime = date('Ymd_His', (int) $now);
        $milliseconds = sprintf('%03d', ($now - floor($now)) * 1000);

        $urlSlug = self::slugifyUrl($url, 40);
        $safeExtension = ltrim($extension, '.');

        $filename = sprintf('%s_%s_%s.%s', $datetime, $milliseconds, $urlSlug, $safeExtension ?: 'png');

        self::ensureDirectoryExists($directory);

        return $directory.DIRECTORY_SEPARATOR.$filename;
    }

    /**
     * Slugify a URL for use in filenames.
     *
     * @param string $url       The URL to slugify
     * @param int    $maxLength Maximum length of the slug
     *
     * @return string The slugified URL
     */
    public static function slugifyUrl(string $url, int $maxLength = 40): string
    {
        // Credentials, query strings and fragments can carry secrets: keep host, port and path only.
        $parts = parse_url($url);
        if (false !== $parts && isset($parts['host'])) {
            $url = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '');
        } else {
            $url = preg_replace('/[,?#].*$/s', '', $url) ?? '';
        }

        return self::slugifyName(preg_replace('#^https?://#i', '', $url) ?? '', $maxLength);
    }

    /**
     * Slugify a name, such as a screenshot suffix, for use in filenames.
     *
     * @internal
     */
    public static function slugifyName(string $name, int $maxLength = 40): string
    {
        $slug = preg_replace('#^www\.#i', '', $name);
        if (null === $slug) {
            $slug = 'invalid-url';
        }

        $slug = preg_replace('/[^a-zA-Z0-9]+/', '-', $slug);
        if (null === $slug) {
            $slug = 'invalid-url';
        } else {
            $slug = trim($slug, '-');
            $slug = strtolower($slug);
        }

        $slug = substr($slug, 0, $maxLength);
        $slug = rtrim($slug, '-');

        return $slug ?: 'screenshot';
    }

    /**
     * Ensure a directory exists, creating it if necessary.
     *
     * @param string $directory The directory path
     *
     * @throws \RuntimeException If directory cannot be created
     */
    public static function ensureDirectoryExists(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Failed to create screenshot directory: %s', $directory));
        }
    }

    /**
     * Clean up old screenshots in a directory.
     *
     * Screenshots are the .png, .jpeg, .jpg and .webp files, whatever the case.
     *
     * @param string $directory The directory to clean
     * @param int    $maxAge    Maximum age in seconds (default: 7 days)
     * @param int    $maxFiles  Maximum number of files to keep (default: 100)
     */
    public static function cleanupOldScreenshots(string $directory, int $maxAge = 604800, int $maxFiles = 100): int
    {
        if (!is_dir($directory)) {
            return 0;
        }

        $files = [];
        $currentTime = time();
        $cleanedCount = 0;

        foreach (new \DirectoryIterator($directory) as $fileInfo) {
            if ($fileInfo->isDot() || !self::isScreenshotFile($fileInfo)) {
                continue;
            }

            $filePath = $fileInfo->getPathname();
            $modTime = $fileInfo->getMTime();

            if (($currentTime - $modTime) > $maxAge) {
                if (unlink($filePath)) {
                    ++$cleanedCount;
                }
                continue;
            }

            $files[] = [
                'path' => $filePath,
                'mtime' => $modTime,
            ];
        }

        if (count($files) > $maxFiles) {
            usort($files, fn ($a, $b) => $a['mtime'] <=> $b['mtime']);

            $filesToDelete = array_slice($files, 0, count($files) - $maxFiles);
            foreach ($filesToDelete as $file) {
                if (unlink($file['path'])) {
                    ++$cleanedCount;
                }
            }
        }

        return $cleanedCount;
    }

    /**
     * Get information about screenshots in a directory.
     *
     * Screenshots are the .png, .jpeg, .jpg and .webp files, whatever the case.
     *
     * @param string $directory The directory to analyze
     *
     * @return array{count: int, totalSize: int, oldestFile: string|null, newestFile: string|null}
     */
    public static function getDirectoryInfo(string $directory): array
    {
        $info = [
            'count' => 0,
            'totalSize' => 0,
            'oldestFile' => null,
            'newestFile' => null,
            'oldestTime' => null,
            'newestTime' => null,
        ];

        if (!is_dir($directory)) {
            unset($info['oldestTime'], $info['newestTime']);

            return $info;
        }

        foreach (new \DirectoryIterator($directory) as $fileInfo) {
            if ($fileInfo->isDot() || !self::isScreenshotFile($fileInfo)) {
                continue;
            }

            ++$info['count'];
            $info['totalSize'] += $fileInfo->getSize();

            $mtime = $fileInfo->getMTime();

            if (null === $info['oldestTime'] || $mtime < $info['oldestTime']) {
                $info['oldestTime'] = $mtime;
                $info['oldestFile'] = $fileInfo->getFilename();
            }

            if (null === $info['newestTime'] || $mtime > $info['newestTime']) {
                $info['newestTime'] = $mtime;
                $info['newestFile'] = $fileInfo->getFilename();
            }
        }

        unset($info['oldestTime'], $info['newestTime']);

        return $info;
    }

    private static function isScreenshotFile(\SplFileInfo $fileInfo): bool
    {
        return in_array(strtolower($fileInfo->getExtension()), self::EXTENSIONS, true);
    }
}
