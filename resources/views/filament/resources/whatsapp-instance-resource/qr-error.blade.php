<div class="p-6 text-center">
    <div class="mb-4">
        <svg class="mx-auto h-12 w-12 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
        <h3 class="text-lg font-semibold text-gray-900 mt-2">Error al Obtener Código QR</h3>
    </div>
    
    <div class="bg-red-50 border border-red-200 rounded-lg p-4 text-left">
        <p class="text-red-800 text-sm">
            {{ $error }}
        </p>
    </div>
    
    <div class="mt-4 text-sm text-gray-500">
        <p>Verifique que:</p>
        <ul class="list-disc list-inside mt-2">
            <li>La instancia exista en Evolution API</li>
            <li>La API key sea correcta</li>
            <li>La URL de Evolution API sea accesible</li>
        </ul>
    </div>
</div>
