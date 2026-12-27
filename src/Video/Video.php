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

namespace Playwright\Video;

use Playwright\Exception\RuntimeException;
use Playwright\Transport\TransportInterface;

/**
 * Represents a recorded page video.
 *
 * The video exposes the recording path when available and lets callers save or delete the file.
 * File operations wait for the browser to finish writing the recording when needed.
 */
final class Video implements VideoInterface
{
    public function __construct(
        private readonly TransportInterface $transport,
        private readonly string $videoId,
        private readonly ?string $videoPath,
    ) {
    }

    public function delete(): void
    {
        $this->sendCommand('delete');
        if (null !== $this->videoPath && file_exists($this->videoPath)) {
            unlink($this->videoPath);
        }
    }

    public function path(): string
    {
        if (null === $this->videoPath) {
            throw new RuntimeException('Path is not available when connecting remotely. Use saveAs() to save a local copy.');
        }

        return $this->videoPath;
    }

    public function saveAs(string $path): void
    {
        $this->sendCommand('saveAs', ['path' => $path]);
        if (null !== $this->videoPath && file_exists($this->videoPath) && $this->videoPath !== $path) {
            $directory = dirname($path);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            copy($this->videoPath, $path);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function sendCommand(string $action, array $params = []): void
    {
        $response = $this->transport->send(array_merge($params, [
            'action' => 'video.'.$action,
            'videoId' => $this->videoId,
        ]));
        if (isset($response['error'])) {
            throw new RuntimeException(is_string($response['error']) ? $response['error'] : 'Video operation failed');
        }
    }
}
