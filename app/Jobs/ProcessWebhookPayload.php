<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Models\Message;
use App\Models\WhatsAppInstance;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProcessWebhookPayload implements ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The maximum number of seconds the job can run.
     */
    public int $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        private readonly string $instanceId,
        private readonly array $payload,
        private readonly string $eventType
    ) {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $instance = WhatsAppInstance::find($this->instanceId);

            if (!$instance) {
                Log::warning('WhatsApp instance not found for webhook processing', [
                    'instance_id' => $this->instanceId,
                    'event_type' => $this->eventType,
                ]);
                return;
            }

            Log::info('Processing webhook payload', [
                'instance_id' => $this->instanceId,
                'instance_name' => $instance->instance_name,
                'event_type' => $this->eventType,
            ]);

            // Process the webhook based on event type
            match ($this->eventType) {
                'messages.upsert' => $this->handleMessageUpsert($instance, $this->payload),
                'messages.update' => $this->handleMessageUpdate($instance, $this->payload),
                'connection.update' => $this->handleConnectionUpdate($instance, $this->payload),
                'status.instance' => $this->handleInstanceStatus($instance, $this->payload),
                default => $this->handleUnknownEvent($instance, $this->payload),
            };

        } catch (\Exception $e) {
            Log::error('Error processing webhook payload', [
                'instance_id' => $this->instanceId,
                'event_type' => $this->eventType,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            // Release the job to try again if it's a retryable error
            if ($this->attempts() < $this->tries) {
                $this->release(60);
            }
        }
    }

    /**
     * Handle message upsert event (new or updated message)
     */
    private function handleMessageUpsert(WhatsAppInstance $instance, array $payload): void
    {
        $data = $payload['data'] ?? [];

        Log::info('Processing message upsert', [
            'instance_id' => $instance->id,
            'message_id' => $data['key']['id'] ?? null,
            'from' => $data['key']['remoteJid'] ?? null,
        ]);

        $messageId = $data['key']['id'] ?? null;
        $from = $data['key']['remoteJid'] ?? null;
        $to = $data['key']['fromMe'] ?? false ? $instance->instance_name : $from;
        $content = $data['message']['extendedTextMessage']['text'] ?? $data['message']['conversation'] ?? $data['message']['caption'] ?? '';
        $timestamp = $data['messageTimestamp'] ?? time();

        if (!$messageId || !$from) {
            Log::warning('Missing required fields for message upsert', [
                'instance_id' => $instance->id,
                'data' => $data,
            ]);
            return;
        }

        // Check if message already exists
        $existingMessage = Message::where('message_id', $messageId)->first();

        if ($existingMessage) {
            Log::info('Message already exists, skipping upsert', [
                'message_id' => $messageId,
            ]);
            return;
        }

        // Create new message
        Message::create([
            'tenant_id' => $instance->tenant_id,
            'whatsapp_instance_id' => $instance->id,
            'message_id' => $messageId,
            'from' => $from,
            'to' => $to,
            'content' => $content,
            'status' => MessageStatus::Sent,
            'timestamp' => $timestamp,
            'metadata' => $data,
        ]);

        Log::info('Message created successfully', [
            'message_id' => $messageId,
            'instance_id' => $instance->id,
            'tenant_id' => $instance->tenant_id,
        ]);
    }

    /**
     * Handle message update event (status changes)
     */
    private function handleMessageUpdate(WhatsAppInstance $instance, array $payload): void
    {
        $data = $payload['data'] ?? [];

        Log::info('Processing message update', [
            'instance_id' => $instance->id,
            'message_id' => $data['key']['id'] ?? null,
            'status' => $data['status'] ?? null,
        ]);

        $messageId = $data['key']['id'] ?? null;
        $status = $data['status'] ?? null;

        if (!$messageId || !$status) {
            Log::warning('Missing required fields for message update', [
                'instance_id' => $instance->id,
                'data' => $data,
            ]);
            return;
        }

        // Find message by external WhatsApp ID
        $message = Message::where('message_id', $messageId)->first();

        if (!$message) {
            Log::warning('Message not found for update', [
                'message_id' => $messageId,
                'instance_id' => $instance->id,
            ]);
            return;
        }

        // Map Evolution API status to MessageStatus enum
        $messageStatus = match ($status) {
            'PENDING' => MessageStatus::Pending,
            'SERVER_ACK' => MessageStatus::Sent,
            'DELIVERY_ACK' => MessageStatus::Delivered,
            'READ' => MessageStatus::Read,
            'ERROR' => MessageStatus::Failed,
            default => $message->status,
        };

        // Update message status if changed
        if ($messageStatus !== $message->status) {
            $message->status = $messageStatus;
            $message->metadata = array_merge($message->metadata ?? [], $data);
            $message->save();

            Log::info('Message status updated successfully', [
                'message_id' => $messageId,
                'old_status' => $message->status->value,
                'new_status' => $messageStatus->value,
            ]);
        } else {
            Log::info('Message status unchanged, skipping update', [
                'message_id' => $messageId,
                'status' => $status,
            ]);
        }
    }

    /**
     * Handle connection update event
     */
    private function handleConnectionUpdate(WhatsAppInstance $instance, array $payload): void
    {
        $data = $payload['data'] ?? [];
        $state = $data['state'] ?? null;

        Log::info('Processing connection update', [
            'instance_id' => $instance->id,
            'state' => $state,
        ]);

        match ($state) {
            'open' => $instance->markAsActive(),
            'close' => $instance->markAsDisconnected(),
            default => Log::info('Unknown connection state', ['state' => $state]),
        };
    }

    /**
     * Handle instance status event
     */
    private function handleInstanceStatus(WhatsAppInstance $instance, array $payload): void
    {
        $data = $payload['data'] ?? [];
        $status = $data['status'] ?? null;

        Log::info('Processing instance status', [
            'instance_id' => $instance->id,
            'status' => $status,
        ]);

        // TODO: Handle specific instance status changes
    }

    /**
     * Handle unknown event types
     */
    private function handleUnknownEvent(WhatsAppInstance $instance, array $payload): void
    {
        Log::info('Received unknown webhook event', [
            'instance_id' => $instance->id,
            'event_type' => $this->eventType,
            'payload' => $payload,
        ]);
    }
}
