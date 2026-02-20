<?php

namespace D3\Tests;

use D3\Dragdropdo;
use PHPUnit\Framework\TestCase;

/**
 * Live API tests for D3 PHP Client
 *
 * These tests make real API calls and require:
 * - RUN_LIVE_TESTS=1 environment variable
 * - D3_API_KEY environment variable with a valid API key
 */
class D3ClientLiveTest extends TestCase
{
    private const API_BASE = 'https://api-dev.dragdropdo.com';
    private static $apiKey;
    private static $runLive;

    public static function setUpBeforeClass(): void
    {
        self::$apiKey = getenv('D3_API_KEY') ?: '';
        self::$runLive = getenv('RUN_LIVE_TESTS') === '1';
    }

    protected function setUp(): void
    {
        if (!self::$runLive || !self::$apiKey) {
            $this->markTestSkipped('Skipping live API tests. Set RUN_LIVE_TESTS=1 and D3_API_KEY to run.');
        }
    }

    public function testUploadConvertPollDownload(): void
    {
        if (!self::$apiKey) {
            $this->fail('D3_API_KEY is required for live tests');
        }

        $apiBase = getenv('D3_BASE_URL') ?: self::API_BASE;

        // Create client
        $client = new Dragdropdo([
            'api_key' => self::$apiKey,
            'base_url' => $apiBase,
            'timeout' => 120000, // 120 seconds
        ]);

        // Create temporary test file
        $tmpFile = tempnam(sys_get_temp_dir(), 'd3-live-');
        file_put_contents($tmpFile, 'hello world');
        register_shutdown_function(function () use ($tmpFile) {
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }
        });

        echo "[live-test] Uploading file...\n";
        $upload = $client->uploadFile([
            'file' => $tmpFile,
            'file_name' => 'hello.txt',
            'mime_type' => 'text/plain',
            'parts' => 1,
        ]);
        echo "[live-test] Upload result: file_key={$upload['file_key']}, upload_id={$upload['upload_id']}\n";

        echo "[live-test] Starting convert...\n";
        $fileKey = $upload['file_key'] ?? $upload['fileKey'] ?? null;
        $operation = $client->convert([$fileKey], 'png');
        echo "[live-test] Operation: main_task_id={$operation['main_task_id']}\n";

        echo "[live-test] Polling status...\n";
        $status = $client->pollStatus([
            'main_task_id' => $operation['main_task_id'] ?? $operation['mainTaskId'],
            'interval' => 3000, // 3 seconds
            'timeout' => 60000, // 60 seconds
        ]);
        echo "[live-test] Final status: operation_status={$status['operation_status']}\n";

        $opStatus = $status['operation_status'] ?? $status['operationStatus'] ?? null;
        $this->assertEquals('completed', $opStatus);
        $filesData = $status['files_data'] ?? $status['filesData'] ?? [];
        $this->assertNotEmpty($filesData);

        $link = $filesData[0]['download_link'] ?? $filesData[0]['downloadLink'] ?? null;
        $this->assertNotNull($link);

        if ($link) {
            echo "[live-test] Downloading output...\n";
            $response = file_get_contents($link);
            $this->assertNotFalse($response);
            $this->assertGreaterThan(0, strlen($response));
            echo "[live-test] Downloaded bytes: " . strlen($response) . "\n";
        }
    }
}

