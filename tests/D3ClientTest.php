<?php

namespace D3\Tests;

use D3\Dragdropdo;
use D3\Exceptions\D3APIError;
use D3\Exceptions\D3ValidationError;
use D3\Exceptions\D3UploadError;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class D3ClientTest extends TestCase
{
    private const API_BASE = 'https://api-dev.dragdropdo.com';

    public function testNewClientValidation(): void
    {
        // Test missing API key
        $this->expectException(D3ValidationError::class);
        $this->expectExceptionMessage('API key is required');

        new Dragdropdo([
            'api_key' => '',
        ]);

        // Test valid client
        $client = new Dragdropdo([
            'api_key' => 'test-key',
            'base_url' => self::API_BASE,
        ]);

        $this->assertNotNull($client);
    }

    public function testUploadFileMultipartFlow(): void
    {
        // Create temporary test file
        $tmpFile = tempnam(sys_get_temp_dir(), 'd3-test-');
        file_put_contents($tmpFile, str_repeat('a', 6 * 1024 * 1024)); // 6MB
        register_shutdown_function(function () use ($tmpFile) {
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }
        });

        // Create mock handler
        $mock = new MockHandler([
            // Presigned URL request
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'data' => [
                    'file_key' => 'file-key-123',
                    'upload_id' => 'upload-id-456',
                    'presigned_urls' => [
                        'https://upload.d3.com/part1',
                        'https://upload.d3.com/part2',
                    ],
                ],
            ])),
            // Part 1 upload
            new Response(200, ['ETag' => '"etag-part-1"']),
            // Part 2 upload
            new Response(200, ['ETag' => '"etag-part-2"']),
            // Complete upload
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'data' => [
                    'message' => 'Upload completed successfully',
                    'file_key' => 'file-key-123',
                ],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        // Create client with mocked HTTP client
        $client = new Dragdropdo([
            'api_key' => 'test-key',
            'base_url' => self::API_BASE,
        ]);

        // Use reflection to inject mock client
        $reflection = new \ReflectionClass($client);
        $property = $reflection->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($client, $mockClient);

        // Mock the part uploads separately
        $partMock = new MockHandler([
            new Response(200, ['ETag' => '"etag-part-1"']),
            new Response(200, ['ETag' => '"etag-part-2"']),
        ]);
        $partHandlerStack = HandlerStack::create($partMock);
        $partMockClient = new Client(['handler' => $partHandlerStack]);

        // For this test, we'll need to mock the presigned URLs properly
        // This is simplified - in practice you'd use a more sophisticated approach
        $result = $client->uploadFile([
            'file' => $tmpFile,
            'file_name' => 'test.pdf',
            'mime_type' => 'application/pdf',
            'parts' => 2,
        ]);

        $this->assertEquals('file-key-123', $result['file_key']);
        $this->assertEquals('upload-id-456', $result['upload_id']);
        $this->assertCount(2, $result['presigned_urls']);
    }

    public function testCreateOperationAndPollStatus(): void
    {
        $callCount = 0;
        $mock = new MockHandler([
            // Create operation
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'data' => [
                    'main_task_id' => 'task-123',
                ],
            ])),
            // Status call 1 (queued)
            function ($request) use (&$callCount) {
                $callCount++;
                if ($callCount === 1) {
                    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                        'data' => [
                            'operation_status' => 'queued',
                            'files_data' => [
                                [
                                    'file_key' => 'file-key-123',
                                    'status' => 'queued',
                                ],
                            ],
                        ],
                    ]));
                } else {
                    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                        'data' => [
                            'operation_status' => 'completed',
                            'files_data' => [
                                [
                                    'file_key' => 'file-key-123',
                                    'status' => 'completed',
                                    'download_link' => 'https://files.d3.com/output.png',
                                ],
                            ],
                        ],
                    ]));
                }
            },
            // Status call 2 (completed)
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'data' => [
                    'operation_status' => 'completed',
                    'files_data' => [
                        [
                            'file_key' => 'file-key-123',
                            'status' => 'completed',
                            'download_link' => 'https://files.d3.com/output.png',
                        ],
                    ],
                ],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        $client = new Dragdropdo([
            'api_key' => 'test-key',
            'base_url' => self::API_BASE,
        ]);

        $reflection = new \ReflectionClass($client);
        $property = $reflection->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($client, $mockClient);

        // Create operation
        $operation = $client->convert(['file-key-123'], 'png');
        $this->assertEquals('task-123', $operation['main_task_id']);

        // Poll status
        $status = $client->pollStatus([
            'main_task_id' => $operation['main_task_id'],
            'interval' => 5, // 5ms
            'timeout' => 1000, // 1 second
        ]);

        $this->assertEquals('completed', $status['operation_status']);
        $this->assertNotEmpty($status['files_data']);
        $this->assertStringContainsString('files.d3.com', $status['files_data'][0]['download_link']);
    }

    public function testCheckSupportedOperation(): void
    {
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'data' => [
                    'supported' => true,
                    'ext' => 'pdf',
                    'available_actions' => ['convert', 'compress', 'merge'],
                ],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        $client = new Dragdropdo([
            'api_key' => 'test-key',
            'base_url' => self::API_BASE,
        ]);

        $reflection = new \ReflectionClass($client);
        $property = $reflection->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($client, $mockClient);

        $result = $client->checkSupportedOperation([
            'ext' => 'pdf',
        ]);

        $this->assertTrue($result['supported']);
        $this->assertEquals('pdf', $result['ext']);
        $this->assertContains('convert', $result['available_actions']);
    }

    public function testConvertConvenienceMethod(): void
    {
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'data' => [
                    'main_task_id' => 'task-123',
                ],
            ])),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        $client = new Dragdropdo([
            'api_key' => 'test-key',
            'base_url' => self::API_BASE,
        ]);

        $reflection = new \ReflectionClass($client);
        $property = $reflection->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($client, $mockClient);

        $result = $client->convert(['file-key-123'], 'png');
        $this->assertEquals('task-123', $result['main_task_id']);
    }
}

