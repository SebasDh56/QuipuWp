<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\WhatsAppInstanceResource\Pages;

use App\Filament\App\Resources\WhatsAppInstanceResource;
use App\Models\WhatsAppInstance;
use App\Repositories\WhatsAppInstanceRepository;
use App\Services\EvolutionApiService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CreateWhatsAppInstance extends CreateRecord
{
    protected static string $resource = WhatsAppInstanceResource::class;

   protected function handleRecordCreation(array $data): WhatsAppInstance
{
    $user = Auth::user();
    $tenant = $user?->tenant;

    if (!$tenant && !$user?->is_admin) {
        throw new \Exception('No tenant context found');
    }

    // Verificar duplicado en la BD
    $existingInstance = WhatsAppInstance::where(
        'instance_name',
        $data['instance_name']
    )->first();

    if ($existingInstance) {

        Notification::make()
            ->warning()
            ->title('La instancia ya existe')
            ->body('Ya existe una instancia con ese nombre.')
            ->send();

        throw \Illuminate\Validation\ValidationException::withMessages([
            'instance_name' => [
                'La instancia ya existe en la base de datos.'
            ]
        ]);
    }

    $baseUrl = env('EVOLUTION_API_URL', 'http://localhost:8080');
    $globalApikey = env('EVOLUTION_API_KEY', 'WpQuipux173010');

    try {

        $evolutionService = app(EvolutionApiService::class);
        $globalApikey = $evolutionService->globalApiKey();

        Log::info('Creando instancia en Evolution', [
            'instance_name' => $data['instance_name'],
            'base_url' => $baseUrl,
        ]);

        $response = $evolutionService->createInstance(
            $baseUrl,
            $globalApikey,
            $data['instance_name']
        );

        if ($response->failed()) {

            $responseData = $response->json();

            Log::error('Error al crear instancia en Evolution API', [
                'status' => $response->status(),
                'instance_name' => $data['instance_name'],
            ]);

            $errorMessage = "Error al crear instancia (Status {$response->status()})";

            // Evolution v2
            if (isset($responseData['response']['message'])) {

                $message = $responseData['response']['message'];

                if (is_array($message)) {
                    $errorMessage .= ': ' . implode(', ', $message);
                } else {
                    $errorMessage .= ': ' . $message;
                }
            }

            // Campo error
            if (isset($responseData['error'])) {
                $errorMessage .= ' - ' . $responseData['error'];
            }

            Notification::make()
                ->danger()
                ->title('Error Evolution API')
                ->body($errorMessage)
                ->send();

            throw new \Exception($errorMessage);
        }

        $evolutionResponse = $response->json();

        Log::info('Instancia creada en Evolution API', [
            'instance_name' => $data['instance_name'],
            'status' => $response->status(),
        ]);

    } catch (ConnectionException $e) {

        Log::error('No se pudo conectar con Evolution API', [
            'message' => $e->getMessage()
        ]);

        Notification::make()
            ->danger()
            ->title('Evolution API no disponible')
            ->body('No se pudo conectar con Evolution API.')
            ->send();

        throw new \Exception('Evolution API no disponible.');
    }

    return DB::transaction(function () use (
        $tenant,
        $data,
        $baseUrl,
        $evolutionResponse
    ) {

        $repository = app(WhatsAppInstanceRepository::class);

        // Evolution v2 devuelve hash como string
        $clientInstanceToken =
            $evolutionResponse['instance']['token']
            ?? $evolutionResponse['hash']
            ?? null;

        if (!$clientInstanceToken) {

            Log::warning(
                'Evolution API no devolvió token de instancia',
                [
                    'instance_name' => $data['instance_name'],
                ]
            );

            $clientInstanceToken = bin2hex(random_bytes(16));
        }

        return $repository->create([
            'tenant_id' => $tenant?->id,
            'instance_name' => $data['instance_name'],
            'apikey' => $clientInstanceToken,
            'evolution_api_url' => $baseUrl,
            'status' => \App\Enums\WhatsAppInstanceStatus::Connecting,
            'metadata' => [
                'evolution_response' => $evolutionResponse,
            ],
        ]);
    });
}
}
