<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\WhatsAppInstanceStatus;
use App\Models\WhatsAppInstance;
use App\Repositories\WhatsAppInstanceRepository;
use App\Services\EvolutionApiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CheckWhatsAppInstanceStatus implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly WhatsAppInstance $instance
    ) {}

    public function handle(
        EvolutionApiService $evolutionApiService,
        WhatsAppInstanceRepository $repository
    ): void {
        try {
            $response = $evolutionApiService->getConnectionState(
                $this->instance->evolution_api_url,
                $this->instance->apikey,
                $this->instance->instance_name
            );

            if (!$response->successful()) {
                Log::warning('Failed to get connection state from Evolution API', [
                    'instance_id' => $this->instance->id,
                    'instance_name' => $this->instance->instance_name,
                    'status_code' => $response->status(),
                ]);
                return;
            }

            $data = $response->json();
            $evolutionState = $data['instance']['state'] ?? null;

            Log::info('WhatsApp instance connection state checked', [
                'instance_id' => $this->instance->id,
                'instance_name' => $this->instance->instance_name,
                'evolution_state' => $evolutionState,
                'current_status' => $this->instance->status->value,
            ]);

            // Map Evolution API states to WhatsAppInstanceStatus
            $newStatus = match ($evolutionState) {
                'open' => WhatsAppInstanceStatus::Active,
                'close' => WhatsAppInstanceStatus::Disconnected,
                'connecting' => WhatsAppInstanceStatus::Connecting,
                default => $this->instance->status,
            };

            // Only update if status changed
            if ($newStatus !== $this->instance->status) {
                $repository->updateStatus($this->instance, $newStatus);

                Log::info('WhatsApp instance status updated', [
                    'instance_id' => $this->instance->id,
                    'instance_name' => $this->instance->instance_name,
                    'old_status' => $this->instance->status->value,
                    'new_status' => $newStatus->value,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Error checking WhatsApp instance status', [
                'instance_id' => $this->instance->id,
                'instance_name' => $this->instance->instance_name,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
