<?php

namespace D3;

use D3\Exceptions\D3APIError;
use D3\Exceptions\D3ClientError;
use D3\Exceptions\D3TimeoutError;
use D3\Exceptions\D3UploadError;
use D3\Exceptions\D3ValidationError;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * Dragdropdo Business API Client
 *
 * A PHP client library for interacting with the Dragdropdo Business API.
 * Provides methods for file uploads, operations, and status checking.
 */
class Dragdropdo
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;
    private array $headers;
    private Client $httpClient;

    /**
     * Create a new D3 Client instance
     *
     * @param array $config Client configuration
     * @throws D3ValidationError
     *
     * @example
     * ```php
     * $client = new Dragdropdo([
     *     'api_key' => 'your-api-key',
     *     'base_url' => 'https://api-dev.dragdropdo.com',
     *     'timeout' => 30000
     * ]);
     * ```
     */
    public function __construct(array $config)
    {
        if (empty($config['api_key'])) {
            throw new D3ValidationError("API key is required");
        }

        $this->apiKey = $config['api_key'];
        $this->baseUrl = rtrim($config['base_url'] ?? 'https://api-dev.dragdropdo.com', '/');
        $this->timeout = $config['timeout'] ?? 30000;
        $this->headers = array_merge([
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . $this->apiKey,
        ], $config['headers'] ?? []);

        $this->httpClient = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => $this->timeout / 1000, // Convert ms to seconds
            'headers' => $this->headers,
        ]);
    }

    /**
     * Upload a file to D3 storage
     *
     * This method handles the complete upload flow:
     * 1. Request presigned URLs from the API
     * 2. Upload file parts to presigned URLs
     * 3. Return the file key for use in operations
     *
     * @param array $options Upload options
     * @return array Upload response with file key
     * @throws D3ValidationError|D3UploadError|D3APIError
     *
     * @example
     * ```php
     * $result = $client->uploadFile([
     *     'file' => '/path/to/file.pdf',
     *     'file_name' => 'document.pdf',
     *     'mime_type' => 'application/pdf',
     *     'on_progress' => function($progress) {
     *         echo "Upload: {$progress['percentage']}%\n";
     *     }
     * ]);
     * echo "File key: {$result['file_key']}\n";
     * ```
     */
    public function uploadFile(array $options): array
    {
        if (empty($options['file_name'])) {
            throw new D3ValidationError("file_name is required");
        }

        if (!is_string($options['file'])) {
            throw new D3ValidationError("file must be a file path string");
        }

        if (!file_exists($options['file'])) {
            throw new D3ValidationError("File not found: {$options['file']}");
        }

        $fileSize = filesize($options['file']);

        // Calculate parts if not provided
        $chunkSize = 5 * 1024 * 1024; // 5MB per part
        $calculatedParts = $options['parts'] ?? (int)ceil($fileSize / $chunkSize);
        $actualParts = max(1, min($calculatedParts, 100)); // Limit to 100 parts

        // Detect MIME type if not provided
        $detectedMimeType = $options['mime_type'] ?? $this->getMimeType($options['file_name']);

        try {
            // Step 1: Request presigned URLs
            $uploadResponse = $this->request('POST', '/api/v1/initiate-upload', [
                'file_name' => $options['file_name'],
                'size' => $fileSize,
                'mime_type' => $detectedMimeType,
                'parts' => $actualParts,
            ]);

            $uploadData = $uploadResponse['data'];
            $fileKey = $uploadData['file_key'];
            $uploadId = $uploadData['upload_id'];
            $presignedUrls = $uploadData['presigned_urls'];
            $objectName = $uploadData['object_name'] ?? null;

            if (count($presignedUrls) !== $actualParts) {
                throw new D3UploadError(
                    "Mismatch: requested {$actualParts} parts but received " . count($presignedUrls) . " presigned URLs"
                );
            }

            if (empty($uploadId)) {
                throw new D3UploadError("Upload ID not received from server");
            }

            // Step 2: Upload file parts and capture ETags
            $chunkSizePerPart = (int)ceil($fileSize / $actualParts);
            $bytesUploaded = 0;
            $uploadParts = [];

            $fileHandle = fopen($options['file'], 'rb');
            if (!$fileHandle) {
                throw new D3UploadError("Failed to open file: {$options['file']}");
            }

            for ($i = 0; $i < $actualParts; $i++) {
                $start = $i * $chunkSizePerPart;
                $end = min($start + $chunkSizePerPart, $fileSize);
                $partSize = $end - $start;

                // Read chunk
                fseek($fileHandle, $start);
                $chunk = fread($fileHandle, $partSize);

                // Upload chunk and capture ETag from response headers
                $putResponse = $this->httpClient->put($presignedUrls[$i], [
                    'body' => $chunk,
                    'headers' => ['Content-Type' => $detectedMimeType],
                ]);

                // Extract ETag from response
                $etag = $putResponse->getHeader('ETag')[0] ?? $putResponse->getHeader('etag')[0] ?? '';
                if (empty($etag)) {
                    fclose($fileHandle);
                    throw new D3UploadError("Failed to get ETag for part " . ($i + 1));
                }

                $uploadParts[] = [
                    'etag' => trim($etag, '"'), // Remove quotes if present
                    'part_number' => $i + 1,
                ];

                $bytesUploaded += $partSize;

                // Report progress
                if (isset($options['on_progress']) && is_callable($options['on_progress'])) {
                    $progress = [
                        'current_part' => $i + 1,
                        'total_parts' => $actualParts,
                        'bytes_uploaded' => $bytesUploaded,
                        'total_bytes' => $fileSize,
                        'percentage' => (int)round(($bytesUploaded / $fileSize) * 100),
                    ];
                    $options['on_progress']($progress);
                }
            }

            fclose($fileHandle);

            // Step 3: Complete the multipart upload
            try {
                $this->request('POST', '/api/v1/complete-upload', [
                    'file_key' => $fileKey,
                    'upload_id' => $uploadId,
                    'object_name' => $objectName,
                    'parts' => $uploadParts,
                ]);
            } catch (D3ClientError $e) {
                throw new D3UploadError("Failed to complete upload: {$e->getMessage()}", $e);
            }

            return [
                'file_key' => $fileKey,
                'upload_id' => $uploadId,
                'presigned_urls' => $presignedUrls,
                'object_name' => $objectName,
                // CamelCase aliases for compatibility
                'fileKey' => $fileKey,
                'uploadId' => $uploadId,
                'presignedUrls' => $presignedUrls,
                'objectName' => $objectName,
            ];
        } catch (D3ClientError | D3APIError $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new D3UploadError("Upload failed: {$e->getMessage()}", $e);
        }
    }

    /**
     * Check if an operation is supported for a file extension
     *
     * @param array $options Supported operation options
     * @return array Supported operation response
     * @throws D3ValidationError|D3APIError|D3ClientError
     */
    public function checkSupportedOperation(array $options): array
    {
        if (empty($options['ext'])) {
            throw new D3ValidationError("Extension (ext) is required");
        }

        try {
            $response = $this->request('POST', '/api/v1/supported-operation', [
                'ext' => $options['ext'],
                'action' => $options['action'] ?? null,
                'parameters' => $options['parameters'] ?? null,
            ]);

            return $response['data'];
        } catch (D3ClientError | D3APIError $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new D3ClientError("Failed to check supported operation: {$e->getMessage()}", null, null, $e);
        }
    }

    /**
     * Create a file operation (convert, compress, merge, zip, etc.)
     *
     * @param array $options Operation options
     * @return array Operation response with main task ID
     * @throws D3ValidationError|D3APIError|D3ClientError
     */
    public function createOperation(array $options): array
    {
        if (empty($options['action'])) {
            throw new D3ValidationError("Action is required");
        }
        if (empty($options['file_keys']) || !is_array($options['file_keys']) || count($options['file_keys']) === 0) {
            throw new D3ValidationError("At least one file key is required");
        }

        try {
            $response = $this->request('POST', '/api/v1/do', [
                'action' => $options['action'],
                'file_keys' => $options['file_keys'],
                'parameters' => $options['parameters'] ?? null,
                'notes' => $options['notes'] ?? null,
            ]);

            $data = $response['data'];
            return [
                'main_task_id' => $data['main_task_id'],
                'mainTaskId' => $data['main_task_id'], // CamelCase alias
            ];
        } catch (D3ClientError | D3APIError $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new D3ClientError("Failed to create operation: {$e->getMessage()}", null, null, $e);
        }
    }

    // Convenience methods

    /**
     * Convert files to a different format
     */
    public function convert(array $fileKeys, string $convertTo, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'convert',
            'file_keys' => $fileKeys,
            'parameters' => ['convert_to' => $convertTo],
            'notes' => $notes,
        ]);
    }

    /**
     * Compress files
     */
    public function compress(array $fileKeys, string $compressionValue = 'recommended', ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'compress',
            'file_keys' => $fileKeys,
            'parameters' => ['compression_value' => $compressionValue],
            'notes' => $notes,
        ]);
    }

    /**
     * Merge multiple files
     */
    public function merge(array $fileKeys, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'merge',
            'file_keys' => $fileKeys,
            'notes' => $notes,
        ]);
    }

    /**
     * Create a ZIP archive from files
     */
    public function zip(array $fileKeys, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'zip',
            'file_keys' => $fileKeys,
            'notes' => $notes,
        ]);
    }

    /**
     * Share files (generate shareable links)
     */
    public function share(array $fileKeys, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'share',
            'file_keys' => $fileKeys,
            'notes' => $notes,
        ]);
    }

    /**
     * Lock PDF with password
     */
    public function lockPdf(array $fileKeys, string $password, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'lock',
            'file_keys' => $fileKeys,
            'parameters' => ['password' => $password],
            'notes' => $notes,
        ]);
    }

    /**
     * Unlock PDF with password
     */
    public function unlockPdf(array $fileKeys, string $password, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'unlock',
            'file_keys' => $fileKeys,
            'parameters' => ['password' => $password],
            'notes' => $notes,
        ]);
    }

    /**
     * Reset PDF password
     */
    public function resetPdfPassword(array $fileKeys, string $oldPassword, string $newPassword, ?array $notes = null): array
    {
        return $this->createOperation([
            'action' => 'reset_password',
            'file_keys' => $fileKeys,
            'parameters' => [
                'old_password' => $oldPassword,
                'new_password' => $newPassword,
            ],
            'notes' => $notes,
        ]);
    }

    /**
     * Get operation status
     *
     * @param array $options Status options
     * @return array Status response
     * @throws D3ValidationError|D3APIError|D3ClientError
     */
    public function getStatus(array $options): array
    {
        if (empty($options['main_task_id'])) {
            throw new D3ValidationError("main_task_id is required");
        }

        try {
            $url = "/api/v1/status/{$options['main_task_id']}";
            if (!empty($options['file_task_id'])) {
                $url .= "/{$options['file_task_id']}";
            }

            $response = $this->request('GET', $url);
            $data = $response['data'];
            
            // Map snake_case to camelCase
            $rawStatus = strtolower($data['operation_status'] ?? '');
            $result = [
                'operation_status' => $rawStatus,
                'operationStatus' => $rawStatus,
                'files_data' => [],
                'filesData' => [],
            ];
            
            $filesData = $data['files_data'] ?? [];
            foreach ($filesData as $file) {
                $fileData = [
                    'file_key' => $file['file_key'] ?? null,
                    'fileKey' => $file['file_key'] ?? null,
                    'status' => strtolower($file['status'] ?? ''),
                    'download_link' => $file['download_link'] ?? null,
                    'downloadLink' => $file['download_link'] ?? null,
                    'error_code' => $file['error_code'] ?? null,
                    'errorCode' => $file['error_code'] ?? null,
                    'error_message' => $file['error_message'] ?? null,
                    'errorMessage' => $file['error_message'] ?? null,
                ];
                $result['files_data'][] = $fileData;
                $result['filesData'][] = $fileData;
            }
            
            return $result;
        } catch (D3ClientError | D3APIError $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new D3ClientError("Failed to get status: {$e->getMessage()}", null, null, $e);
        }
    }

    /**
     * Poll operation status until completion or failure
     *
     * @param array $options Poll status options
     * @return array Status response with final status
     * @throws D3TimeoutError|D3ValidationError|D3APIError|D3ClientError
     */
    public function pollStatus(array $options): array
    {
        $interval = $options['interval'] ?? 2000;
        $timeout = $options['timeout'] ?? 300000;
        $startTime = (int)(microtime(true) * 1000);

        while (true) {
            // Check timeout
            if (((int)(microtime(true) * 1000)) - $startTime > $timeout) {
                throw new D3TimeoutError("Polling timed out after {$timeout}ms");
            }

            // Get status
            $status = $this->getStatus($options);

            // Call update callback
            if (isset($options['on_update']) && is_callable($options['on_update'])) {
                $options['on_update']($status);
            }

            // Check if completed or failed
            $opStatus = $status['operation_status'] ?? $status['operationStatus'] ?? null;
            if (in_array($opStatus, ['completed', 'failed'])) {
                return $status;
            }

            // Wait before next poll
            usleep($interval * 1000); // Convert ms to microseconds
        }
    }

    /**
     * Make an HTTP request to the API
     *
     * @param string $method HTTP method
     * @param string $endpoint API endpoint
     * @param array|null $data Request data
     * @return array Response data
     * @throws D3APIError|D3ClientError
     */
    private function request(string $method, string $endpoint, ?array $data = null): array
    {
        try {
            $options = [];
            if ($data !== null) {
                $options['json'] = $data;
            }

            $response = $this->httpClient->request($method, $endpoint, $options);
            return json_decode($response->getBody()->getContents(), true);
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $response = $e->getResponse();
                $statusCode = $response->getStatusCode();
                $body = json_decode($response->getBody()->getContents(), true);
                $message = $body['message'] ?? $body['error'] ?? $e->getMessage() ?? 'API request failed';
                $code = $body['code'] ?? null;
                throw new D3APIError($message, $statusCode, $code, $body);
            }
            throw new D3ClientError("Network error: {$e->getMessage()}");
        } catch (\Exception $e) {
            throw new D3ClientError("Request error: {$e->getMessage()}");
        }
    }

    /**
     * Get MIME type from file extension
     */
    private function getMimeType(string $fileName): string
    {
        $mimeTypes = [
            '.pdf' => 'application/pdf',
            '.jpg' => 'image/jpeg',
            '.jpeg' => 'image/jpeg',
            '.png' => 'image/png',
            '.gif' => 'image/gif',
            '.webp' => 'image/webp',
            '.doc' => 'application/msword',
            '.docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            '.xls' => 'application/vnd.ms-excel',
            '.xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            '.zip' => 'application/zip',
            '.txt' => 'text/plain',
            '.mp4' => 'video/mp4',
            '.mp3' => 'audio/mpeg',
        ];

        $ext = strtolower(strrchr($fileName, '.'));
        return $mimeTypes[$ext] ?? mime_content_type($fileName) ?: 'application/octet-stream';
    }
}

