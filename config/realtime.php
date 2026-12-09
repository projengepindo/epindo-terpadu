<?php

use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\LineChecksheetEntry;
use App\Models\LoadingItem;
use App\Models\LoadingShift;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use App\Models\MasterLineMetric;
use App\Models\OpacCostDown;
use App\Models\OpacFiveSAudit;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Models\OpacSafetyRecord;
use App\Models\OpacSuggestion;
use App\Models\OperatorEntry;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\ProductionLine;
use App\Models\ProductionTrial;
use App\Models\RepairOrder;
use App\Models\RepairOrderJob;
use App\Models\RepairOrderReschedule;
use App\Models\RepairOrderSparepart;
use App\Models\RepairOrderWorker;
use App\Models\SalesTargetMonthly;
use App\Models\SuratJalan;
use App\Models\SuratPermintaanPerbaikan;

return [

    /*
    |--------------------------------------------------------------------------
    | Broadcast Perubahan Data (Real-Time)
    |--------------------------------------------------------------------------
    |
    | Setiap kali model di bawah ini dibuat, diubah, atau dihapus, aplikasi
    | langsung mengirim event WebSocket ke semua klien. Tidak perlu menunggu
    | jadwal sinkronisasi 15 menit.
    |
    */

    'enabled' => env('REALTIME_BROADCAST_ENABLED', true),

    'connection' => env('REALTIME_BROADCAST_CONNECTION', 'reverb'),

    'channel' => 'erp.sync',

    'event' => 'erp.data-changed',

    /*
    |--------------------------------------------------------------------------
    | Model yang Dipantau
    |--------------------------------------------------------------------------
    |
    | Format: Model::class => ['label' => 'Nama tampilan', 'title' => 'atribut'].
    | "title" boleh berupa atribut biasa atau relasi bertitik (mis. kpi.name).
    |
    */

    'models' => [

        // Organisasi & master KPI
        Department::class => ['label' => 'Departemen', 'title' => 'name'],
        Division::class => ['label' => 'Divisi', 'title' => 'name'],
        Kpi::class => ['label' => 'KPI', 'title' => 'name'],
        KpiPeriod::class => ['label' => 'Periode KPI', 'title' => 'label'],
        KpiTarget::class => ['label' => 'Target KPI', 'title' => 'kpi.name'],
        KpiActual::class => ['label' => 'Realisasi KPI', 'title' => 'kpi.name'],
        ProductionLine::class => ['label' => 'Line Produksi', 'title' => 'name'],
        MasterLineMetric::class => ['label' => 'Metrik Line', 'title' => 'line'],
        SalesTargetMonthly::class => ['label' => 'Target Penjualan', 'title' => 'department.name'],

        // ERP: part, pengiriman, retur, trial
        Part::class => ['label' => 'Part', 'title' => 'name'],
        SuratJalan::class => ['label' => 'Surat Jalan', 'title' => 'number'],
        PartReturn::class => ['label' => 'Retur Part', 'title' => 'barcode'],
        ProductionTrial::class => ['label' => 'Trial Produksi', 'title' => 'number'],

        // Surat Permintaan Perbaikan (SPP)
        RepairOrder::class => ['label' => 'Surat Permintaan Perbaikan', 'title' => 'nomor'],
        SuratPermintaanPerbaikan::class => ['label' => 'Surat Permintaan Perbaikan', 'title' => 'nomor'],
        RepairOrderJob::class => ['label' => 'Pekerjaan Perbaikan', 'title' => 'jenis_pekerjaan'],
        RepairOrderReschedule::class => ['label' => 'Reschedule Perbaikan', 'title' => 'category'],
        RepairOrderSparepart::class => ['label' => 'Sparepart Perbaikan', 'title' => 'nama_sparepart'],
        RepairOrderWorker::class => ['label' => 'Pekerja Perbaikan', 'title' => 'nama'],

        // OPAC
        OpacPlan::class => ['label' => 'Rencana OPAC', 'title' => 'period_label'],
        OpacItem::class => ['label' => 'Item OPAC', 'title' => 'theme'],
        OpacCostDown::class => ['label' => 'Cost Down OPAC', 'title' => 'title'],
        OpacFiveSAudit::class => ['label' => 'Audit 5S OPAC', 'title' => 'line'],
        OpacSafetyRecord::class => ['label' => 'Catatan Keselamatan OPAC', 'title' => 'line'],
        OpacSuggestion::class => ['label' => 'Saran OPAC', 'title' => 'title'],

        // Preventive Maintenance
        MaintenanceMachine::class => ['label' => 'Mesin PM', 'title' => 'name'],
        MaintenancePmPlan::class => ['label' => 'Rencana PM', 'title' => 'name'],
        MaintenancePmExecution::class => ['label' => 'Eksekusi PM', 'title' => 'line_code'],

        // Operasional line
        LoadingShift::class => ['label' => 'Shift Loading', 'title' => 'line'],
        LoadingItem::class => ['label' => 'Item Loading', 'title' => 'nama_part'],
        LineChecksheetEntry::class => ['label' => 'Checksheet Line', 'title' => 'parameter_name'],
    ],

];
