<?php

namespace Database\Seeders;

use App\Models\CalibrationRecord;
use App\Models\CalibrationVendor;
use App\Models\InstrumentCategory;
use App\Models\MeasuringInstrument;
use Illuminate\Database\Seeder;

/**
 * Seeder Master Alat Ukur Kalibrasi Eksternal (FES-PQA-0-002, ISO 9001 & 14001)
 * sesuai file Excel SCHEDULE KALIBRASI EKSTERNAL PT. Elektroplating Superindo.
 */
class InstrumentCalibrationSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['code' => 'TIMB', 'name' => 'Timbangan Digital / Weighing M/C', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 6, 'default_tolerance' => 0.5, 'unit' => 'g'],
            ['code' => 'TEMP', 'name' => 'Suhu / Oven Baking / SST / Thermometer', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 3, 'default_tolerance' => 2.0, 'unit' => '°C'],
            ['code' => 'DIM', 'name' => 'Dimensi (Micrometer / Passa Meter)', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 6, 'default_tolerance' => 0.01, 'unit' => 'mm'],
            ['code' => 'THK', 'name' => 'Thickness Tester / X-Ray Coating', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 3, 'default_tolerance' => 0.5, 'unit' => 'µm'],
            ['code' => 'MECH', 'name' => 'Hardness & Surface Roughness Tester', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 6, 'default_tolerance' => 1.0, 'unit' => 'HV/Ra'],
            ['code' => 'LAB', 'name' => 'Instrumen Lab (pH Meter / Spectrophotometer)', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 3, 'default_tolerance' => 0.05, 'unit' => 'pH'],
            ['code' => 'OPT', 'name' => 'Lux Meter / Pencahayaan', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 6, 'default_tolerance' => 5.0, 'unit' => 'Lux'],
            ['code' => 'ELEC', 'name' => 'Kelistrikan (Tang Ampere / Rectifier)', 'default_control_method' => 'calibration', 'default_calibration_months' => 12, 'default_verification_months' => 3, 'default_tolerance' => 1.0, 'unit' => 'A'],
        ];

        $catMap = [];
        foreach ($categories as $cat) {
            $model = InstrumentCategory::updateOrCreate(
                ['code' => $cat['code']],
                array_merge($cat, ['is_active' => true])
            );
            $catMap[$cat['code']] = $model->id;
        }

        $defaultVendor = CalibrationVendor::updateOrCreate(
            ['name' => 'Lab Kalibrasi Terakreditasi KAN (Eksternal)'],
            [
                'accreditation_body' => 'KAN',
                'accreditation_no' => 'LK-KAN-IDN',
                'accreditation_scope' => 'Massa, Suhu, Dimensi, Ketebalan, Kekerasan, Optik, Kelistrikan, pH',
                'accreditation_valid_until' => '2029-12-31',
                'is_active' => true,
            ]
        );

        // 32 Alat Ukur sesuai Excel FES-PQA-0-002 (Sheet: new)
        $rows = [
            [1, 'TIMB', 'Digital Weighing M/C', 'Kenko', 'IMI23060627', null, 'PLB', '2026-09-11', '2027-09-11', true, 750000],
            [2, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q1910675', null, 'PWH', '2026-09-11', '2027-09-11', false, 750000],
            [3, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q1910768', null, 'PZI', '2026-09-11', '2027-09-11', false, 750000],
            [4, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q1915123', null, 'PBR', '2026-09-11', '2027-09-11', false, 750000],
            [5, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q1915495', null, 'PWH', '2026-09-11', '2027-09-11', false, 750000],
            [6, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q1919372', null, 'PN1', '2026-09-11', '2027-09-11', false, 750000],
            [7, 'TIMB', 'Digital Weighing M/C', 'REXTON', 'T3-21373', null, 'PWH', '2026-09-11', '2027-09-11', false, 750000],
            [8, 'TIMB', 'Digital Weighing M/C', 'AND', 'AD-4329', null, 'PWH', '2026-09-11', '2027-09-11', false, 750000],
            [9, 'TIMB', 'Digital Weighing M/C', 'Kenko', 'XX.T18/N6212-3', null, 'APC', '2026-09-11', '2027-09-11', false, 750000],
            [10, 'TIMB', 'Digital Weighing M/C', 'Kenko', '220750479', null, 'PHC', '2026-09-11', '2027-09-11', false, 750000],
            [11, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q7826551', null, 'PWH', '2026-09-11', '2027-09-11', false, 750000],
            [12, 'TIMB', 'Digital Weighing M/C', 'AND', 'Q7826648', null, 'PBR', '2026-09-11', '2027-09-11', false, 750000],
            [13, 'TEMP', 'SST Machine', 'Chinn Wei', 'SST-01', '0-100°C', 'PQA', '2026-12-08', '2027-12-08', false, 1500000],
            [14, 'TEMP', 'Mesin Baking No.1', '~', 'BAKING-01', '0-200°C', 'PBR', '2026-12-08', '2027-12-08', false, 1250000],
            [15, 'TEMP', 'Mesin Baking No.2', 'SHINI', 'BAKING-02', '0-200°C', 'PBR', '2026-12-08', '2027-12-08', false, 1250000],
            [16, 'TEMP', 'Mesin Baking No.3', '~', 'BAKING-03', '0-200°C', 'PEN', '2026-12-08', '2027-12-08', false, 1250000],
            [17, 'TEMP', 'Mesin Baking No.4', '~', 'BAKING-04', '0-330°C', 'PHC', '2026-12-08', '2027-12-08', false, 1250000],
            [18, 'TEMP', 'Mesin Baking No.5', '~', 'BAKING-05', '0-200°C', 'PHC', '2026-12-08', '2027-12-08', false, 1250000],
            [19, 'DIM', 'Micrometer', 'MITUTOYO', '63116558', '0-25 mm', 'PQA', '2026-10-24', '2027-10-24', true, 650000],
            [20, 'DIM', 'Micrometer', 'MITUTOYO', '45189708', '0-25 mm', 'PQA', '2026-10-24', '2027-10-24', true, 650000],
            [21, 'TEMP', 'Temperatur meter 4 Chanel', 'Center', '160806732', '4 Channel', 'PQA', '2026-11-18', '2027-11-18', true, 1100000],
            [22, 'THK', 'Thickness Tester', 'Fischer', 'SN120006103', '0-1500 µm', 'PQA', '2026-11-18', '2027-11-18', true, 1800000],
            [23, 'THK', 'Thickness Tester', 'Fischer', 'SN140001049', '0-1500 µm', 'PQA', '2026-02-28', '2027-02-28', true, 1800000],
            [24, 'MECH', 'Hardness test', 'Sinowon', '82311231201100100', null, 'PQA', '2026-10-20', '2027-10-20', false, 1500000],
            [25, 'LAB', 'Spectrophotometers', 'Shimadzu', 'A109349-04234', null, 'PQA', '2026-11-17', '2027-11-17', false, 2500000],
            [26, 'OPT', 'Lux Meter', 'TASI', '21088425', null, 'PQA', '2026-09-24', '2027-09-24', true, 600000],
            [27, 'THK', 'X ray XRX', 'Hitachi', 'C21196', null, 'PQA', '2026-12-17', '2027-12-17', true, 4500000],
            [28, 'MECH', 'Rougness Test', 'srt-6200', 'N1022667', null, 'PQA', '2026-10-20', '2027-10-20', false, 1200000],
            [29, 'LAB', 'Ph Meter', 'Horiba', 'LAQUA-PH210', '0-14 pH', 'LAB', '2026-02-20', '2027-02-20', true, 900000],
            [30, 'TEMP', 'SST Machine', 'Chinn Wei', 'SST-02', '0-100°C', 'PQA', '2026-02-20', '2027-02-20', false, 1500000],
            [31, 'DIM', 'Passa Meter', 'MITUTOYO', '523-121', null, 'PQA', '2026-09-23', '2027-09-23', false, 850000],
            [32, 'ELEC', 'Tang Ampere', 'Kyoritsu', 'KYORITSU-MTC-01', null, 'MTC', '2026-01-30', '2027-01-30', true, 750000],
        ];

        $lineMap = [
            'PZI' => 'PZIR',
            'PZ6' => 'PZ6',
            'PBR' => 'PBR',
            'PN1' => 'PN1',
            'PHC' => 'PHC',
            'PEN' => 'PEN',
        ];

        foreach ($rows as [$no, $catCode, $name, $brand, $sn, $range, $loc, $lastCal, $nextCal, $isRef, $estCost]) {
            $code = sprintf('EPD-MI-%03d', $no);

            // Data awal permanen: jika sudah ada atau sudah dihapus melalui CRUD (soft delete),
            // jangan timpa dan jangan hidupkan kembali agar pengelolaan sepenuhnya melalui CRUD.
            $existing = MeasuringInstrument::withTrashed()->where('code', $code)->first();
            if ($existing) {
                continue;
            }

            $instrument = MeasuringInstrument::create([
                'code' => $code,
                'instrument_category_id' => $catMap[$catCode] ?? null,
                'name' => $name,
                'brand' => $brand !== '~' ? $brand : null,
                'serial_number' => $sn,
                'range_text' => $range,
                'line_code' => $lineMap[$loc] ?? $loc,
                'location' => $loc,
                'control_method' => 'calibration',
                'is_reference_standard' => $isRef,
                'calibration_interval_months' => 12,
                'verification_interval_months' => null,
                'last_calibrated_at' => $lastCal,
                'next_calibration_due' => $nextCal,
                'estimated_cost' => $estCost,
                'status' => 'active',
                'is_active' => true,
                'sort_order' => $no,
            ]);

            // Buat catatan kalibrasi baseline 2026 agar ketertelusuran alat acuan langsung aktif
            $docNo = sprintf('QA-CAL-2026-%03d', $no);
            CalibrationRecord::firstOrCreate(
                ['document_no' => $docNo],
                [
                    'measuring_instrument_id' => $instrument->id,
                    'calibration_vendor_id' => $defaultVendor->id,
                    'calibration_date' => $lastCal,
                    'next_due_date' => $nextCal,
                    'certificate_no' => sprintf('CERT-KAN-2026-%03d', $no),
                    'traceability' => 'SI via KAN (ISO/IEC 17025)',
                    'result' => 'pass',
                    'cost' => $estCost,
                    'budget_year' => 2026,
                    'notes' => 'Baseline import dari Excel Schedule Kalibrasi Eksternal (FES-PQA-0-002).',
                    'approval_status' => 'approved',
                    'approved_at' => $lastCal.' 12:00:00',
                    'is_locked' => true,
                ]
            );
        }

        // 78 Alat Ukur Verifikasi Internal sesuai Excel SCHEDULE VERIFIKASI INTERNAL (FES-PQA-0-002)
        // [no_excel, catCode, name, brand, model, serial_number, location, next_verification_due, interval_months]
        $internalRows = [
            // Halaman 1/3 — Thermo Controller (No. 1–31)
            [1, 'TEMP', 'Thermo Controller', 'FOTEX', 'MT-48', '90108064', 'PHC', '2027-09-30', 12],
            [2, 'TEMP', 'Thermo Controller', 'FOTEX', 'MT-48', '80806263', 'PHC', '2027-09-30', 12],
            [3, 'TEMP', 'Thermo Controller', 'FOTEX', 'MT-48', '80806182', 'PHC', '2027-09-30', 12],
            [4, 'TEMP', 'Thermo Controller', 'FOTEX', 'MT-48', '80806302', 'PHC', '2027-09-30', 12],
            [5, 'TEMP', 'Thermo Controller', 'FOTEX', 'MT-48', '90108112', 'PHC', '2027-09-30', 12],
            [6, 'TEMP', 'Thermo Controller', 'FOTEX', 'MT-48', '90108034', 'PHC', '2027-09-30', 12],
            [7, 'TEMP', 'Thermo Controller', 'Hanyoung nux', 'kx4-kmc4', null, 'PHC', '2027-09-30', 12],
            [8, 'TEMP', 'Thermo Controller', 'Autonics', 'TZ4M', null, 'PBR', '2027-09-30', 12],
            [9, 'TEMP', 'Thermo Controller', 'Autonics', 'TZ4M', null, 'PBR', '2027-09-30', 12],
            [10, 'TEMP', 'Thermo Controller', 'Fuji electric', 'PXR-4', '5X32941T', 'PBR', '2027-09-30', 12],
            [11, 'TEMP', 'Thermo Controller', 'Fuji electric', 'PXR-4', '6232344T', 'PBR', '2027-09-30', 12],
            [12, 'TEMP', 'Thermo Controller', 'Hanyoung', 'KX-KMC4', null, 'PBR', '2027-09-30', 12],
            [13, 'TEMP', 'Thermo Controller', 'Hanyoung', 'KX-KMC4', null, 'PBR', '2027-09-30', 12],
            [14, 'TEMP', 'Thermo Controller', 'Hanyoung', 'KX-KMC4', null, 'PBR', '2027-09-30', 12],
            [15, 'TEMP', 'Thermo Controller', 'Autonics', 'T2457', null, 'PBR', '2027-09-30', 12],
            [16, 'TEMP', 'Thermo Controller', 'Autonics', 'TZ4M', null, 'PBR', '2027-09-30', 12],
            [17, 'TEMP', 'Thermo Controller', 'Autonics', 'TZ4M', null, 'PBR', '2027-09-30', 12],
            [18, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'E0397109365', 'PN1', '2027-05-31', 12],
            [19, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'E0045156583', 'PN1', '2027-05-31', 12],
            [20, 'TEMP', 'Thermo controller', 'Fuji electric', 'PXR4 TAY1', null, 'PN1', '2027-05-31', 12],
            [21, 'TEMP', 'Thermo controller', 'Autonics', 'TZ4M', null, 'PN1', '2027-05-31', 12],
            [22, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'E0397109081', 'PN1', '2027-05-31', 12],
            [23, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'A5409071372', 'PN1', '2027-05-31', 12],
            [24, 'TEMP', 'Thermo controller', 'Fotex', 'TM48-4D', null, 'PN1', '2027-05-31', 12],
            [25, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'E0397109365', 'PN1', '2027-05-31', 12],
            [26, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'A5409071372', 'PZI', '2027-05-31', 12],
            [27, 'TEMP', 'Thermo controller', 'Fotex', 'TM48-4D', null, 'PZI', '2027-05-31', 12],
            [28, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', 'E0397109365', 'PZI', '2027-05-31', 12],
            [29, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX4-KMC4', null, 'PQA', '2027-05-31', 12],
            [30, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX4-KMC4', null, 'PQA', '2027-05-31', 12],
            [31, 'TEMP', 'Thermo controller', 'Autonics', 'TZ4M', null, 'MTC', '2027-05-31', 12],
            // Halaman 2/3 — Thermo Controller PEN & PZ6 (No. 32–49)
            [32, 'TEMP', 'Thermo controller', 'Fuji electric', 'PXR4', '7325672T', 'PEN', '2027-06-30', 12],
            [33, 'TEMP', 'Thermo controller', 'Fuji electric', 'PXR4', '7325673T', 'PEN', '2027-06-30', 12],
            [34, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', null, 'PEN', '2027-06-30', 12],
            [35, 'TEMP', 'Thermo controller', 'Fuji electric', 'PXR4', '7325672T', 'PEN', '2027-06-30', 12],
            [36, 'TEMP', 'Thermo controller', 'Fuji electric', 'PXR4', '7325673T', 'PEN', '2027-06-30', 12],
            [37, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', null, 'PEN', '2027-06-30', 12],
            [38, 'TEMP', 'Thermo controller', 'Hanyoung', 'KX-KMC4', null, 'PEN', '2027-06-30', 12],
            [39, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [40, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [41, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [42, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [43, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [44, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [45, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [46, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [47, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [48, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            [49, 'TEMP', 'Thermo controller', 'TCNH', null, null, 'PZ6', '2027-01-30', 12],
            // Halaman 3/3 — Ampere Meter & Thermometer Kaca (No. 72–100)
            [72, 'ELEC', 'Ampere meter', 'MCGS', null, '015', 'PZ6', '2026-03-30', 6],
            [73, 'ELEC', 'Ampere meter', 'MCGS', null, '001', 'PZ6', '2026-03-30', 6],
            [74, 'ELEC', 'Ampere meter', 'MCGS', null, '016', 'PZ6', '2026-03-30', 6],
            [75, 'ELEC', 'Ampere meter', 'MCGS', null, '009', 'PZ6', '2026-03-30', 6],
            [76, 'ELEC', 'Ampere meter', 'MCGS', null, '002', 'PZ6', '2026-03-30', 6],
            [77, 'ELEC', 'Ampere meter', 'MCGS', null, '008', 'PZ6', '2026-03-30', 6],
            [78, 'ELEC', 'Ampere meter', 'MCGS', null, '007', 'PZ6', '2026-03-30', 6],
            [79, 'ELEC', 'Ampere meter', 'MCGS', null, '014', 'PZ6', '2026-03-30', 6],
            [80, 'ELEC', 'Ampere meter', 'MCGS', null, '006', 'PZ6', '2026-03-30', 6],
            [81, 'ELEC', 'Ampere meter', 'MCGS', null, '010', 'PZ6', '2026-03-30', 6],
            [82, 'ELEC', 'Ampere meter', 'MCGS', null, '003', 'PZ6', '2026-03-30', 6],
            [83, 'ELEC', 'Ampere meter', 'MCGS', null, '004', 'PZ6', '2026-03-30', 6],
            [84, 'ELEC', 'Ampere meter', 'MCGS', null, '005', 'PZ6', '2026-03-30', 6],
            [85, 'TEMP', 'Thermometer Kaca', null, null, '001', 'PEN', '2026-03-30', 6],
            [86, 'TEMP', 'Thermometer Kaca', null, null, '002', 'PHC', '2026-03-30', 6],
            [87, 'TEMP', 'Thermometer Kaca', null, null, '003', 'PBR', '2026-03-30', 6],
            [88, 'TEMP', 'Thermometer Kaca', null, null, '004', 'PN1', '2026-03-30', 6],
            [89, 'TEMP', 'Thermometer Kaca', null, null, '005', 'PZ6', '2026-03-30', 6],
            [90, 'TEMP', 'Thermometer Kaca', null, null, '006', 'PZI', '2026-03-30', 6],
            [91, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '003', 'PEN', '2026-09-30', 6],
            [92, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '005', 'PEN', '2026-09-30', 6],
            [93, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '001', 'PEN', '2026-09-30', 6],
            [94, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '004', 'PN1', '2026-06-30', 6],
            [95, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '008', 'PBR', '2026-12-31', 6],
            [96, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '002', 'PN1', '2026-06-30', 6],
            [97, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '009', 'PN1', '2026-06-30', 6],
            [98, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '012', 'PN1', '2026-06-30', 6],
            [99, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '003', 'PN1', '2026-06-30', 6],
            [100, 'ELEC', 'Ampere meter', 'MCGS', '0.-1000 A', '011', 'PN1', '2026-06-30', 6],
        ];

        foreach ($internalRows as [$no, $catCode, $name, $brand, $model, $sn, $loc, $nextVer, $intervalMonths]) {
            $code = sprintf('EPD-VI-%03d', $no);

            // Data awal permanen: hanya dibuat sekali dan hanya bisa dihapus/diubah melalui CRUD.
            if (MeasuringInstrument::withTrashed()->where('code', $code)->exists()) {
                continue;
            }

            MeasuringInstrument::create([
                'code' => $code,
                'instrument_category_id' => $catMap[$catCode] ?? null,
                'name' => $name,
                'brand' => $brand,
                'model' => $model,
                'serial_number' => $sn,
                'range_text' => ($model && str_contains($model, 'A')) ? $model : null,
                'line_code' => $lineMap[$loc] ?? $loc,
                'location' => $loc,
                'control_method' => 'verification',
                'is_reference_standard' => false,
                'calibration_interval_months' => null,
                'verification_interval_months' => $intervalMonths,
                'next_verification_due' => $nextVer,
                'status' => 'active',
                'is_active' => true,
                'sort_order' => 100 + $no,
            ]);
        }

        // Sinkronkan PIC awal berdasarkan karyawan aktif (karyawan_all) secara aman
        try {
            app(\App\Services\InstrumentCalibrationService::class)->syncPicsFromActiveEmployees(false);
        } catch (\Throwable) {
            // Abaikan jika dijalankan di lingkungan tanpa koneksi ERP
        }
    }
}
