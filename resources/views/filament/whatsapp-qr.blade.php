<div class="p-6">
    <div class="text-center">
        <h3 class="text-lg font-semibold mb-4">Código QR para {{ $instanceName }}</h3>
        
        @if($qrCode)
            <div class="bg-white p-4 rounded-lg inline-block mb-4">
                <img src="{{ $qrCode }}" alt="QR Code" class="w-64 h-64 mx-auto" />
            </div>
            <p class="text-sm text-gray-600 mb-2">Escanea este código QR con WhatsApp para conectar</p>
        @endif

        @if($pairingCode)
            <div class="mt-4 p-4 bg-blue-50 rounded-lg">
                <p class="text-sm font-medium text-blue-900 mb-1">Código de Emparejamiento:</p>
                <p class="text-2xl font-mono font-bold text-blue-700">{{ $pairingCode }}</p>
                <p class="text-xs text-blue-600 mt-2">Abre WhatsApp > Dispositivos vinculados > Vincular con número de teléfono</p>
            </div>
        @endif

        <div class="mt-4 text-xs text-gray-500">
            <p>El código QR expirará después de unos minutos. Si expira, regenera el QR.</p>
        </div>
    </div>
</div>
