<?php

namespace Database\Seeders;

use App\Enums\RepairStatus;
use App\Enums\RescheduleStatus;
use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\RepairOrder;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ErpDemoSeeder extends Seeder
{
    /**
     * @throws RuntimeException Selalu di production: data demo memakai akun dengan password tetap.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeder demo ditolak di production: database ini adalah slave yang dipakai bersama eaisy-v2.');
        }

        $password = Hash::make('epindo123');

        $users = [
            'ent_a' => User::updateOrCreate(
                ['email' => 'enta.pzir@epindo.co.id'],
                [
                    'name' => 'ENT. A',
                    'password' => $password,
                    'department_label' => 'Line PZIR',
                    'production_line' => 'PZIR',
                    'role_title' => 'Leader Line PZIR',
                    'level' => UserLevel::Requester,
                    'is_active' => true,
                ]
            ),
            'rudi' => User::updateOrCreate(
                ['email' => 'rudi.pz6@epindo.co.id'],
                [
                    'name' => 'Bpk. Rudi',
                    'password' => $password,
                    'department_label' => 'Line PZ6 / PBR',
                    'production_line' => 'PZ6',
                    'role_title' => 'Leader Line PZ6 & PBR',
                    'level' => UserLevel::Requester,
                    'is_active' => true,
                ]
            ),
            'dedi' => User::updateOrCreate(
                ['email' => 'dedi.phc@epindo.co.id'],
                [
                    'name' => 'Bpk. Dedi',
                    'password' => $password,
                    'department_label' => 'Line PHC',
                    'production_line' => 'PHC',
                    'role_title' => 'Leader Line PHC',
                    'level' => UserLevel::Requester,
                    'is_active' => true,
                ]
            ),
            'hendra' => User::updateOrCreate(
                ['email' => 'hendra.spv@epindo.co.id'],
                [
                    'name' => 'Bpk. Hendra',
                    'password' => $password,
                    'department_label' => 'Produksi',
                    'production_line' => null,
                    'role_title' => 'Spv. Produksi',
                    'level' => UserLevel::Examiner,
                    'is_active' => true,
                ]
            ),
            'agus' => User::updateOrCreate(
                ['email' => 'agus.ga@epindo.co.id'],
                [
                    'name' => 'Bpk. Agus',
                    'password' => $password,
                    'department_label' => 'General Affairs (GA)',
                    'production_line' => null,
                    'role_title' => 'Manager GA (Penerima SPK)',
                    'level' => UserLevel::ReceiverSpk,
                    'is_active' => true,
                ]
            ),
            'slamet' => User::updateOrCreate(
                ['email' => 'slamet.maint@epindo.co.id'],
                [
                    'name' => 'Bpk. Slamet',
                    'password' => $password,
                    'department_label' => 'Maintenance GA',
                    'production_line' => null,
                    'role_title' => 'Leader Maintenance GA',
                    'level' => UserLevel::ReceiverSpk,
                    'is_active' => true,
                ]
            ),
            'admin' => User::updateOrCreate(
                ['email' => 'admin.iso@epindo.co.id'],
                [
                    'name' => 'Admin ISO',
                    'password' => $password,
                    'department_label' => 'Document Control EPINDO',
                    'production_line' => null,
                    'role_title' => 'ISO 9001 Controller',
                    'level' => UserLevel::AdminIso,
                    'is_active' => true,
                ]
            ),
        ];

        // Sinkronkan RBAC ERP (level 1-4) dengan RBAC KPI (role).
        $roleByLevel = [
            UserLevel::Requester->value => Role::Staff,
            UserLevel::Examiner->value => Role::DepartmentHead,
            UserLevel::ReceiverSpk->value => Role::Management,
            UserLevel::AdminIso->value => Role::SuperAdmin,
        ];
        $productionDepartment = Department::where('code', 'PRD')->first();

        foreach ($users as $user) {
            $user->forceFill([
                'role' => $roleByLevel[$user->level->value] ?? Role::Staff,
                'job_title' => $user->role_title,
                'division_id' => $productionDepartment?->division_id,
                'department_id' => $user->production_line ? $productionDepartment?->id : null,
            ])->save();
        }

        if (RepairOrder::withTrashed()->count() > 0) {
            $this->call(OpacSeeder::class);
            $this->call(LoadingShiftSeeder::class);

            return;
        }

        $sketchPath = $this->generatePzirSketchAsset();
        $sigEntA = $this->generateSignatureAsset('ENT. A', 'sig_enta.png');
        $sigRudi = $this->generateSignatureAsset('Bpk. Rudi', 'sig_rudi.png');
        $sigDedi = $this->generateSignatureAsset('Bpk. Dedi', 'sig_dedi.png');
        $sigHendra = $this->generateSignatureAsset('Bpk. Hendra', 'sig_hendra.png');
        $sigAgus = $this->generateSignatureAsset('Bpk. Agus', 'sig_agus.png');
        $sigSlamet = $this->generateSignatureAsset('Bpk. Slamet', 'sig_slamet.png');

        // 1. SPP/PZIR/2026/11/001 — Overdue + Pending Reschedule
        $spp1 = RepairOrder::create([
            'nomor' => 'SPP/PZIR/2026/11/001',
            'tanggal_request' => '2026-11-13',
            'waktu_request' => '08:30',
            'kepada' => 'GA',
            'dari_line' => 'PZIR',
            'nama_alat' => 'Lantai Grating & Konstruksi Penyangga Line PZIR',
            'initial_commitment_date' => '2026-11-22',
            'effective_commitment_date' => '2026-11-22',
            'commitment_set_by_spk' => true,
            'requester_id' => $users['ent_a']->id,
            'status' => RepairStatus::InProgress,
            'diminta_by' => $users['ent_a']->id,
            'diminta_name' => $users['ent_a']->name,
            'diminta_role' => $users['ent_a']->role_title,
            'diminta_at' => '2026-11-13 08:32:00',
            'diminta_signature_path' => $sigEntA,
            'diperiksa_by' => $users['hendra']->id,
            'diperiksa_name' => $users['hendra']->name,
            'diperiksa_role' => $users['hendra']->role_title,
            'diperiksa_at' => '2026-11-13 09:15:00',
            'diperiksa_signature_path' => $sigHendra,
            'diterima_by' => $users['agus']->id,
            'diterima_name' => $users['agus']->name,
            'diterima_role' => $users['agus']->role_title,
            'diterima_at' => '2026-11-13 10:05:00',
            'diterima_signature_path' => $sigAgus,
            'detail' => 'Penggantian dilakukan bertahap saat jeda proses plating Line PZIR. Material wajib tahan uap & larutan asam.',
            'penyebab' => "1. Papan grating lantai nomor 1 s/d 10 di sisi Plating Line PZIR lapuk akibat paparan uap kimia.\n2. Konstruksi besi penyangga lantai di bawah area grating mengalami korosi berat sehingga rapuh.",
            'sketch_path' => $sketchPath,
            'tindakan' => 'Pembongkaran grating lama, fabrikasi rangka UNP anti-acid, dan pemasangan 7 unit FRP grating baru.',
            'hasil_pekerjaan' => '7 unit papan grating sudah terpasang kokoh. Sisa 3 unit + finishing rangka dijadwalkan ulang.',
            'started_at' => '2026-11-15 08:00:00',
            'repair_hours' => 12,
            'downtime_hours' => 2,
            'time_keterangan' => 'Menunggu pengiriman sisa 3 panel FRP Grating khusus',
        ]);

        $spp1->jobs()->createMany([
            ['sort_order' => 1, 'jenis_pekerjaan' => 'Penggantian papan Grating Lantai Line PZIR', 'unit' => 10, 'satuan' => 'Unit', 'target_date' => '2026-11-22', 'realisasi' => 7],
            ['sort_order' => 2, 'jenis_pekerjaan' => 'Penggantian Konstruksi Lantai Line PZIR yang Sudah Rapuh', 'unit' => 1, 'satuan' => 'Unit', 'target_date' => '2026-11-22', 'realisasi' => 0.6],
        ]);
        $spp1->spareparts()->createMany([
            ['nama_sparepart' => 'FRP Grating Panel Heavy Duty 38mm Anti-Acid', 'jumlah' => 10, 'satuan' => 'Pcs'],
            ['nama_sparepart' => 'Besi UNP Penyangga + Coating Epoxy', 'jumlah' => 1, 'satuan' => 'Lot'],
        ]);
        $spp1->workers()->createMany([
            ['slot' => 1, 'nama' => 'Bpk. Slamet', 'signed' => true, 'signature_path' => $sigSlamet, 'signed_at' => '2026-11-15 08:15:00'],
            ['slot' => 2, 'nama' => 'Dedi K.', 'signed' => true, 'signature_path' => $sigDedi, 'signed_at' => '2026-11-15 08:20:00'],
            ['slot' => 3, 'nama' => null, 'signed' => false],
        ]);
        $spp1->reschedules()->create([
            'old_date' => '2026-11-22',
            'new_date' => '2026-12-06',
            'category' => 'Keterlambatan Spare Part',
            'reason' => 'Material papan grating FRP khusus tahan asam ukuran custom dari supplier baru tiba di gudang tanggal 03-12-2026. Pemasangan sisa 3 unit & penguatan rangka akan diselesaikan tuntas pada 06-12-2026.',
            'proposed_by' => $users['agus']->id,
            'proposed_by_name' => $users['agus']->name,
            'proposed_at' => '2026-12-01 14:20:00',
            'status' => RescheduleStatus::Pending,
        ]);

        // 2. SPP/PZ6/2026/11/004 — Overdue without Reschedule
        $spp2 = RepairOrder::create([
            'nomor' => 'SPP/PZ6/2026/11/004',
            'tanggal_request' => '2026-11-18',
            'waktu_request' => '09:45',
            'kepada' => 'GA',
            'dari_line' => 'PZ6',
            'nama_alat' => 'Pompa Sirkulasi Larutan Zinc & Mechanical Seal Line PZ6',
            'initial_commitment_date' => '2026-11-25',
            'effective_commitment_date' => '2026-11-25',
            'commitment_set_by_spk' => true,
            'requester_id' => $users['rudi']->id,
            'status' => RepairStatus::InProgress,
            'diminta_by' => $users['rudi']->id,
            'diminta_name' => $users['rudi']->name,
            'diminta_role' => $users['rudi']->role_title,
            'diminta_at' => '2026-11-18 09:50:00',
            'diminta_signature_path' => $sigRudi,
            'diperiksa_by' => $users['hendra']->id,
            'diperiksa_name' => $users['hendra']->name,
            'diperiksa_role' => $users['hendra']->role_title,
            'diperiksa_at' => '2026-11-18 10:30:00',
            'diperiksa_signature_path' => $sigHendra,
            'diterima_by' => $users['agus']->id,
            'diterima_name' => $users['agus']->name,
            'diterima_role' => $users['agus']->role_title,
            'diterima_at' => '2026-11-18 11:15:00',
            'diterima_signature_path' => $sigAgus,
            'detail' => 'Terjadi kebocoran pada rumah seal pompa sirkulasi #1 dan #2.',
            'penyebab' => 'Keausan mechanical seal Viton akibat kristalisasi larutan zinc.',
            'tindakan' => 'Overhaul pompa #1 dan penggantian mechanical seal.',
            'hasil_pekerjaan' => 'Pompa #1 normal, Pompa #2 belum dikerjakan karena line masih beroperasi penuh.',
            'started_at' => '2026-11-20 13:00:00',
            'repair_hours' => 6,
            'downtime_hours' => 1,
            'time_keterangan' => 'Unit #1 selesai, Unit #2 menunggu jadwal stop line',
        ]);
        $spp2->jobs()->create([
            'sort_order' => 1,
            'jenis_pekerjaan' => 'Perbaikan Pompa Sirkulasi Larutan Zinc & Penggantian Seal Mechanical',
            'unit' => 2,
            'satuan' => 'Unit',
            'target_date' => '2026-11-25',
            'realisasi' => 0.8,
        ]);
        $spp2->spareparts()->create(['nama_sparepart' => 'Mechanical Seal Viton/SiC 30mm', 'jumlah' => 2, 'satuan' => 'Set']);
        $spp2->workers()->createMany([
            ['slot' => 1, 'nama' => 'Bpk. Slamet', 'signed' => true, 'signature_path' => $sigSlamet, 'signed_at' => '2026-11-20 13:15:00'],
            ['slot' => 2, 'nama' => null, 'signed' => false],
            ['slot' => 3, 'nama' => null, 'signed' => false],
        ]);

        // 3. SPP/PHC/2026/11/009 — Approved Reschedule (On-Track)
        $spp3 = RepairOrder::create([
            'nomor' => 'SPP/PHC/2026/11/009',
            'tanggal_request' => '2026-11-24',
            'waktu_request' => '10:15',
            'kepada' => 'GA',
            'dari_line' => 'PHC',
            'nama_alat' => 'Sensor Suhu PT100 & Controller Tangki Hardchrome',
            'initial_commitment_date' => '2026-11-27',
            'effective_commitment_date' => '2026-12-04',
            'commitment_set_by_spk' => true,
            'requester_id' => $users['dedi']->id,
            'status' => RepairStatus::InProgress,
            'diminta_by' => $users['dedi']->id,
            'diminta_name' => $users['dedi']->name,
            'diminta_role' => $users['dedi']->role_title,
            'diminta_at' => '2026-11-24 10:20:00',
            'diminta_signature_path' => $sigDedi,
            'diperiksa_by' => $users['hendra']->id,
            'diperiksa_name' => $users['hendra']->name,
            'diperiksa_role' => $users['hendra']->role_title,
            'diperiksa_at' => '2026-11-24 11:00:00',
            'diperiksa_signature_path' => $sigHendra,
            'diterima_by' => $users['agus']->id,
            'diterima_name' => $users['agus']->name,
            'diterima_role' => $users['agus']->role_title,
            'diterima_at' => '2026-11-24 13:00:00',
            'diterima_signature_path' => $sigAgus,
            'detail' => 'Pembacaan temperatur tangki plating meleset ±4°C.',
            'penyebab' => 'Selongsong pelindung PTFE sensor PT100 terkorosi larutan chromic acid.',
            'tindakan' => 'Pemasangan 2 sensor PT100 baru & kalibrasi digital controller.',
            'hasil_pekerjaan' => '2 tangki sudah terkalibrasi presisi, 1 tangki terakhir selesai 04-12-2026.',
            'started_at' => '2026-11-26 09:00:00',
            'repair_hours' => 5,
            'downtime_hours' => 0,
            'time_keterangan' => 'Reschedule disetujui Requester',
        ]);
        $spp3->jobs()->create([
            'sort_order' => 1,
            'jenis_pekerjaan' => 'Kalibrasi & Penggantian Sensor Suhu PT100 Tangki Hardchrome',
            'unit' => 3,
            'satuan' => 'Unit',
            'target_date' => '2026-12-04',
            'realisasi' => 2.4,
        ]);
        $spp3->spareparts()->create(['nama_sparepart' => 'Thermocouple PT100 PTFE Coated', 'jumlah' => 3, 'satuan' => 'Pcs']);
        $spp3->workers()->createMany([
            ['slot' => 1, 'nama' => 'Bpk. Slamet', 'signed' => true, 'signature_path' => $sigSlamet, 'signed_at' => '2026-11-26 09:30:00'],
            ['slot' => 2, 'nama' => null, 'signed' => false],
            ['slot' => 3, 'nama' => null, 'signed' => false],
        ]);
        $spp3->reschedules()->create([
            'old_date' => '2026-11-27',
            'new_date' => '2026-12-04',
            'category' => 'Antrian Produksi / Line Belum Stop',
            'reason' => 'Tangki Hardchrome #3 masih menjalankan batch order prioritas tinggi hingga akhir bulan sehingga pengosongan bak dijadwalkan ulang ke awal Desember.',
            'proposed_by' => $users['agus']->id,
            'proposed_by_name' => $users['agus']->name,
            'proposed_at' => '2026-11-27 11:10:00',
            'status' => RescheduleStatus::Approved,
            'decided_by' => $users['dedi']->id,
            'decided_by_name' => $users['dedi']->name,
            'decided_at' => '2026-11-27 13:45:00',
            'decision_note' => 'Disetujui sesuai jadwal stop tangki #3 tanggal 04-12-2026.',
        ]);

        // 4. SPP/PBR/2026/12/001 — Due Today / Menunggu Penerima SPK
        $spp4 = RepairOrder::create([
            'nomor' => 'SPP/PBR/2026/12/001',
            'tanggal_request' => '2026-12-02',
            'waktu_request' => '08:05',
            'kepada' => 'GA',
            'dari_line' => 'PBR',
            'nama_alat' => 'Gear Motor Barrel Line PBR Unit 4',
            'initial_commitment_date' => '2026-12-02',
            'effective_commitment_date' => '2026-12-02',
            'commitment_set_by_spk' => false,
            'requester_id' => $users['rudi']->id,
            'status' => RepairStatus::WaitingReceiver,
            'diminta_by' => $users['rudi']->id,
            'diminta_name' => $users['rudi']->name,
            'diminta_role' => $users['rudi']->role_title,
            'diminta_at' => '2026-12-02 08:10:00',
            'diminta_signature_path' => $sigRudi,
            'diperiksa_by' => $users['hendra']->id,
            'diperiksa_name' => $users['hendra']->name,
            'diperiksa_role' => $users['hendra']->role_title,
            'diperiksa_at' => '2026-12-02 08:20:00',
            'diperiksa_signature_path' => $sigHendra,
            'detail' => 'Putaran barrel tersendat saat beban penuh.',
            'penyebab' => 'Gigi internal gearbox aus dan mengeluarkan suara kasar.',
            'tindakan' => 'Inspeksi awal dan pembongkaran cover motor barrel.',
            'hasil_pekerjaan' => 'Dalam pengecekan rasio gear.',
            'time_keterangan' => 'Menunggu penetapan kesanggupan Penerima SPK',
        ]);
        $spp4->jobs()->create([
            'sort_order' => 1,
            'jenis_pekerjaan' => 'Penggantian Gear Motor Barrel Line PBR Unit 4',
            'unit' => 1,
            'satuan' => 'Unit',
            'target_date' => '2026-12-02',
            'realisasi' => 0.2,
        ]);
        $spp4->workers()->createMany([
            ['slot' => 1, 'nama' => null, 'signed' => false],
            ['slot' => 2, 'nama' => null, 'signed' => false],
            ['slot' => 3, 'nama' => null, 'signed' => false],
        ]);

        // 5. SPP/PEN/2026/11/002 — Completed / BAST
        $spp5 = RepairOrder::create([
            'nomor' => 'SPP/PEN/2026/11/002',
            'tanggal_request' => '2026-11-10',
            'waktu_request' => '09:00',
            'kepada' => 'GA',
            'dari_line' => 'PEN',
            'nama_alat' => 'Blower Exhaust Scrubber Electroless Nickel',
            'initial_commitment_date' => '2026-11-15',
            'effective_commitment_date' => '2026-11-15',
            'commitment_set_by_spk' => true,
            'requester_id' => $users['ent_a']->id,
            'status' => RepairStatus::Completed,
            'diminta_by' => $users['ent_a']->id,
            'diminta_name' => $users['ent_a']->name,
            'diminta_role' => $users['ent_a']->role_title,
            'diminta_at' => '2026-11-10 09:05:00',
            'diminta_signature_path' => $sigEntA,
            'diperiksa_by' => $users['hendra']->id,
            'diperiksa_name' => $users['hendra']->name,
            'diperiksa_role' => $users['hendra']->role_title,
            'diperiksa_at' => '2026-11-10 09:30:00',
            'diperiksa_signature_path' => $sigHendra,
            'diterima_by' => $users['agus']->id,
            'diterima_name' => $users['agus']->name,
            'diterima_role' => $users['agus']->role_title,
            'diterima_at' => '2026-11-10 10:00:00',
            'diterima_signature_path' => $sigAgus,
            'detail' => 'Vibrasi berlebih pada impeller blower scrubber.',
            'penyebab' => 'Kerak kimia menumpuk pada sudu impeller dan bearing aus.',
            'tindakan' => 'Pembersihan impeller, balancing, dan penggantian 2 bearing UCP 206.',
            'hasil_pekerjaan' => 'Blower berjalan halus dan hisapan scrubber optimal.',
            'started_at' => '2026-11-14 08:30:00',
            'completed_at' => '2026-11-14 15:00:00',
            'repair_hours' => 6.5,
            'downtime_hours' => 2,
            'time_keterangan' => 'Selesai 1 hari lebih cepat',
            'handover_dibuat_by' => $users['agus']->id,
            'handover_dibuat_name' => $users['agus']->name,
            'handover_dibuat_at' => '2026-11-14 15:20:00',
            'handover_dibuat_signature_path' => $sigAgus,
            'handover_diterima_by' => $users['ent_a']->id,
            'handover_diterima_name' => $users['ent_a']->name,
            'handover_diterima_at' => '2026-11-14 15:30:00',
            'handover_diterima_signature_path' => $sigEntA,
        ]);
        $spp5->jobs()->create([
            'sort_order' => 1,
            'jenis_pekerjaan' => 'Perbaikan Blower Exhaust Scrubber Electroless Nickel',
            'unit' => 1,
            'satuan' => 'Unit',
            'target_date' => '2026-11-15',
            'realisasi' => 1,
        ]);
        $spp5->spareparts()->create(['nama_sparepart' => 'Pillow Block Bearing UCP 206', 'jumlah' => 2, 'satuan' => 'Pcs']);
        $spp5->workers()->createMany([
            ['slot' => 1, 'nama' => 'Bpk. Slamet', 'signed' => true, 'signature_path' => $sigSlamet, 'signed_at' => '2026-11-14 15:10:00'],
            ['slot' => 2, 'nama' => 'Taufik H.', 'signed' => true, 'signature_path' => $this->generateSignatureAsset('Taufik H.', 'sig_taufik.png'), 'signed_at' => '2026-11-14 15:12:00'],
            ['slot' => 3, 'nama' => null, 'signed' => false],
        ]);

        AuditLog::insert([
            [
                'user_id' => $users['agus']->id,
                'user_label' => 'Bpk. Agus (Lv.3)',
                'repair_order_id' => $spp1->id,
                'action' => 'Mengajukan Reschedule SPP/PZIR/2026/11/001 dari 22-11-2026 ke 06-12-2026 (Keterlambatan Spare Part)',
                'ip_address' => '127.0.0.1',
                'created_at' => '2026-12-01 14:20:00',
            ],
            [
                'user_id' => $users['dedi']->id,
                'user_label' => 'Bpk. Dedi (Lv.1)',
                'repair_order_id' => $spp3->id,
                'action' => 'Menyetujui (APPROVE) Reschedule SPP/PHC/2026/11/009 ke tanggal baru 04-12-2026',
                'ip_address' => '127.0.0.1',
                'created_at' => '2026-11-27 13:45:00',
            ],
            [
                'user_id' => $users['ent_a']->id,
                'user_label' => 'ENT. A (Lv.1)',
                'repair_order_id' => $spp5->id,
                'action' => 'Pengesahan BAST (diterima) & Penutupan SPK SPP/PEN/2026/11/002',
                'ip_address' => '127.0.0.1',
                'created_at' => '2026-11-14 15:30:00',
            ],
        ]);

        $this->call(OpacSeeder::class);
        $this->call(LoadingShiftSeeder::class);
    }

    private function generateSignatureAsset(string $name, string $filename): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $img = imagecreatetruecolor(230, 75);
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 255, 255, 255, 127);
        imagefill($img, 0, 0, $transparent);

        $ink = imagecolorallocate($img, 15, 23, 42);
        $blue = imagecolorallocate($img, 30, 58, 138);
        imagesetthickness($img, 2);

        imageline($img, 25, 45, 52, 22, $ink);
        imageline($img, 52, 22, 74, 48, $ink);
        imageline($img, 74, 48, 108, 18, $ink);
        imageline($img, 108, 18, 132, 46, $ink);
        imageline($img, 132, 46, 188, 34, $ink);
        imagestring($img, 3, 48, 54, $name, $blue);

        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        $path = "signatures/{$filename}";
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private function generatePzirSketchAsset(): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $img = imagecreatetruecolor(600, 245);
        $white = imagecolorallocate($img, 255, 255, 255);
        $dark = imagecolorallocate($img, 15, 23, 42);
        $red = imagecolorallocate($img, 220, 38, 38);
        imagefill($img, 0, 0, $white);
        imagesetthickness($img, 2);

        // Section 1: PZIR Grating 1..10
        imageellipse($img, 30, 32, 30, 30, $dark);
        imagestring($img, 4, 26, 24, '1', $dark);
        imagestring($img, 5, 58, 22, 'PZIR - Area Plating', $dark);

        imagerectangle($img, 205, 14, 285, 38, $dark);
        imagestring($img, 3, 220, 20, 'Plating', $dark);

        imagerectangle($img, 58, 52, 314, 86, $dark);
        for ($i = 0; $i <= 10; $i++) {
            $x = 178 + ($i * 13);
            imageline($img, $x, 52, $x, 86, $dark);
        }
        imagerectangle($img, 175, 49, 312, 89, $red);
        imagestring($img, 3, 178, 96, '1 2 3 . . . . 10 (Grating Lapuk)', $red);

        // Section 2: Konstruksi Penyangga
        imageellipse($img, 30, 150, 30, 30, $dark);
        imagestring($img, 4, 26, 142, '2', $dark);
        imagerectangle($img, 62, 166, 312, 178, $dark);
        imagerectangle($img, 180, 178, 190, 224, $dark);
        imagerectangle($img, 296, 178, 306, 224, $dark);
        imageellipse($img, 240, 185, 115, 95, $red);
        imagestring($img, 3, 325, 180, 'Konstruksi Penyangga Korosi/Rapuh', $red);

        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        $path = 'sketches/seed_pzir_grating.png';
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }
}
