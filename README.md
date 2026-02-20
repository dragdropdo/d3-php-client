# DragDropDo PHP SDK

Official PHP client library for the D3 Business API. This library provides a simple and elegant interface for developers to interact with D3's file processing services.

## Features

- ✅ **File Upload** - Upload files with automatic multipart handling
- ✅ **Operation Support** - Check which operations are available for file types
- ✅ **File Operations** - Convert, compress, merge, zip, and more
- ✅ **Status Polling** - Built-in polling for operation status
- ✅ **Error Handling** - Comprehensive error types and messages
- ✅ **Progress Tracking** - Upload progress callbacks

## Installation

```bash
composer require dragdropdo/sdk
```

## Quick Start

```php
<?php

require 'vendor/autoload.php';

use D3\Dragdropdo;
use D3\Exceptions\D3APIError;
use D3\Exceptions\D3ValidationError;

// Initialize the client
$client = new Dragdropdo([
    'api_key' => 'your-api-key-here',
    'base_url' => 'https://api.d3.com', // Optional, defaults to https://api.d3.com
    'timeout' => 30000, // Optional, defaults to 30000ms
]);

// Upload a file
$uploadResult = $client->uploadFile([
    'file' => '/path/to/document.pdf',
    'file_name' => 'document.pdf',
    'mime_type' => 'application/pdf',
]);

echo "File key: {$uploadResult['file_key']}\n";

// Check if convert to PNG is supported
$supported = $client->checkSupportedOperation([
    'ext' => 'pdf',
    'action' => 'convert',
    'parameters' => ['convert_to' => 'png'],
]);

if ($supported['supported']) {
    // Convert PDF to PNG
    $operation = $client->convert([$uploadResult['file_key']], 'png');

    // Poll for completion
    $status = $client->pollStatus([
        'main_task_id' => $operation['main_task_id'],
        'interval' => 2000, // Check every 2 seconds
        'on_update' => function($status) {
            echo "Status: {$status['operation_status']}\n";
        },
    ]);

    if ($status['operation_status'] === 'completed') {
        echo "Download links:\n";
        foreach ($status['files_data'] as $file) {
            echo "  {$file['download_link']}\n";
        }
    }
}
```

## API Reference

### Initialization

#### `new Dragdropdo(array $config)`

Create a new D3 client instance.

**Parameters:**

- `api_key` (required) - Your D3 API key
- `base_url` (optional) - Base URL of the D3 API (default: `'https://api.d3.com'`)
- `timeout` (optional) - Request timeout in milliseconds (default: `30000`)
- `headers` (optional) - Custom headers to include in all requests

**Example:**

```php
$client = new Dragdropdo([
    'api_key' => 'your-api-key',
    'base_url' => 'https://api.d3.com',
    'timeout' => 30000,
]);
```

---

### File Upload

#### `uploadFile(array $options): array`

Upload a file to D3 storage. This method handles the complete upload flow including multipart uploads.

**Parameters:**

- `file` (required) - File path (string)
- `file_name` (required) - Original file name
- `mime_type` (optional) - MIME type (auto-detected if not provided)
- `parts` (optional) - Number of parts for multipart upload (auto-calculated if not provided)
- `on_progress` (optional) - Progress callback function

**Returns:** Array with `file_key` and `presigned_urls`

**Example:**

```php
$result = $client->uploadFile([
    'file' => '/path/to/file.pdf',
    'file_name' => 'document.pdf',
    'mime_type' => 'application/pdf',
    'on_progress' => function($progress) {
        echo "Upload: {$progress['percentage']}%\n";
    },
]);
```

---

### Check Supported Operations

#### `checkSupportedOperation(array $options): array`

Check which operations are supported for a file extension.

**Parameters:**

- `ext` (required) - File extension (e.g., `'pdf'`, `'jpg'`)
- `action` (optional) - Specific action to check (e.g., `'convert'`, `'compress'`)
- `parameters` (optional) - Parameters for validation (e.g., `['convert_to' => 'png']`)

**Returns:** Array with support information

**Example:**

```php
// Get all available actions for PDF
$result = $client->checkSupportedOperation(['ext' => 'pdf']);
echo "Available actions: " . implode(', ', $result['available_actions']) . "\n";

// Check if convert to PNG is supported
$result = $client->checkSupportedOperation([
    'ext' => 'pdf',
    'action' => 'convert',
    'parameters' => ['convert_to' => 'png'],
]);
echo "Supported: " . ($result['supported'] ? 'true' : 'false') . "\n";
```

---

### Create Operations

#### `createOperation(array $options): array`

Create a file operation (convert, compress, merge, zip, etc.).

**Parameters:**

- `action` (required) - Action to perform: `'convert'`, `'compress'`, `'merge'`, `'zip'`, `'share'`, `'lock'`, `'unlock'`, `'reset_password'`
- `file_keys` (required) - Array of file keys from upload
- `parameters` (optional) - Action-specific parameters
- `notes` (optional) - User metadata

**Returns:** Array with `main_task_id`

**Example:**

```php
// Convert PDF to PNG
$result = $client->createOperation([
    'action' => 'convert',
    'file_keys' => ['file-key-123'],
    'parameters' => ['convert_to' => 'png'],
    'notes' => ['userId' => 'user-123'],
]);

// Compress PDF
$result = $client->createOperation([
    'action' => 'compress',
    'file_keys' => ['file-key-123'],
    'parameters' => ['compression_value' => 'recommended'],
]);

// Merge multiple PDFs
$result = $client->createOperation([
    'action' => 'merge',
    'file_keys' => ['file-key-1', 'file-key-2', 'file-key-3'],
]);
```

#### Convenience Methods

The client also provides convenience methods for common operations:

**Convert:**

```php
$client->convert($fileKeys, $convertTo, $notes = null);
// Example: $client->convert(['file-key-123'], 'png');
```

**Compress:**

```php
$client->compress($fileKeys, $compressionValue = 'recommended', $notes = null);
// Example: $client->compress(['file-key-123'], 'recommended');
```

**Merge:**

```php
$client->merge($fileKeys, $notes = null);
// Example: $client->merge(['file-key-1', 'file-key-2']);
```

**Zip:**

```php
$client->zip($fileKeys, $notes = null);
// Example: $client->zip(['file-key-1', 'file-key-2']);
```

**Share:**

```php
$client->share($fileKeys, $notes = null);
// Example: $client->share(['file-key-123']);
```

**Lock PDF:**

```php
$client->lockPdf($fileKeys, $password, $notes = null);
// Example: $client->lockPdf(['file-key-123'], 'secure-password');
```

**Unlock PDF:**

```php
$client->unlockPdf($fileKeys, $password, $notes = null);
// Example: $client->unlockPdf(['file-key-123'], 'password');
```

**Reset PDF Password:**

```php
$client->resetPdfPassword($fileKeys, $oldPassword, $newPassword, $notes = null);
// Example: $client->resetPdfPassword(['file-key-123'], 'old', 'new');
```

---

### Get Status

#### `getStatus(array $options): array`

Get the current status of an operation.

**Parameters:**

- `main_task_id` (required) - Main task ID from operation creation
- `file_task_id` (optional) - Specific file task ID

**Returns:** Array with operation and file statuses

**Example:**

```php
// Get main task status
$status = $client->getStatus(['main_task_id' => 'task-123']);

// Get specific file task status
$status = $client->getStatus([
    'main_task_id' => 'task-123',
    'file_task_id' => 'file-task-456',
]);

echo "Operation status: {$status['operation_status']}\n";
// Possible values: 'queued', 'running', 'completed', 'failed'

if ($status['operation_status'] === 'completed') {
    foreach ($status['files_data'] as $file) {
        echo "File {$file['file_key']}: {$file['status']}\n";
        if (isset($file['download_link'])) {
            echo "Download: {$file['download_link']}\n";
        }
    }
}
```

#### `pollStatus(array $options): array`

Poll operation status until completion or failure.

**Parameters:**

- `main_task_id` (required) - Main task ID
- `file_task_id` (optional) - Specific file task ID
- `interval` (optional) - Polling interval in milliseconds (default: `2000`)
- `timeout` (optional) - Maximum polling duration in milliseconds (default: `300000` = 5 minutes)
- `on_update` (optional) - Callback for each status update

**Returns:** Array with final status

**Example:**

```php
$status = $client->pollStatus([
    'main_task_id' => 'task-123',
    'interval' => 2000, // Check every 2 seconds
    'timeout' => 300000, // 5 minutes max
    'on_update' => function($status) {
        echo "Status: {$status['operation_status']}\n";
    },
]);

if ($status['operation_status'] === 'completed') {
    echo "All files processed successfully!\n";
    foreach ($status['files_data'] as $file) {
        echo "Download: {$file['download_link']}\n";
    }
} elseif ($status['operation_status'] === 'failed') {
    echo "Operation failed\n";
    foreach ($status['files_data'] as $file) {
        if (isset($file['error_message'])) {
            echo "Error: {$file['error_message']}\n";
        }
    }
}
```

---

## Complete Workflow Example

Here's a complete example showing the typical workflow:

```php
<?php

require 'vendor/autoload.php';

use D3\Dragdropdo;
use D3\Exceptions\D3APIError;
use D3\Exceptions\D3ValidationError;

function processFile() {
    // Initialize client
    $client = new Dragdropdo([
        'api_key' => getenv('D3_API_KEY'),
        'base_url' => 'https://api.d3.com',
    ]);

    try {
        // Step 1: Upload file
        echo "Uploading file...\n";
        $uploadResult = $client->uploadFile([
            'file' => './document.pdf',
            'file_name' => 'document.pdf',
            'on_progress' => function($progress) {
                echo "Upload progress: {$progress['percentage']}%\n";
            },
        ]);
        echo "Upload complete. File key: {$uploadResult['file_key']}\n";

        // Step 2: Check if operation is supported
        echo "Checking supported operations...\n";
        $supported = $client->checkSupportedOperation([
            'ext' => 'pdf',
            'action' => 'convert',
            'parameters' => ['convert_to' => 'png'],
        ]);

        if (!$supported['supported']) {
            throw new \Exception("Convert to PNG is not supported for PDF");
        }

        // Step 3: Create operation
        echo "Creating convert operation...\n";
        $operation = $client->convert(
            [$uploadResult['file_key']],
            'png',
            ['userId' => 'user-123', 'source' => 'api']
        );
        echo "Operation created. Task ID: {$operation['main_task_id']}\n";

        // Step 4: Poll for completion
        echo "Waiting for operation to complete...\n";
        $status = $client->pollStatus([
            'main_task_id' => $operation['main_task_id'],
            'interval' => 2000,
            'on_update' => function($status) {
                echo "Status: {$status['operation_status']}\n";
            },
        ]);

        // Step 5: Handle result
        if ($status['operation_status'] === 'completed') {
            echo "Operation completed successfully!\n";
            foreach ($status['files_data'] as $index => $file) {
                $num = $index + 1;
                echo "File {$num}:\n";
                echo "  Status: {$file['status']}\n";
                echo "  Download: {$file['download_link']}\n";
            }
        } else {
            echo "Operation failed\n";
            foreach ($status['files_data'] as $file) {
                if (isset($file['error_message'])) {
                    echo "Error: {$file['error_message']}\n";
                }
            }
        }
    } catch (D3APIError $e) {
        echo "API Error ({$e->getStatusCode()}): {$e->getMessage()}\n";
    } catch (D3ValidationError $e) {
        echo "Validation Error: {$e->getMessage()}\n";
    } catch (\Exception $e) {
        echo "Error: {$e->getMessage()}\n";
    }
}

processFile();
```

---

## Error Handling

The client provides several error types for better error handling:

```php
use D3\Exceptions\D3ClientError;
use D3\Exceptions\D3APIError;
use D3\Exceptions\D3ValidationError;
use D3\Exceptions\D3UploadError;
use D3\Exceptions\D3TimeoutError;

try {
    $client->uploadFile([...]);
} catch (D3APIError $e) {
    // API returned an error
    echo "API Error ({$e->getStatusCode()}): {$e->getMessage()}\n";
    echo "Error code: {$e->getErrorCode()}\n";
    echo "Details: " . print_r($e->getDetails(), true) . "\n";
} catch (D3ValidationError $e) {
    // Validation error (missing required fields, etc.)
    echo "Validation Error: {$e->getMessage()}\n";
} catch (D3UploadError $e) {
    // Upload-specific error
    echo "Upload Error: {$e->getMessage()}\n";
} catch (D3TimeoutError $e) {
    // Timeout error (from polling)
    echo "Timeout: {$e->getMessage()}\n";
} catch (\Exception $e) {
    // Other errors
    echo "Error: {$e->getMessage()}\n";
}
```

---

## Requirements

- PHP 7.4 or higher
- Composer

---

## License

ISC

---

## Support

For API documentation and support, visit [D3 Developer Portal](https://developer.d3.com).
