<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(DepartmentSeeder::class);
    }

    public function test_incomplete_user_is_redirected_to_complete_profile_and_only_sees_auditee_roles(): void
    {
        $user = User::create([
            'name' => 'Pegawai Baru',
            'email' => 'pegawai.baru@peb.co.id',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('profile.complete'));

        $response = $this->actingAs($user)->get(route('profile.complete'));
        $response->assertStatus(200);
        $response->assertSee('Pilih Role terlebih dahulu');
        $response->assertSee('Wajib Role');
        $response->assertSee('Manager (Kepala Bidang / Divisi)');
        $response->assertSee('Assistant Manager (Kepala Sub-Bidang)');
        $response->assertSee('Staff (Auditee Unit Kerja)');
        $response->assertDontSee('value="kspi"', false);
        $response->assertDontSee('value="auditor"', false);
        $response->assertDontSee('value="direktur"', false);
        $response->assertDontSee('value="komisaris"', false);
        $response->assertDontSee('value="admin"', false);
    }

    public function test_self_onboarding_user_cannot_self_assign_privileged_roles(): void
    {
        $user = User::create([
            'name' => 'Pegawai Biasa',
            'email' => 'biasa@peb.co.id',
            'is_active' => true,
        ]);

        $dept = Department::where('code', 'ST_KAP')->first();

        foreach (['admin', 'kspi', 'auditor', 'direktur', 'komisaris'] as $privilegedRole) {
            $this->actingAs($user)
                ->post(route('profile.complete.store'), [
                    'nip' => 'PEB-9001',
                    'role' => $privilegedRole,
                    'department_id' => $dept->id,
                ])
                ->assertSessionHasErrors('role');

            $this->assertFalse($user->fresh()->hasRole($privilegedRole));
        }
    }

    public function test_auditee_cannot_select_internal_spi_department(): void
    {
        $user = User::create([
            'name' => 'Pegawai Nakal',
            'email' => 'nakal@peb.co.id',
            'is_active' => true,
        ]);

        $spiDept = Department::where('code', 'SPI')->first();

        $this->actingAs($user)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9099',
                'role' => 'staff',
                'department_id' => $spiDept->id,
            ])
            ->assertSessionHasErrors('department_id');
    }

    public function test_non_standalone_role_requires_department(): void
    {
        $user = User::create([
            'name' => 'Pegawai Staff',
            'email' => 'staff.baru@peb.co.id',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9002',
                'role' => 'staff',
                'department_id' => '',
            ])
            ->assertSessionHasErrors('department_id');
    }

    public function test_user_can_complete_profile_with_role_and_department(): void
    {
        $user = User::create([
            'name' => 'Manager Baru',
            'email' => 'manager.baru@peb.co.id',
            'is_active' => true,
        ]);

        $keuDept = Department::where('code', 'KEU')->first();

        $this->actingAs($user)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9003',
                'role' => 'manager',
                'department_id' => $keuDept->id,
                'position' => 'Manager Keuangan',
            ])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertEquals('PEB-9003', $user->nip);
        $this->assertEquals($keuDept->id, $user->department_id);
        $this->assertEquals('Manager Keuangan', $user->position);
        $this->assertTrue($user->hasRole('manager'));
        $this->assertTrue($user->isProfileComplete());
    }

    public function test_pre_provisioned_privileged_users_have_locked_role_and_automatic_department(): void
    {
        $spiDept = Department::where('code', 'SPI')->first();
        $auditDept = Department::where('code', 'ST_AUDIT')->first();

        // 1. Pre-provisioned Auditor (only missing NIP) sees locked role and gets ST_AUDIT automatically
        $auditor = User::create([
            'name' => 'Auditor Pre',
            'email' => 'auditor.pre@peb.co.id',
            'is_active' => true,
        ]);
        $auditor->assignRole('auditor');

        $this->actingAs($auditor)
            ->get(route('profile.complete'))
            ->assertStatus(200)
            ->assertSee('Ditetapkan Admin');

        // Cannot tamper role to kspi
        $this->actingAs($auditor)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9004',
                'role' => 'kspi',
            ])
            ->assertSessionHasErrors('role');

        // Valid submit with locked role auto-assigns ST_AUDIT without needing department_id input
        $this->actingAs($auditor)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9004',
                'role' => 'auditor',
                'department_id' => '',
            ])
            ->assertRedirect(route('dashboard'));

        $auditor->refresh();
        $this->assertEquals('PEB-9004', $auditor->nip);
        $this->assertEquals($auditDept->id, $auditor->department_id);
        $this->assertTrue($auditor->isProfileComplete());

        // 2. Pre-provisioned Direktur completes NIP with null department_id
        $direktur = User::create([
            'name' => 'Direktur Pre',
            'email' => 'direktur.pre@peb.co.id',
            'is_active' => true,
        ]);
        $direktur->assignRole('direktur');

        $this->actingAs($direktur)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9006',
                'role' => 'direktur',
                'department_id' => '',
                'position' => 'Direktur Utama',
            ])
            ->assertRedirect(route('dashboard'));

        $direktur->refresh();
        $this->assertEquals('PEB-9006', $direktur->nip);
        $this->assertNull($direktur->department_id);
        $this->assertTrue($direktur->hasRole('direktur'));
        $this->assertTrue($direktur->isProfileComplete());

        // Visiting complete-profile again should redirect straight to dashboard (no loop)
        $this->actingAs($direktur)
            ->get(route('profile.complete'))
            ->assertRedirect(route('dashboard'));

        // 3. Admin creating KSPI, Auditor, and Admin users doesn't need manual department selection
        $admin = User::create([
            'name' => 'Admin Pembuat',
            'email' => 'admin.maker@peb.co.id',
            'nip' => 'ADM-001',
            'is_active' => true,
        ]);
        $admin->assignRole('admin');
        $this->assertTrue($admin->isProfileComplete());

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'KSPI Baru',
                'email' => 'kspi.baru@peb.co.id',
                'role' => 'kspi',
                'auth_via_google' => '1',
                'department_id' => '',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'kspi.baru@peb.co.id',
            'department_id' => $spiDept->id,
        ]);

        // Admin creating Auditor & Admin without department_id auto-resolves ST_AUDIT and null
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Auditor Baru',
                'email' => 'auditor.baru@peb.co.id',
                'role' => 'auditor',
                'auth_via_google' => '1',
                'department_id' => '',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'auditor.baru@peb.co.id',
            'department_id' => $auditDept->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Admin Kedua',
                'email' => 'admin.kedua@peb.co.id',
                'role' => 'admin',
                'auth_via_google' => '1',
                'department_id' => $spiDept->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'admin.kedua@peb.co.id',
            'department_id' => null,
        ]);

        // Admin updating an existing Auditee user to Auditor auto-resolves ST_AUDIT; updating to Admin clears to null
        $keuDept = Department::where('code', 'KEU')->first();
        $promotedUser = User::create([
            'name' => 'Staff Promoted',
            'email' => 'promoted@peb.co.id',
            'nip' => 'EMP-777',
            'department_id' => $keuDept->id,
            'is_active' => true,
        ]);
        $promotedUser->assignRole('staff');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $promotedUser), [
                'name' => 'Staff Promoted',
                'email' => 'promoted@peb.co.id',
                'nip' => 'EMP-777',
                'role' => 'auditor',
                'department_id' => '',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertEquals($auditDept->id, $promotedUser->fresh()->department_id);
        $this->assertTrue($promotedUser->fresh()->hasRole('auditor'));

        $this->actingAs($admin)
            ->put(route('admin.users.update', $promotedUser), [
                'name' => 'Staff Promoted',
                'email' => 'promoted@peb.co.id',
                'nip' => 'EMP-777',
                'role' => 'admin',
                'department_id' => $spiDept->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertNull($promotedUser->fresh()->department_id);
        $this->assertTrue($promotedUser->fresh()->hasRole('admin'));

        // Direct check on shared resolver used by CSV import and forms
        $this->assertEquals($spiDept->id, User::resolveDepartmentForRole('kspi'));
        $this->assertEquals($auditDept->id, User::resolveDepartmentForRole('auditor'));
        $this->assertNull(User::resolveDepartmentForRole('admin', $spiDept->id));
        $this->assertNull(User::resolveDepartmentForRole('direktur', $keuDept->id));
        $this->assertNull(User::resolveDepartmentForRole('komisaris', $keuDept->id));
        $this->assertEquals($keuDept->id, User::resolveDepartmentForRole('manager', $keuDept->id));
    }

    public function test_user_can_select_custom_department_via_lain(): void
    {
        $user = User::create([
            'name' => 'Pegawai Unit Khusus',
            'email' => 'khusus@peb.co.id',
            'is_active' => true,
        ]);

        $lainDept = Department::where('code', 'LAIN')->first();

        $this->actingAs($user)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9005',
                'role' => 'staff',
                'department_id' => $lainDept->id,
                'custom_department' => 'Unit Transformasi Digital',
            ])
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertTrue($user->hasRole('staff'));
        $this->assertNotNull($user->department);
        $this->assertEquals('Unit Transformasi Digital', $user->department->name);
        $this->assertTrue($user->isProfileComplete());
    }

    public function test_admin_user_create_and_edit_pages_still_load_structured_departments(): void
    {
        $spiDept = Department::where('code', 'SPI')->first();

        $admin = User::create([
            'name' => 'Admin SPI',
            'email' => 'admin.spi@peb.co.id',
            'password' => bcrypt('password'),
            'nip' => 'ADM-999',
            'department_id' => $spiDept->id,
            'is_active' => true,
        ]);
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertStatus(200)
            ->assertSee('Form Tambah User')
            ->assertSee('Pilih Role terlebih dahulu');

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $admin))
            ->assertStatus(200)
            ->assertSee('Form Edit User');
    }
}
