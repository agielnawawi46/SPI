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
     * Privileged roles (kspi, auditor, direktur, komisaris, admin) are restricted strictly to Admin provisioning.
     */
    protected function getSelectableRoles(): Collection
    {
        $orderedNames = User::SELF_SELECTABLE_ROLES;
        $rolesByName = Role::whereIn('name', $orderedNames)->get()->keyBy('name');

        return collect($orderedNames)
            ->map(fn (string $name) => $rolesByName->get($name))
            ->filter()
            ->values();
    }

    /**
     * Official Auditee departments selectable during self-onboarding (excludes internal SPI and LAIN/other).
     */
    protected function getSelectableDepartments(): Collection
    {
        return Department::getStructuredForSelector()
            ->reject(fn ($dept) => in_array($dept['level'], ['kspi', 'auditor', 'other'], true) || ($dept['code'] ?? '') === 'LAIN')
            ->values();
    }

    /**
     * Display the profile completion onboarding form.
     */
    public function show(): View|RedirectResponse
    {
        $user = Auth::user();

        // Admin-provisioned or already-completed users go straight to dashboard
        if ($user->isProfileComplete()) {
            return redirect()->route('dashboard');
        }

        $roles = $this->getSelectableRoles();
        $departments = $this->getSelectableDepartments();
        $initialRole = in_array($user->roles->first()?->name, User::SELF_SELECTABLE_ROLES, true)
            ? (string) $user->roles->first()?->name
            : '';

        return view('auth.complete-profile', compact('user', 'roles', 'departments', 'initialRole'));
    }

    /**
     * Save the completed profile data.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        if ($user->isProfileComplete()) {
            return redirect()->route('dashboard');
        }

        $allowedRoleNames = $this->getSelectableRoles()->pluck('name')->all();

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
            'department_id' => [
                'required',
                Rule::exists('departments', 'id')->where(
                    fn ($q) => $q->where('is_active', true)
                        ->whereNotIn('level', ['kspi', 'auditor', 'other'])
                        ->where('code', '!=', 'LAIN')
                ),
            ],
            'position' => [
                'nullable',
                'string',
                'max:150',
            ],
        ];

        $validated = $request->validate($rules, [
            'nip.required'           => 'Nomor Induk Pegawai (NIP) wajib diisi.',
            'nip.unique'             => 'NIP tersebut sudah digunakan oleh pengguna lain.',
            'role.required'          => 'Silakan pilih Role / Peran Auditee Anda terlebih dahulu.',
            'role.in'                => 'Role Admin, Auditor, KSPI, Komisaris, dan Direktur hanya dapat didaftarkan oleh Administrator.',
            'department_id.required' => 'Silakan pilih Bidang / Departemen resmi sesuai Role Anda.',
            'department_id.exists'   => 'Bidang / Departemen yang dipilih tidak valid atau bukan bidang Auditee resmi.',
        ]);

        $departmentId = (int) $validated['department_id'];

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
