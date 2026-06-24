<div class="p-6 text-center">
    <div class="mb-4">
        <h3 class="text-lg font-semibold text-gray-900">Escanear Código QR</h3>
        <p class="text-sm text-gray-600 mt-2">
            Instancia: <strong>{{ $instanceName }}</strong>
        </p>
    </div>
    
    <div class="flex justify-center mb-4">
        @if($qrCode)
            <img 
                src="data:image/png;base64,{{ $qrCode }}" 
                alt="QR Code para conectar WhatsApp" 
                class="border-2 border-gray-200 rounded-lg shadow-md"
                style="max-width: 300px; height: auto;"
            />
        @else
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                <p class="text-yellow-800 text-sm">
                    No se pudo generar el código QR. La instancia puede ya estar conectada.
                </p>
            </div>
        @endif
    </div>
    
    <div class="text-sm text-gray-500">
        <p>1. Abre WhatsApp en tu teléfono</p>
        <p>2. Ve a Configuración > Dispositivos vinculados</p>
        <p>3. Toca "Vincular un dispositivo"</p>
        <p>4. Escanea este código QR</p>
    </div>
</div>
