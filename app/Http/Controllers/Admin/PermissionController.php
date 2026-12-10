<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PermissionController extends Controller
{
    public function index(): View
    {
        $permissions = Permission::query()
            ->orderBy('sort_order')
            ->get();

        $roles = Role::query()
            ->whereIn('name', ['ADMIN', 'ADMIN_LIMITED', 'STAFF'])
            ->with('permissions:id')
            ->get()
            ->keyBy('name');

        return view('admin.permissions.index', [
            'permissions' => $permissions,
            'roles' => $roles,
            'adminRole' => $roles->get('ADMIN'),
            'limitedAdminRole' => $roles->get('ADMIN_LIMITED'),
            'staffRole' => $roles->get('STAFF'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'matrix' => ['nullable', 'array'],
            'matrix.*' => ['array'],
            'matrix.*.*' => ['required', 'integer', 'distinct', Rule::exists('permissions', 'id')],
        ]);
        $matrix = $validated['matrix'] ?? [];

        $roles = Role::query()->whereIn('name', ['ADMIN', 'ADMIN_LIMITED', 'STAFF', 'CUSTOMER'])->get();
        $allPermissionIds = Permission::query()->pluck('id')->all();

        DB::transaction(function () use ($roles, $allPermissionIds, $matrix): void {
            foreach ($roles as $role) {
                if ($role->name === 'ADMIN') {
                    $role->permissions()->sync($allPermissionIds);
                } elseif (in_array($role->name, ['ADMIN_LIMITED', 'STAFF'], true)) {
                    $role->permissions()->sync(array_map('intval', $matrix[$role->id] ?? []));
                } else {
                    $role->permissions()->sync([]);
                }
            }
        });

        return back()->with('status', 'Đã lưu cấu hình phân quyền cho các vai trò thành công.');
    }
}
