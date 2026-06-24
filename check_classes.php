<?php
require 'vendor/autoload.php';

$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Try to render the resource table to see if it crashes
try {
    $table = \App\Filament\App\Resources\WhatsAppInstanceResource::table(
        \Filament\Tables\Table::make(new class extends \Livewire\Component {
            use \Filament\Tables\Concerns\InteractsWithTable;
            use \Filament\Schemas\Concerns\InteractsWithSchemas;
            
            public function getTableQuery()
            {
                return \App\Models\WhatsAppInstance::query();
            }
        })
    );
    echo "Table rendered OK\n";
    echo "Actions: " . count($table->getActions()) . "\n";
} catch (\Throwable $e) {
    echo "Table ERROR: " . $e->getMessage() . "\n";
    echo "Class: " . get_class($e) . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "Trace:\n" . substr($e->getTraceAsString(), 0, 2000) . "\n";
}
