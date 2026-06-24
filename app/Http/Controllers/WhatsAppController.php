<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\WhatsAppInstanceStatus;
use App\Repositories\WhatsAppInstanceRepository;
use App\Services\EvolutionApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class WhatsAppController extends Controller
{
    public function __construct(
        private readonly WhatsAppInstanceRepository $repository,
        private readonly EvolutionApiService $evolutionApiService
    ) {}

    /**
     * List all WhatsApp instances for the authenticated tenant
     */
    public function index(Request $request): JsonResponse
    {
        $tenant = $request->user()->tenant;
        
        $instances = $this->repository->getByTenant($tenant);

        return response()->json([
            'data' => $instances->map(function ($instance) {
                return [
                    'id' => $instance->id,
                    'instance_name' => $instance->instance_name,
                    'evolution_api_url' => $instance->evolution_api_url,
                    'status' => $instance->status->value,
                    'created_at' => $instance->created_at,
                    'updated_at' => $instance->updated_at,
                ];
            }),
        ]);
    }

    /**
     * Create a new WhatsApp instance
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'instance_name' => 'required|string|max:255',
                'apikey' => 'required|string|max:255',
                'evolution_api_url' => 'required|url',
            ]);

            $tenant = $request->user()->tenant;

            // Check if instance name already exists for this tenant
            if ($this->repository->instanceNameExistsForTenant($validated['instance_name'], $tenant)) {
                return response()->json([
                    'error' => 'Instance name already exists for this tenant',
                ], 409);
            }

            // Create instance in Evolution API
            $evolutionResponse = $this->evolutionApiService->createInstance(
                $validated['evolution_api_url'],
                $validated['apikey'],
                $validated['instance_name']
            );

            if (!$evolutionResponse->successful()) {
                $this->evolutionApiService->logError($evolutionResponse, 'create_instance');
                return response()->json([
                    'error' => 'Failed to create instance in Evolution API',
                    'details' => $evolutionResponse->json(),
                ], 500);
            }

            // Create instance in database
            $instance = $this->repository->create([
                'tenant_id' => $tenant->id,
                'instance_name' => $validated['instance_name'],
                'apikey' => $validated['apikey'],
                'evolution_api_url' => $validated['evolution_api_url'],
                'status' => WhatsAppInstanceStatus::Inactive,
            ]);

            Log::info('WhatsApp instance created', [
                'instance_id' => $instance->id,
                'instance_name' => $instance->instance_name,
                'tenant_id' => $tenant->id,
            ]);

            return response()->json([
                'message' => 'Instance created successfully',
                'data' => [
                    'id' => $instance->id,
                    'instance_name' => $instance->instance_name,
                    'status' => $instance->status->value,
                    'evolution_response' => $evolutionResponse->json(),
                ],
            ], 201);

        } catch (ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'details' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error('Error creating WhatsApp instance', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /**
     * Get a specific WhatsApp instance
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $tenant = $request->user()->tenant;
        $instance = $this->repository->findById($id);

        if (!$instance || $instance->tenant_id !== $tenant->id) {
            return response()->json(['error' => 'Instance not found'], 404);
        }

        // Get instance connection state from Evolution API
        $evolutionResponse = $this->evolutionApiService->getConnectionState(
            $instance->evolution_api_url,
            $instance->apikey,
            $instance->instance_name
        );

        return response()->json([
            'data' => [
                'id' => $instance->id,
                'instance_name' => $instance->instance_name,
                'evolution_api_url' => $instance->evolution_api_url,
                'status' => $instance->status->value,
                'metadata' => $instance->metadata,
                'evolution_status' => $evolutionResponse->successful() ? $evolutionResponse->json() : null,
                'created_at' => $instance->created_at,
                'updated_at' => $instance->updated_at,
            ],
        ]);
    }

    /**
     * Delete a WhatsApp instance
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $tenant = $request->user()->tenant;
        $instance = $this->repository->findById($id);

        if (!$instance || $instance->tenant_id !== $tenant->id) {
            return response()->json(['error' => 'Instance not found'], 404);
        }

        // Delete instance from Evolution API
        $evolutionResponse = $this->evolutionApiService->deleteInstance(
            $instance->evolution_api_url,
            $instance->apikey,
            $instance->instance_name
        );

        if (!$evolutionResponse->successful()) {
            $this->evolutionApiService->logError($evolutionResponse, 'delete_instance');
            Log::warning('Failed to delete instance from Evolution API', [
                'instance_id' => $instance->id,
                'instance_name' => $instance->instance_name,
            ]);
        }

        // Delete instance from database
        $this->repository->delete($instance);

        Log::info('WhatsApp instance deleted', [
            'instance_id' => $instance->id,
            'instance_name' => $instance->instance_name,
            'tenant_id' => $tenant->id,
        ]);

        return response()->json(['message' => 'Instance deleted successfully']);
    }

    /**
     * Connect a WhatsApp instance
     */
    public function connect(Request $request, string $id): JsonResponse
    {
        $tenant = $request->user()->tenant;
        $instance = $this->repository->findById($id);

        if (!$instance || $instance->tenant_id !== $tenant->id) {
            return response()->json(['error' => 'Instance not found'], 404);
        }

        $evolutionResponse = $this->evolutionApiService->connectInstance(
            $instance->evolution_api_url,
            $instance->apikey,
            $instance->instance_name
        );

        if (!$evolutionResponse->successful()) {
            $this->evolutionApiService->logError($evolutionResponse, 'connect_instance');
            return response()->json([
                'error' => 'Failed to connect instance',
                'details' => $evolutionResponse->json(),
            ], 500);
        }

        return response()->json([
            'message' => 'Instance connection initiated',
            'data' => $evolutionResponse->json(),
        ]);
    }

    /**
     * Set webhook URL for a WhatsApp instance
     */
    public function setWebhook(Request $request, string $id): JsonResponse
    {
        try {
            $validated = $request->validate([
                'webhook_url' => 'required|url',
                'events' => 'array',
            ]);

            $tenant = $request->user()->tenant;
            $instance = $this->repository->findById($id);

            if (!$instance || $instance->tenant_id !== $tenant->id) {
                return response()->json(['error' => 'Instance not found'], 404);
            }

            $evolutionResponse = $this->evolutionApiService->setWebhook(
                $instance->evolution_api_url,
                $instance->apikey,
                $instance->instance_name,
                $validated['webhook_url'],
                true,
                $validated['events'] ?? []
            );

            if (!$evolutionResponse->successful()) {
                $this->evolutionApiService->logError($evolutionResponse, 'set_webhook');
                return response()->json([
                    'error' => 'Failed to set webhook',
                    'details' => $evolutionResponse->json(),
                ], 500);
            }

            return response()->json([
                'message' => 'Webhook configured successfully',
                'data' => $evolutionResponse->json(),
            ]);

        } catch (ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'details' => $e->errors()], 422);
        }
    }

    /**
     * Get QR code for a WhatsApp instance
     */
    public function getQrCode(Request $request, string $id): JsonResponse
    {
        $tenant = $request->user()->tenant;
        $instance = $this->repository->findById($id);

        if (!$instance || $instance->tenant_id !== $tenant->id) {
            return response()->json(['error' => 'Instance not found'], 404);
        }

        $evolutionResponse = $this->evolutionApiService->getQRCodeEnsuringInstance(
            $instance->evolution_api_url,
            $this->evolutionApiService->globalApiKey(),
            $instance->instance_name
        );

        if (!$evolutionResponse) {
            return response()->json([
                'error' => 'Failed to get QR code',
                'details' => 'No response from Evolution API',
            ], 500);
        }

        if (!$evolutionResponse->successful()) {
            $this->evolutionApiService->logError($evolutionResponse, 'get_qr_code');
            return response()->json([
                'error' => 'Failed to get QR code',
                'details' => $evolutionResponse->status() === 404
                    ? 'The local record exists, but the Evolution instance is missing and could not be recreated.'
                    : 'Evolution API returned HTTP status ' . $evolutionResponse->status() . '.',
            ], 500);
        }

        return response()->json([
            'message' => 'QR code retrieved successfully',
            'data' => $evolutionResponse->json(),
        ]);
    }
}
