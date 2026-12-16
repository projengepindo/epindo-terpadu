<?php

namespace App\Http\Controllers\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use App\Http\Controllers\Controller;

class ErpToggleController extends Controller
{
    public function toggleSyncOnDashboard(Request $request)
    {
        // Toggle the sync_on_dashboard config
        $current = config('erp.sync_on_dashboard', false);
        $newValue = ! $current;

        // Update config in memory
        Config::set('erp.sync_on_dashboard', $newValue);

        // Also update the .env for persistence (optional - will persist until restart)
        // Note: For production, consider storing in database or config file
        $envPath = base_path('.env');
        if (file_exists($envPath)) {
            $envContent = file_get_contents($envPath);
            // Update ERP_ENABLED and ERP_SYNC_ON_DASHBOARD if present
            $envContent = preg_replace('/^ERP_ENABLED=.*/mi', 'ERP_ENABLED='.($newValue ? 'true' : 'false'), $envContent);
            $envContent = preg_replace('/^ERP_SYNC_ON_DASHBOARD=.*/mi', 'ERP_SYNC_ON_DASHBOARD='.($newValue ? 'true' : 'false'), $envContent);
            // Add if not present
            if (! preg_match('/^ERP_SYNC_ON_DASHBOARD=/mi', $envContent)) {
                $envContent .= "\nERP_SYNC_ON_DASHBOARD=".($newValue ? 'true' : 'false')."\n";
            }
            file_put_contents($envPath, $envContent);
        }

        return response()->json([
            'ok' => true,
            'erp_sync_on_dashboard' => $newValue,
            'message' => 'ERP sync on dashboard '.($newValue ? 'diaktifkan' : 'dinonaktifkan'),
        ]);
    }

    public function status()
    {
        return response()->json([
            'ok' => true,
            'erp_enabled' => config('erp.enabled', false),
            'erp_sync_on_dashboard' => config('erp.sync_on_dashboard', false),
        ]);
    }
}
