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
        $response->assertDontSee('name="custom_department"', false);
        $response->assertDontSee('lainDeptId', false);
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

        foreach (['SPI', 'ST_AUDIT'] as $spiCode) {
            $spiDept = Department::where('code', $spiCode)->firstOrFail();

            $this->actingAs($user)
                ->post(route('profile.complete.store'), [
                    'nip' => 'PEB-9099',
                    'role' => 'staff',
                    'department_id' => $spiDept->id,
                ])
                ->assertSessionHasErrors('department_id');
        }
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

    public function test_admin_provisioned_privileged_and_auditee_users_can_enter_dashboard_directly_without_nip(): void
    {
        $spiDept = Department::where('code', 'SPI')->firstOrFail();
        $auditDept = Department::where('code', 'ST_AUDIT')->firstOrFail();
        $keuDept = Department::where('code', 'KEU')->firstOrFail();
        $kapDept = Department::where('code', 'ST_KAP')->firstOrFail();

        $admin = User::create([
            'name' => 'Admin Pembuat',
            'email' => 'admin.maker@peb.co.id',
            'nip' => 'ADM-001',
            'is_active' => true,
        ]);
        $admin->assignRole('admin');
        $this->assertTrue($admin->isProfileComplete());

        $privilegedCases = [
            ['email' => 'Admin.Kedua@PEB.CO.ID', 'role' => 'admin', 'expected_dept' => null],
            ['email' => 'Auditor.Baru@peb.co.id', 'role' => 'auditor', 'expected_dept' => $auditDept->id],
            ['email' => 'KSPI.Baru@peb.co.id', 'role' => 'kspi', 'expected_dept' => $spiDept->id],
            ['email' => 'Komisaris.Baru@peb.co.id', 'role' => 'komisaris', 'expected_dept' => null],
            ['email' => 'Direktur.Baru@peb.co.id', 'role' => 'direktur', 'expected_dept' => null],
        ];

        foreach ($privilegedCases as $case) {
            $this->actingAs($admin)
                ->post(route('admin.users.store'), [
                    'name' => 'User ' . $case['role'],
                    'email' => $case['email'],
                    'role' => $case['role'],
                    'auth_via_google' => '1',
                    'department_id' => $keuDept->id,
                    'is_active' => '1',
                ])
                ->assertRedirect(route('admin.users.index'));

            $created = User::where('email', strtolower($case['email']))->firstOrFail();
            $this->assertSame($case['expected_dept'], $created->department_id);
            $this->assertNull($created->nip);
            $this->assertTrue($created->isProfileComplete());

            // Admin-provisioned privileged user enters Dashboard directly without NIP
            $this->actingAs($created)
                ->get(route('dashboard'))
                ->assertStatus(200);

            // Visiting /complete-profile redirects straight back to dashboard
            $this->actingAs($created)
                ->get(route('profile.complete'))
                ->assertRedirect(route('dashboard'));

            // Cannot tamper role or department via direct POST /complete-profile
            $this->actingAs($created)
                ->post(route('profile.complete.store'), [
                    'nip' => 'HACK-001',
                    'role' => 'staff',
                    'department_id' => $kapDept->id,
                ])
                ->assertRedirect(route('dashboard'));

            $this->assertTrue($created->fresh()->hasRole($case['role']));
        }

        // Pre-provisioned Auditee created by Admin with department (even without NIP) also enters dashboard directly
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Staff Admin Created',
                'email' => 'staff.pre@peb.co.id',
                'role' => 'staff',
                'auth_via_google' => '1',
                'department_id' => $kapDept->id,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $staffPre = User::where('email', 'staff.pre@peb.co.id')->firstOrFail();
        $this->assertTrue($staffPre->isProfileComplete());
        $this->actingAs($staffPre)->get(route('dashboard'))->assertStatus(200);

        // Admin updating an existing Auditee user to Auditor auto-resolves ST_AUDIT; updating to Admin clears to null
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

    public function test_self_onboarding_user_cannot_select_lain_or_create_custom_department(): void
    {
        $user = User::create([
            'name' => 'Pegawai Baru',
            'email' => 'khusus@peb.co.id',
            'is_active' => true,
        ]);

        $lainDept = Department::where('code', 'LAIN')->firstOrFail();

        $this->actingAs($user)
            ->post(route('profile.complete.store'), [
                'nip' => 'PEB-9005',
                'role' => 'staff',
                'department_id' => $lainDept->id,
                'custom_department' => 'Direktur Palsu',
            ])
            ->assertSessionHasErrors('department_id');

        $this->assertDatabaseMissing('departments', ['name' => 'Direktur Palsu']);
        $this->assertFalse($user->fresh()->isProfileComplete());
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
