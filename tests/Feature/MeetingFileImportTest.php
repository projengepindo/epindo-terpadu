<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\MeetingAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MeetingFileImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_mom_file_requires_creator_confirmation_before_saving(): void
    {
        Storage::fake('local');

        $user = User::factory()->create([
            'role' => Role::DepartmentHead,
            'is_active' => true,
        ]);

        $content = <<<TXT
Judul: Review Kualitas Line PZ6 Desember
Tanggal: 16/12/2026
Waktu: 09:00 - 11:00
Lokasi: Ruang Meeting Lt. 2
Pimpinan: Budi Santoso
Agenda:
Evaluasi kenaikan NG loading PZ6 dan kontrol pH chromate.
Ringkasan:
Perlu verifikasi pompa dosing dan pembersihan filter plating.
Peserta:
- Andi (Leader PZ6)
- Siti (QA)
Tindak Lanjut:
1. Kalibrasi pompa dosing chromate (PIC: Andi, Due: 20/12/2026)
2. Ganti cartridge filter plating No. 2 (PIC: Budi, Due: 22/12/2026)
TXT;

        $file = UploadedFile::fake()->createWithContent('mom_pz6_desember.txt', $content);

        // Tahap 1: Upload -> preview konfirmasi (belum masuk DB)
        $resPreview = $this->actingAs($user)->post(route('meetings.import-file.preview'), [
            'type' => 'meeting',
            'mom_file' => $file,
        ]);

        $resPreview->assertRedirect(route('meetings.import-file.confirm-form'));
        $this->assertDatabaseCount('meetings_audits', 0);

        // Halaman konfirmasi menampilkan hasil pembacaan file
        $resForm = $this->actingAs($user)->get(route('meetings.import-file.confirm-form'));
        $resForm->assertOk();
        $resForm->assertSee('Review Kualitas Line PZ6 Desember');
        $resForm->assertSee('Ruang Meeting Lt. 2');
        $resForm->assertSee('Konfirmasi Pembuat');

        // Tahap 2a: Submit tanpa centang konfirmasi pembuat -> ditolak
        $resUnconfirmed = $this->actingAs($user)->post(route('meetings.import-file.confirm'), [
            'type' => 'meeting',
            'title' => 'Review Kualitas Line PZ6 Desember',
            'meeting_date' => '2026-12-16',
        ]);
        $resUnconfirmed->assertSessionHasErrors('creator_confirmed');
        $this->assertDatabaseCount('meetings_audits', 0);

        // Tahap 2b: Submit dengan konfirmasi pembuat -> masuk DB + lampiran tersimpan
        $resConfirm = $this->actingAs($user)->post(route('meetings.import-file.confirm'), [
            'creator_confirmed' => '1',
            'type' => 'meeting',
            'title' => 'Review Kualitas Line PZ6 Desember (Terkonfirmasi)',
            'meeting_date' => '2026-12-16',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'location' => 'Ruang Meeting Lt. 2',
            'auditor_or_leader' => 'Budi Santoso',
            'agenda' => 'Evaluasi NG loading PZ6',
            'summary' => 'Verifikasi pompa dosing dan filter plating.',
            'attendees' => [
                ['name' => 'Andi', 'jabatan' => 'Leader PZ6'],
            ],
            'items' => [
                [
                    'topic_or_clause' => 'Pompa Dosing',
                    'category' => 'Tindak Lanjut',
                    'action_plan' => 'Kalibrasi pompa dosing chromate',
                    'pic_name' => 'Andi',
                    'due_date' => '2026-12-20',
                ],
            ],
        ]);

        $ma = MeetingAudit::first();
        $this->assertNotNull($ma);
        $resConfirm->assertRedirect(route('meetings.show', $ma));
        $this->assertSame('Review Kualitas Line PZ6 Desember (Terkonfirmasi)', $ma->title);
        $this->assertSame('mom_pz6_desember.txt', $ma->attachment_original_name);
        $this->assertNotNull($ma->attachment_path);
        $this->assertNotNull($ma->confirmed_by_creator_at);
        Storage::disk('local')->assertExists($ma->attachment_path);
        $this->assertCount(1, $ma->actionItems);

        // Lampiran dapat diunduh kembali
        $this->actingAs($user)
            ->get(route('meetings.attachment', $ma))
            ->assertOk();
    }
}
