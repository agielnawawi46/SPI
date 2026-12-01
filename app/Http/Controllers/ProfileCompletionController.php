<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class ProfileCompletionController extends Controller
{
    /**
     * Roles selectable during self-onboarding.
     * Privileged roles (kspi, auditor, direktur, komisaris, admin) are locked to pre-provisioned admins/users only.
     */
    protected function getSelectableRoles(User $user): Collection
    {
        if ($user->hasAnyRole(User::PRIVILEGED_ROLES)) {
            $assignedRole = $user->roles->first()?->name;
            $orderedNames = $assignedRole ? [$assignedRole] : [];
        } else {
            $orderedNames = User::SELF_SELECTABLE_ROLES;
        }

        $rolesByName = Role::whereIn('name', $orderedNames)->get()->keyBy('name');

        return collect($orderedNames)
            ->map(fn (string $name) => $rolesByName->get($name))
            ->filter()
            ->values();
    }

    /**
     * Display the profile completion onboarding form.
     */
    public function show(): View|RedirectResponse
    {
        $user = Auth::user();

        // If already completed, go directly to dashboard
        if ($user->isProfileComplete()) {
            return redirect()->route('dashboard');
        }

        $roles = $this->getSelectableRoles($user);
        $departments = Department::getStructuredForSelector()
            ->reject(fn ($dept) => in_array($dept['level'], ['kspi', 'auditor'], true))
            ->values();
        $lainDeptId = Department::where('code', 'LAIN')->first()?->id ?? 8;
        $isRoleLocked = $user->hasAnyRole(User::PRIVILEGED_ROLES);

        // Pre-select existing role if pre-configured by Admin with a privileged role or department
        $initialRole = ($isRoleLocked || !empty($user->department_id))
            ? ($user->roles->first()?->name ?? '')
            : '';

        return view('auth.complete-profile', compact('user', 'roles', 'departments', 'initialRole', 'lainDeptId', 'isRoleLocked'));
    }

    /**
     * Save the completed profile data.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $allowedRoleNames = $this->getSelectableRoles($user)->pluck('name')->all();
        $selectedRole = strtolower(trim((string) $request->input('role', '')));
        $isAutoOrStandaloneDept = in_array($selectedRole, User::STANDALONE_OR_AUTO_DEPT_ROLES, true);
        $lainDept = Department::where('code', 'LAIN')->first();

        $rules = [
            'nip' => [
                'required',
                'string',
                'max:50',
                Rule::unique('users', 'nip')->ignore($user->id),
            ],
            'role' => [
                'required',
                'string',
                Rule::in($allowedRoleNames),
            ],
            'department_id' => $isAutoOrStandaloneDept
                ? ['nullable']
                : [
                    'required',
                    Rule::exists('departments', 'id')->where(fn ($q) => $q->whereNotIn('level', ['kspi', 'auditor'])),
                ],
            'custom_department' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(
                    fn () => !$isAutoOrStandaloneDept
                        && $lainDept
                        && (string) $request->input('department_id') === (string) $lainDept->id
                ),
            ],
            'position' => [
                'nullable',
                'string',
                'max:150',
            ],
        ];

        $validated = $request->validate($rules, [
            'nip.required'               => 'Nomor Induk Pegawai (NIP) wajib diisi.',
            'nip.unique'                 => 'NIP tersebut sudah digunakan oleh pengguna lain.',
            'role.required'              => 'Silakan pilih Role / Peran Anda terlebih dahulu.',
            'role.in'                    => 'Role yang dipilih tidak valid atau memerlukan penetapan Administrator.',
            'department_id.required'     => 'Silakan pilih Bidang / Departemen sesuai Role Anda.',
            'department_id.exists'       => 'Bidang / Departemen yang dipilih tidak valid.',
            'custom_department.required' => 'Silakan masukkan nama bidang / unit kerja baru.',
        ]);

        $departmentId = User::resolveOrCreateDepartment(
            $validated['role'],
            $validated['department_id'] ?? null,
            $validated['custom_department'] ?? null
        );

        DB::transaction(function () use ($user, $validated, $departmentId) {
            $user->update([
                'nip'           => trim($validated['nip']),
                'department_id' => $departmentId,
                'position'      => !empty($validated['position']) ? trim($validated['position']) : null,
            ]);

            $user->syncRoles([$validated['role']]);
        });

        // Record Audit Log safely
        try {
            AuditLog::create([
                'user_id'        => $user->id,
                'action'         => 'update',
                'description'    => "User melengkapi profil identitas mandiri (NIP: {$validated['nip']}, Role: {$validated['role']})",
                'auditable_type' => get_class($user),
                'auditable_id'   => $user->id,
                'ip_address'     => $request->ip(),
                'user_agent'     => substr($request->userAgent() ?? '', 0, 500),
                'url'            => substr($request->url(), 0, 255),
            ]);
        } catch (\Throwable $e) {}

        return redirect()->route('dashboard')->with(
            'success',
            'Profil Anda berhasil dilengkapi! Selamat datang di Sistem Informasi Manajemen Audit & Kepatuhan.'
        );
    }
}
