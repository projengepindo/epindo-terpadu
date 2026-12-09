<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\OperatorEntry;
use App\Models\Part;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $operatorIfd;

    private User $headIfd;

    private User $headFin;

    private Department $deptIfd;

    private Part $part;

    protected function setUp(): void
    {
        parent::setUp();

        $divisionMnt = Division::create(['code' => 'MNT', 'name' => 'Divisi Maintenance', 'sort_order' => 1]);
        $divisionAdm = Division::create(['code' => 'ADM', 'name' => 'Divisi Administrasi', 'sort_order' => 2]);

        $this->deptIfd = Department::create([
            'division_id' => $divisionMnt->id,
            'code' => 'IFD',
            'name' => 'Incoming, FG & Delivery',
            'sort_order' => 1,
        ]);

        $deptFin = Department::create([
            'division_id' => $divisionAdm->id,
            'code' => 'FIN',
            'name' => 'Finance & Accounting',
            'sort_order' => 1,
        ]);

        $this->superAdmin = $this->makeUser('Super Admin', 'super@test.local', Role::SuperAdmin);
        $this->operatorIfd = $this->makeUser('Operator IFD', 'operator.ifd@test.local', Role::Staff, $this->deptIfd->id);
        $this->headIfd = $this->makeUser('Kepala IFD', 'head.ifd@test.local', Role::DepartmentHead, $this->deptIfd->id);
        $this->headFin = $this->makeUser('Kepala FIN', 'head.fin@test.local', Role::DepartmentHead, $deptFin->id);

        $this->part = Part::create([
            'code' => 'DUMMY-P001',
            'name' => 'Part Uji',
            'dm2_per_unit' => 2.5,
            'status' => 'continue',
            'is_active' => true,
        ]);

        ProductionLine::create([
            'code' => 'PZ6',
            'name' => 'Line PZ6',
            'erp_code' => 'PZ6',
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    private function makeUser(string $name, string $email, Role $role, ?int $departmentId = null): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'department_id' => $departmentId,
            'is_active' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function incomingPayload(array $overrides = []): array
    {
        return array_merge([
            'entry_date' => now()->toDateString(),
            'customer_name' => 'PT Customer Uji',
            'customer_sj_number' => 'SJ-CUST-001',
            'part_code' => $this->part->code,
            'line_code' => 'PZ6',
            'quantity_units' => 10,
            'dm2_per_unit' => 2.5,
            'total_dm2' => 25,
            'material_condition' => 'Baik',
            'notes' => 'Material diterima lengkap.',
        ], $overrides);
    }

    public function test_operator_input_is_saved_and_locked(): void
    {
        $response = $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();

        $response->assertRedirect(route('operator.show', ['incoming', $entry]));

        $this->assertSame('incoming', $entry->section);
        $this->assertSame($this->operatorIfd->id, $entry->created_by);
        $this->assertSame($this->deptIfd->id, $entry->department_id);
        $this->assertNotNull($entry->locked_at);
        $this->assertNotNull($entry->locked_by);
        $this->assertTrue($entry->isLocked());
        $this->assertSame('PT Customer Uji', $entry->data['customer_name']);
        $this->assertStringStartsWith('OP-INC-', $entry->reference);
    }

    public function test_operator_cannot_edit_own_locked_entry(): void
    {
        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();

        $this->actingAs($this->operatorIfd)
            ->get(route('operator.edit', ['incoming', $entry]))
            ->assertForbidden();

        $this->actingAs($this->operatorIfd)
            ->put(route('operator.update', ['incoming', $entry]), $this->incomingPayload([
                'customer_name' => 'Diubah Operator',
                'edit_reason' => 'Mencoba mengubah data sendiri tanpa izin.',
            ]))
            ->assertForbidden();

        $this->assertSame('PT Customer Uji', $entry->fresh()->data['customer_name']);
        $this->assertSame(0, $entry->fresh()->edit_count);
    }

    public function test_department_head_can_edit_with_reason_and_revision_is_recorded(): void
    {
        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();
        $reason = 'Koreksi jumlah unit karena salah input pada surat jalan customer.';

        $this->actingAs($this->headIfd)
            ->put(route('operator.update', ['incoming', $entry]), $this->incomingPayload([
                'quantity_units' => 12,
                'total_dm2' => 30,
                'edit_reason' => $reason,
            ]))
            ->assertRedirect(route('operator.show', ['incoming', $entry]));

        $entry->refresh();

        $this->assertSame('12', (string) $entry->data['quantity_units']);
        $this->assertSame($this->headIfd->id, $entry->last_edited_by);
        $this->assertSame($reason, $entry->last_edit_reason);
        $this->assertSame(1, $entry->edit_count);

        $this->assertDatabaseHas('operator_entry_revisions', [
            'operator_entry_id' => $entry->id,
            'edited_by' => $this->headIfd->id,
            'reason' => $reason,
        ]);

        $revision = $entry->revisions()->first();
        $this->assertSame('10', (string) $revision->old_data['quantity_units']);
        $this->assertSame('12', (string) $revision->new_data['quantity_units']);
    }

    public function test_edit_reason_is_required(): void
    {
        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();

        $this->actingAs($this->headIfd)
            ->put(route('operator.update', ['incoming', $entry]), $this->incomingPayload([
                'edit_reason' => '',
            ]))
            ->assertSessionHasErrors('edit_reason');

        $this->assertSame(0, $entry->fresh()->edit_count);
        $this->assertDatabaseCount('operator_entry_revisions', 0);
    }

    public function test_department_head_of_other_department_cannot_edit(): void
    {
        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();

        $this->actingAs($this->headFin)
            ->get(route('operator.edit', ['incoming', $entry]))
            ->assertForbidden();

        $this->actingAs($this->headFin)
            ->put(route('operator.update', ['incoming', $entry]), $this->incomingPayload([
                'edit_reason' => 'Mencoba mengubah data departemen lain.',
            ]))
            ->assertForbidden();
    }

    public function test_super_admin_can_edit_with_reason(): void
    {
        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();

        $this->actingAs($this->superAdmin)
            ->put(route('operator.update', ['incoming', $entry]), $this->incomingPayload([
                'customer_name' => 'PT Customer Revisi',
                'edit_reason' => 'Penyesuaian nama customer sesuai dokumen asli.',
            ]))
            ->assertRedirect();

        $this->assertSame('PT Customer Revisi', $entry->fresh()->data['customer_name']);
        $this->assertSame(1, $entry->fresh()->edit_count);
    }

    public function test_operator_cannot_create_outside_own_department_section(): void
    {
        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'invoice'), [
                'entry_date' => now()->toDateString(),
                'invoice_number' => 'INV-001',
                'customer_name' => 'PT Customer Uji',
                'sj_number' => 'SJ-001',
                'dpp' => 1000,
                'ppn' => 110,
                'total_amount' => 1110,
                'due_date' => now()->addDays(14)->toDateString(),
                'notes' => 'Tes akses.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('operator_entries', 0);
    }

    public function test_operator_can_only_see_own_entries(): void
    {
        $otherOperator = $this->makeUser('Operator Lain', 'operator.lain@test.local', Role::Staff, $this->deptIfd->id);

        $this->actingAs($this->operatorIfd)
            ->post(route('operator.store', 'incoming'), $this->incomingPayload());

        $entry = OperatorEntry::firstOrFail();

        $this->actingAs($otherOperator)
            ->get(route('operator.show', ['incoming', $entry]))
            ->assertForbidden();

        $this->actingAs($this->headIfd)
            ->get(route('operator.show', ['incoming', $entry]))
            ->assertOk()
            ->assertSee($entry->reference)
            ->assertSee('Terkunci');
    }

    public function test_operator_index_lists_all_sections_and_forms_render(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('operator.index'))
            ->assertOk()
            ->assertSee('Form Operator')
            ->assertSee('Incoming')
            ->assertSee('Invoice');

        $this->actingAs($this->superAdmin)
            ->get(route('operator.create', 'incoming'))
            ->assertOk()
            ->assertSee('Simpan &amp; Kunci Data', false)
            ->assertSee('name="customer_name"', false);
    }
}
