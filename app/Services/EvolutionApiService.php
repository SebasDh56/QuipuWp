<?php

declare(strict_types=1);

namespace App\Services;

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

    /**
     * Create a new WhatsApp instance in Evolution API
     */
    public function createInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        $payload = [
            'instanceName' => $instanceName,
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
            'webhook' => [
                'url' => rtrim(config('app.url'), '/') . '/api/webhook/' . $instanceName,
                'webhook_by_events' => true,
                'events' => [
                    'connection.update',
                    'qr',
                    'messages.upsert',
                    'message.update'
                ]
            ]
        ];

        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
                'Content-Type' => 'application/json',
            ])
            ->post("{$baseUrl}/instance/create", $payload);
    }

    /**
     * Delete a WhatsApp instance from Evolution API
     */
    public function deleteInstance(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->delete("{$baseUrl}/instance/delete/{$instanceName}");
    }

    /**
     * Get instance connection state from Evolution API
     */
    public function getConnectionState(string $baseUrl, string $apikey, string $instanceName): Response
    {
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->get("{$baseUrl}/instance/connectionState/{$instanceName}");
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
                'instance' => $instanceName,
                'status' => $response->status(),
                'body' => $response->json()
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
        return $this->client
            ->withHeaders([
                'apikey' => $apikey,
            ])
            ->put("{$baseUrl}/instance/restart/{$instanceName}");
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
            'body' => $response->body(),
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
                ->post("{$baseUrl}/instance/connect/{$instanceName}", [
                    'phoneNumber' => $phoneNumber,   // Ej: 59171234567
                ]);

            Log::info('Pairing Code Response', [
                'instance' => $instanceName,
                'phone' => $phoneNumber,
                'status' => $response->status(),
                'body' => $response->json()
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
