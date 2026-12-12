<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\OperatorEntry;
use App\Models\OperatorEntryRevision;
use App\Models\Part;
use App\Models\ProductionLine;
use App\Models\User;
use App\Support\OperatorSections;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Data dummy form operator (Incoming s.d. Invoice) untuk tampilan awal.
 * Semua referensi memakai prefix OP-DUMMY agar mudah dibersihkan saat
 * data sesungguhnya dari ERP sudah tersedia.
 */
class OperatorEntrySeeder extends Seeder
{
    public function run(): void
    {
        // Fitur form operator belum memiliki migrasi tabel — lewati agar db:seed tidak gagal.
        if (! \Illuminate\Support\Facades\Schema::hasTable('operator_entries')
            || ! \Illuminate\Support\Facades\Schema::hasTable('operator_entry_revisions')) {
            $this->command?->warn('OperatorEntrySeeder DILEWATI: tabel operator_entries/operator_entry_revisions belum dimigrasi.');

            return;
        }

        OperatorEntryRevision::whereHas('entry', fn ($query) => $query->where('reference', 'like', 'OP-DUMMY-%'))->delete();
        OperatorEntry::where('reference', 'like', 'OP-DUMMY-%')->delete();

        $part = Part::query()->where('is_active', true)->orderBy('code')->first()
            ?? Part::firstOrCreate(
                ['code' => 'DUMMY-OP-PRT'],
                ['name' => 'Part Contoh Operator', 'dm2_per_unit' => 2.5, 'status' => 'continue', 'is_active' => true]
            );

        $line = ProductionLine::query()->where('is_active', true)->orderBy('sort_order')->first()
            ?? ProductionLine::firstOrCreate(
                ['code' => 'PZ6'],
                ['name' => 'Line PZ6', 'erp_code' => 'PZ6', 'sort_order' => 1, 'is_active' => true]
            );

        $admin = User::where('email', 'admin@kpi.test')->first() ?? User::first();
        abort_if($admin === null, 500, 'Seeder operator membutuhkan minimal satu user.');

        $dept = Department::all()->keyBy(fn (Department $department) => strtoupper($department->code));
        $staff = User::where('role', 'staff')->get()->keyBy(fn (User $user) => strtoupper((string) $user->department?->code));
        $head = User::where('role', 'department_head')->get()->keyBy(fn (User $user) => strtoupper((string) $user->department?->code));

        $lineCode = $line->code;
        $partCode = $part->code;
        $today = now()->startOfDay();

        $entries = [
            'incoming' => [
                'offset' => 9,
                'data' => [
                    'entry_date' => $today->copy()->subDays(9)->toDateString(),
                    'customer_name' => 'PT Surya Logam Nusantara',
                    'customer_sj_number' => 'SJ-CUST-2026-0091',
                    'part_code' => $partCode,
                    'line_code' => $lineCode,
                    'quantity_units' => 120,
                    'dm2_per_unit' => 2.5,
                    'total_dm2' => 300,
                    'material_condition' => 'Baik',
                    'notes' => 'Material datang lengkap, segel customer utuh.',
                ],
            ],
            'trial' => [
                'offset' => 8,
                'data' => [
                    'entry_date' => $today->copy()->subDays(8)->toDateString(),
                    'part_code' => $partCode,
                    'line_code' => $lineCode,
                    'trial_barcode' => 'TRL-2026-0001',
                    'quantity_dm2' => 350,
                    'qcpc_status' => 'pending',
                    'notes' => 'Trial awal untuk part baru dari customer.',
                ],
            ],
            'engineering' => [
                'offset' => 8,
                'data' => [
                    'entry_date' => $today->copy()->subDays(8)->toDateString(),
                    'part_code' => $partCode,
                    'line_code' => $lineCode,
                    'trial_barcode' => 'TRL-2026-0001',
                    'qcpc_result' => 'passed',
                    'qcpc_parameters' => 'Suhu 55°C, pH 4,2, densitas arus 2 A/dm². Hasil uji sesuai standar QCPC line.',
                    'notes' => 'Trial dinyatakan lulus, lanjut produksi reguler.',
                ],
            ],
            'loading' => [
                'offset' => 7,
                'data' => [
                    'entry_date' => $today->copy()->subDays(7)->toDateString(),
                    'line_code' => $lineCode,
                    'shift_code' => 'Shift 1',
                    'leader_name' => 'Andi Saputra',
                    'operators_count' => 8,
                    'target_hanger' => 240,
                    'target_dm2' => 1200,
                    'loading_dm2' => 1180,
                    'unloading_dm2' => 1165,
                    'notes' => 'Unloading berjalan normal, tidak ada antrian hanger.',
                ],
            ],
            'production' => [
                'offset' => 7,
                'data' => [
                    'entry_date' => $today->copy()->subDays(7)->toDateString(),
                    'line_code' => $lineCode,
                    'shift_code' => 'Shift 1',
                    'part_code' => $partCode,
                    'input_dm2' => 1180,
                    'output_ok_dm2' => 1140,
                    'output_ng_dm2' => 40,
                    'notes' => 'NG internal karena coating tipis pada sebagian part.',
                ],
            ],
            'inspection' => [
                'offset' => 6,
                'data' => [
                    'entry_date' => $today->copy()->subDays(6)->toDateString(),
                    'line_code' => $lineCode,
                    'part_code' => $partCode,
                    'inspected_dm2' => 1140,
                    'ok_dm2' => 1108,
                    'ng_dm2' => 32,
                    'ng_type' => 'coating',
                    'notes' => 'NG dipisahkan untuk proses grouping dan rework.',
                ],
            ],
            'delivery' => [
                'offset' => 5,
                'data' => [
                    'entry_date' => $today->copy()->subDays(5)->toDateString(),
                    'sj_number' => 'SJ-EPI-2026-0451',
                    'customer_name' => 'PT Surya Logam Nusantara',
                    'part_code' => $partCode,
                    'quantity_units' => 100,
                    'quantity_dm2' => 250,
                    'barcode' => 'DLV-2026-0451',
                    'driver_name' => 'Budi Santoso',
                    'notes' => 'Pengiriman menggunakan armada customer.',
                ],
            ],
            'receipt' => [
                'offset' => 4,
                'data' => [
                    'entry_date' => $today->copy()->subDays(4)->toDateString(),
                    'sj_number' => 'SJ-EPI-2026-0451',
                    'customer_name' => 'PT Surya Logam Nusantara',
                    'accepted_units' => 100,
                    'received_condition' => 'Diterima lengkap',
                    'returned_date' => $today->copy()->subDays(3)->toDateString(),
                    'notes' => 'Surat jalan kembali dengan tanda tangan dan stempel customer.',
                ],
            ],
            'invoice' => [
                'offset' => 3,
                'data' => [
                    'entry_date' => $today->copy()->subDays(3)->toDateString(),
                    'invoice_number' => 'INV-EPI-2026-0781',
                    'customer_name' => 'PT Surya Logam Nusantara',
                    'sj_number' => 'SJ-EPI-2026-0451',
                    'dpp' => 12500000,
                    'ppn' => 1375000,
                    'total_amount' => 13875000,
                    'due_date' => $today->copy()->addDays(11)->toDateString(),
                    'notes' => 'Invoice diterbitkan setelah surat jalan kembali.',
                ],
            ],
            'part_return' => [
                'offset' => 2,
                'data' => [
                    'entry_date' => $today->copy()->subDays(2)->toDateString(),
                    'sj_number' => 'SJ-EPI-2026-0451',
                    'part_code' => $partCode,
                    'quantity_units' => 3,
                    'quantity_dm2' => 7.5,
                    'ng_type' => 'coating',
                    'ng_description' => 'Coating tidak merata pada sudut part.',
                    'return_status' => 'received',
                    'notes' => 'Part retur diterima dan menunggu inspeksi QA.',
                ],
            ],
            'ng_grouping' => [
                'offset' => 1,
                'data' => [
                    'entry_date' => $today->copy()->subDays(1)->toDateString(),
                    'part_code' => $partCode,
                    'line_code' => $lineCode,
                    'ng_type' => 'coating',
                    'quantity_units' => 3,
                    'quantity_dm2' => 7.5,
                    'group_code' => 'NGG-2026-0012',
                    'action' => 'rework',
                    'notes' => 'Grouping NG coating, dijadwalkan rework shift berikutnya.',
                ],
            ],
        ];

        foreach ($entries as $section => $definition) {
            $config = OperatorSections::get($section);
            $departmentCode = strtoupper((string) $config['department']);
            $creator = $staff[$departmentCode] ?? $staff->first() ?? $admin;
            $department = $dept[$departmentCode] ?? null;
            $date = $definition['data']['entry_date'];

            $entry = OperatorEntry::create([
                'section' => $section,
                'reference' => 'OP-DUMMY-'.$config['prefix'],
                'entry_date' => $date,
                'title' => OperatorSections::summaryText($section, $definition['data']),
                'department_id' => $department?->id ?? OperatorSections::departmentId($section),
                'created_by' => $creator->id,
                'locked_by' => $creator->id,
                'locked_at' => Carbon::parse($date)->setTime(15, 30),
                'status' => 'submitted',
                'data' => $definition['data'],
            ]);

            // Satu contoh perubahan oleh Kepala Departemen pada data Incoming.
            if ($section === 'incoming') {
                $editor = $head[$departmentCode] ?? $creator;
                $reason = 'Koreksi total dm² karena jumlah unit pada surat jalan customer sebelumnya salah input.';

                OperatorEntryRevision::create([
                    'operator_entry_id' => $entry->id,
                    'edited_by' => $editor->id,
                    'reason' => $reason,
                    'old_data' => array_merge($definition['data'], ['quantity_units' => 100, 'total_dm2' => 250]),
                    'new_data' => $definition['data'],
                ]);

                $entry->update([
                    'last_edited_by' => $editor->id,
                    'last_edit_reason' => $reason,
                    'edit_count' => 1,
                ]);
            }
        }

        $this->command?->info('Operator entries dummy: '.OperatorEntry::where('reference', 'like', 'OP-DUMMY-%')->count());
    }
}
