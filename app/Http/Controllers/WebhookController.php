<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookPayload;
use App\Models\WhatsAppInstance;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WebhookController extends Controller
{
    /**
     * Handle incoming webhook from Evolution API
     */
    public function handle(Request $request, string $instanceName): JsonResponse
    {
        try {
            // Validate the request
            $this->validateWebhookRequest($request);

            // Find the WhatsApp instance
            $instance = $this->findAndValidateInstance($instanceName, $request->header('apikey'));

            if (!$instance) {
                Log::warning('Webhook received for invalid instance', [
                    'instance_name' => $instanceName,
                    'ip' => $request->ip(),
                ]);
                return response()->json(['error' => 'Invalid instance or credentials'], 401);
            }

            // Get the event type from the payload
            $eventType = $this->getEventType($request->input('event'));

            // Dispatch the payload to queue for async processing
            ProcessWebhookPayload::dispatch(
                $instance->id,
                $request->all(),
                $eventType
            );

            Log::info('Webhook payload dispatched to queue', [
                'instance_id' => $instance->id,
                'instance_name' => $instanceName,
                'event_type' => $eventType,
            ]);

            return response()->json(['message' => 'Webhook received'], 200);

        } catch (ValidationException $e) {
            Log::error('Webhook validation failed', [
                'errors' => $e->errors(),
                'instance_name' => $instanceName,
            ]);
            return response()->json(['error' => 'Validation failed'], 422);
        } catch (\Exception $e) {
            Log::error('Webhook processing error', [
                'error' => $e->getMessage(),
                'instance_name' => $instanceName,
            ]);
            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /**
     * Validate webhook request structure
     */
    private function validateWebhookRequest(Request $request): void
    {
        Validator::make($request->all(), [
            'event' => 'required|string',
            'data' => 'required|array',
        ])->validate();
    }

    /**
     * Find and validate the WhatsApp instance
     */
    private function findAndValidateInstance(string $instanceName, ?string $apikey): ?WhatsAppInstance
    {
        if (!$apikey) {
            return null;
        }

        $instance = WhatsAppInstance::where('instance_name', $instanceName)->first();

        if (!$instance) {
            return null;
        }

        // Validate apikey
        if ($instance->apikey !== $apikey) {
            return null;
        }

        return $instance;
    }

    /**
     * Extract event type from webhook payload
     */
    private function getEventType(?string $event): string
    {
        return $event ?? 'unknown';
    }

    /**
     * Health check endpoint for Evolution API webhook configuration
     */
    public function health(): JsonResponse
    {
        return response()->json(['status' => 'ok', 'timestamp' => now()->toIso8601String()]);
    }
}
