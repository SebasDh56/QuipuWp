<?php

declare(strict_types=1);

namespace App\Services;

use chillerlan\QRCode\QRCode;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EvolutionApiService
{
    private PendingRequest $client;

    public function __construct()
    {
        $this->client = Http::acceptJson();
    }

    public function globalApiKey(): string
    {
        return (string) env('EVOLUTION_API_KEY', '');
    }

    private function apiKeyDiagnostics(string $apikey): array
    {
        $length = strlen($apikey);

        return [
            'api_key_length' => $length,
            'api_key_first_3' => substr($apikey, 0, min(3, $length)),
            'api_key_last_3' => $length >= 3 ? substr($apikey, -3) : $apikey,
        ];
    }

    /**
     * Create a new WhatsApp instance in Evolution API
     */
    public function createInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        $endpoint = "{$baseUrl}/instance/create";
        $payload = $this->createInstancePayload($instanceName, true);

        $response = $this->client
            ->withHeaders([
                'apikey' => $apikey,
                'Content-Type' => 'application/json',
            ])
            ->post($endpoint, $payload);

        $this->logEvolutionAttempt('Evolution createInstance diagnostic', $endpoint, $instanceName, $response, $apikey);

        if ($response->status() !== 400) {
            return $response;
        }

        Log::warning('Evolution createInstance webhook payload rejected, retrying minimal payload', [
            'endpoint' => $endpoint,
            'instanceName' => $instanceName,
            'status' => $response->status(),
            'message' => $this->sanitizedResponseMessage($response),
        ]);

        $fallbackResponse = $this->client
            ->withHeaders([
                'apikey' => $apikey,
                'Content-Type' => 'application/json',
            ])
            ->post($endpoint, $this->createInstancePayload($instanceName, false));

        $this->logEvolutionAttempt('Evolution createInstance fallback diagnostic', $endpoint, $instanceName, $fallbackResponse, $apikey);

        return $fallbackResponse;
    }

    public function createInstancePayload(string $instanceName, bool $withWebhook = true): array
    {
        $payload = [
            'instanceName' => $instanceName,
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
        ];

        if ($withWebhook) {
            $payload['webhook'] = [
                'url' => $this->webhookUrl($instanceName),
                'byEvents' => true,
                'events' => [
                    'connection.update',
                    'qr',
                    'messages.upsert',
                    'message.update',
                ],
            ];
        }

        return $payload;
    }

    private function webhookUrl(string $instanceName): string
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $parts = parse_url($appUrl);

        if (($parts['host'] ?? null) === '127.0.0.1' || ($parts['host'] ?? null) === 'localhost') {
            $scheme = $parts['scheme'] ?? 'http';
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';

            return "{$scheme}://host.docker.internal{$port}/api/webhook/{$instanceName}";
        }

        return "{$appUrl}/api/webhook/{$instanceName}";
    }

    private function logEvolutionAttempt(string $event, string $endpoint, string $instanceName, Response $response, string $apikey): void
    {
        Log::info($event, array_merge([
            'endpoint' => $endpoint,
            'instanceName' => $instanceName,
            'status' => $response->status(),
            'message' => $response->successful() ? null : $this->sanitizedResponseMessage($response),
        ], $this->apiKeyDiagnostics($apikey)));
    }

    public function sanitizedResponseMessage(Response $response): string
    {
        $data = $response->json();
        $message = is_array($data) ? ($data['response']['message'] ?? $data['message'] ?? $data['error'] ?? null) : null;

        if (is_array($message)) {
            $message = implode('; ', array_map('strval', $message));
        }

        if (is_string($message) && $message !== '') {
            return $message;
        }

        return 'HTTP status ' . $response->status();
    }

    /**
     * Delete a WhatsApp instance from Evolution API
     */
    public function deleteInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        $endpoint = "{$baseUrl}/instance/delete/{$instanceName}";
        $response = $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->delete($endpoint);

        $this->logEvolutionAttempt('Evolution deleteInstance diagnostic', $endpoint, $instanceName, $response, $apikey);

        return $response;
    }

    public function recreateInstance(string $baseUrl, string $apikey, string $instanceName): array
    {
        $deleteResponse = $this->deleteInstance($baseUrl, $apikey, $instanceName);

        if (!$deleteResponse->successful() && $deleteResponse->status() !== 404) {
            return [
                'status' => 'delete_failed',
                'message' => $this->sanitizedResponseMessage($deleteResponse),
                'deleteResponse' => $deleteResponse,
                'createResponse' => null,
                'qrResponse' => null,
                'qr' => ['qrCode' => null, 'pairingCode' => null],
            ];
        }

        $createResponse = $this->createInstance($baseUrl, $apikey, $instanceName);

        if (!$createResponse->successful()) {
            return [
                'status' => 'create_failed',
                'message' => $this->sanitizedResponseMessage($createResponse),
                'deleteResponse' => $deleteResponse,
                'createResponse' => $createResponse,
                'qrResponse' => null,
                'qr' => ['qrCode' => null, 'pairingCode' => null],
            ];
        }

        $qrResponse = $this->getQRCode($baseUrl, $apikey, $instanceName);

        if (!$qrResponse) {
            return [
                'status' => 'connect_failed',
                'message' => 'No response from Evolution API while requesting QR.',
                'deleteResponse' => $deleteResponse,
                'createResponse' => $createResponse,
                'qrResponse' => null,
                'qr' => ['qrCode' => null, 'pairingCode' => null],
            ];
        }

        if (!$qrResponse->successful()) {
            return [
                'status' => 'connect_failed',
                'message' => $this->sanitizedResponseMessage($qrResponse),
                'deleteResponse' => $deleteResponse,
                'createResponse' => $createResponse,
                'qrResponse' => $qrResponse,
                'qr' => ['qrCode' => null, 'pairingCode' => null],
            ];
        }

        $qr = $this->parseQrResponse(is_array($qrResponse->json()) ? $qrResponse->json() : []);

        if (!$qr['qrCode'] && !$qr['pairingCode']) {
            return [
                'status' => 'qr_empty',
                'message' => 'Evolution creó la instancia, pero no entregó QR. Intenta reiniciar o recrear nuevamente.',
                'deleteResponse' => $deleteResponse,
                'createResponse' => $createResponse,
                'qrResponse' => $qrResponse,
                'qr' => $qr,
            ];
        }

        return [
            'status' => 'success',
            'message' => 'Instance recreated and QR generated.',
            'deleteResponse' => $deleteResponse,
            'createResponse' => $createResponse,
            'qrResponse' => $qrResponse,
            'qr' => $qr,
        ];
    }

    /**
     * Get instance connection state from Evolution API
     */
    public function getConnectionState(string $baseUrl, string $apikey, string $instanceName): Response
    {
        $response = $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/instance/connectionState/{$instanceName}");

        Log::info('Evolution getConnectionState diagnostic', array_merge([
            'baseUrl' => $baseUrl,
            'instanceName' => $instanceName,
            'status' => $response->status(),
        ], $this->apiKeyDiagnostics($apikey)));

        return $response;
    }

    public function instanceExists(string $baseUrl, string $apikey, string $instanceName): bool
    {
        try {
            $response = $this->getConnectionState($baseUrl, $apikey, $instanceName);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Could not verify Evolution instance existence', [
                'instance' => $instanceName,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function ensureInstanceExists(string $baseUrl, string $apikey, string $instanceName): ?Response
    {
        try {
            $stateResponse = $this->getConnectionState($baseUrl, $apikey, $instanceName);

            if ($stateResponse->successful()) {
                return $stateResponse;
            }

            if ($stateResponse->status() !== 404) {
                Log::warning('Evolution instance existence check failed', [
                    'instance' => $instanceName,
                    'status' => $stateResponse->status(),
                ]);

                return $stateResponse;
            }

            Log::info('Evolution instance missing, recreating before QR request', [
                'instance' => $instanceName,
            ]);

            $createResponse = $this->createInstance($baseUrl, $apikey, $instanceName);

            Log::info('Evolution instance recreation attempted', [
                'instance' => $instanceName,
                'status' => $createResponse->status(),
            ]);

            return $createResponse;
        } catch (\Throwable $e) {
            Log::error('Could not ensure Evolution instance exists', [
                'instance' => $instanceName,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Connect/WhatsApp instance
     */
    public function connectInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/instance/connect/{$instanceName}");
    }

    /**
     * Logout from WhatsApp instance
     */
    public function logoutInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/instance/logout/{$instanceName}");
    }

    /**
     * Send text message
     */
    public function sendTextMessage(
        string $baseUrl,
        string $apikey,
        string $instanceName,
        string $number,
        string $text,
        array $options = []
    ): Response {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->post("{$baseUrl}/message/sendText/{$instanceName}", array_merge([
                'number' => $number,
                'text' => $text,
            ], $options));
    }

    /**
     * Send media message (image, video, document, etc.)
     */
    public function sendMediaMessage(
        string $baseUrl,
        string $apikey,
        string $instanceName,
        string $number,
        string $mediaUrl,
        string $caption = '',
        string $mimeType = ''
    ): Response {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->post("{$baseUrl}/message/sendMedia/{$instanceName}", [
                'number' => $number,
                'mediatype' => $this->detectMediaType($mimeType),
                'media' => $mediaUrl,
                'caption' => $caption,
            ]);
    }

    /**
     * Set webhook URL for instance
     */
    public function setWebhook(
        string $baseUrl,
        string $apikey,
        string $instanceName,
        string $webhookUrl,
        bool $byEvents = true,
        array $events = []
    ): Response {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->post("{$baseUrl}/webhook/set/{$instanceName}", [
                'url' => $webhookUrl,
                'webhook_by_events' => $byEvents,
                'events' => $events,
            ]);
    }

    /**
     * Get webhook configuration
     */
    public function getWebhook(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/webhook/find/{$instanceName}");
    }

    /**
     * Check if instance is connected
     */
    public function isConnected(string $baseUrl, string $apikey, string $instanceName): bool
    {
        $response = $this->getConnectionState($baseUrl, $apikey, $instanceName);

        if ($response->successful()) {
            $data = $response->json();
            return isset($data['instance']['state']) && $data['instance']['state'] === 'open';
        }

        return false;
    }

    /**
     * Get QR code for instance connection
     */
    public function getQRCode(string $baseUrl, string $apikey, string $instanceName): ?Response
    {
        try {
            sleep(4); // Espera importante

            $response = $this->client
                ->withHeaders(['apikey' => $apikey])
                ->get("{$baseUrl}/instance/connect/{$instanceName}");

            Log::info('QR Response', [
                'baseUrl' => $baseUrl,
                'instanceName' => $instanceName,
                'status' => $response->status(),
                ...$this->apiKeyDiagnostics($apikey),
            ]);

            return $response;
        } catch (\Exception $e) {
            Log::error('Exception getting QR', [
                'instance' => $instanceName,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    public function getQRCodeEnsuringInstance(string $baseUrl, string $apikey, string $instanceName): ?Response
    {
        $ensureResponse = $this->ensureInstanceExists($baseUrl, $apikey, $instanceName);

        if (!$ensureResponse || (!$ensureResponse->successful() && $ensureResponse->status() !== 409)) {
            return $ensureResponse;
        }

        return $this->getQRCode($baseUrl, $apikey, $instanceName);
    }

    /**
     * Normalize Evolution API v2 QR responses into an image src usable by Filament.
     *
     * @return array{qrCode: string|null, pairingCode: string|null}
     */
    public function parseQrResponse(array $data): array
    {
        $pairingCode = $data['pairingCode'] ?? null;
        $image = $data['qrcode'] ?? $data['base64'] ?? null;

        if (is_string($image) && $image !== '') {
            return [
                'qrCode' => $this->normalizeQrImageSource($image),
                'pairingCode' => is_string($pairingCode) ? $pairingCode : null,
            ];
        }

        $code = $data['code'] ?? null;

        return [
            'qrCode' => is_string($code) && $code !== '' ? (new QRCode)->render($code) : null,
            'pairingCode' => is_string($pairingCode) ? $pairingCode : null,
        ];
    }

    private function normalizeQrImageSource(string $value): string
    {
        if (str_starts_with($value, 'data:image/') || str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return 'data:image/png;base64,' . $value;
    }

    /**
     * Disconnect instance
     */
    public function disconnectInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/instance/logout/{$instanceName}");
    }

    /**
     * Restart instance
     */
    public function restartInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        $response = $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->post("{$baseUrl}/instance/restart/{$instanceName}");

        Log::info('Evolution restartInstance diagnostic', array_merge([
            'baseUrl' => $baseUrl,
            'instanceName' => $instanceName,
            'status' => $response->status(),
        ], $this->apiKeyDiagnostics($apikey)));

        return $response;
    }

    /**
     * Get instance profile information
     */
    public function getProfile(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/instance/profile/{$instanceName}");
    }

    /**
     * Detect media type from mime type
     */
    private function detectMediaType(string $mimeType): string
    {
        return match (true) {
            str_contains($mimeType, 'image') => 'image',
            str_contains($mimeType, 'video') => 'video',
            str_contains($mimeType, 'audio') => 'audio',
            str_contains($mimeType, 'pdf') => 'document',
            default => 'document',
        };
    }

    /**
     * Log API errors
     */
    public function logError(Response $response, string $context): void
    {
        Log::error('Evolution API Error', [
            'context' => $context,
            'status' => $response->status(),
        ]);
    }
    /**
     * Obtener Pairing Code (más confiable en WSL2)
     */
    public function getPairingCode(string $baseUrl, string $apikey, string $instanceName, string $phoneNumber): ?string
    {
        try {
            $response = $this->client
                ->withHeaders(['apikey' => $apikey])
                ->get("{$baseUrl}/instance/connect/{$instanceName}", [
                    'number' => $phoneNumber,
                ]);

            Log::info('Pairing Code Response', [
                'instance' => $instanceName,
                'phone' => $phoneNumber,
                'status' => $response->status(),
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['pairingCode'] ?? null;
            }

            return null;
        } catch (\Exception $e) {
            Log::error('Pairing Code Error', [
                'instance' => $instanceName,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }
}
