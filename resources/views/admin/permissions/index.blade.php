@extends('layouts.admin')

@section('title', 'Quản lý phân quyền | Stationery Store')
@section('page-heading', 'Phân quyền')

@section('content')
<div class="container-fluid px-0">
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">HỆ THỐNG & PHÂN QUYỀN</span>
            <h1>Phân quyền</h1>
            <p>Thiết lập quyền cho quản trị viên giới hạn và nhân viên.</p>
        </div>
    </div>
    @if (session('status'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5 align-middle"></i>
            <span>{{ session('status') }}</span>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="admin-panel">
        <form action="{{ route('admin.permissions.update') }}" method="POST">
            @csrf

                    <!-- Bảng Ma Trận -->
                    <div class="table-responsive">
                        <table class="table admin-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 46%;" class="ps-3">Phân quyền</th>
                                    <th style="width: 18%;" class="text-center">
                                        Admin toàn quyền
                                        <small class="d-block text-secondary fw-normal">(Admin)</small>
                                    </th>
                                    <th style="width: 18%;" class="text-center">
                                        Admin giới hạn
                                        <small class="d-block text-secondary fw-normal">(Admin limited)</small>
                                    </th>
                                    <th style="width: 18%;" class="text-center">
                                        Nhân viên
                                        <small class="d-block text-secondary fw-normal">(Staff)</small>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($permissions as $permission)
                                    @php
                                        $limitedAdminHasPerm = $limitedAdminRole && $limitedAdminRole->permissions->contains('id', $permission->id);
                                        $staffHasPerm = $staffRole && $staffRole->permissions->contains('id', $permission->id);
                                    @endphp
                                    <tr class="border-bottom">
                                        <!-- Cột Phân quyền: Tên in đậm + Mô tả xám bên dưới -->
                                        <td class="ps-3 py-3">
                                            <div class="fw-bold text-dark mb-1 fs-6">
                                                {{ $permission->name }}
                                            </div>
                                            <div class="text-secondary small" style="font-size: 0.85rem;">
                                                {{ $permission->description }}
                                            </div>
                                        </td>

                                        <td class="text-center py-3">
                                            <span class="perm-checkbox-admin" title="Admin toàn quyền luôn có tất cả quyền"></span>
                                        </td>

                                        <td class="text-center py-3">
                                            @if ($limitedAdminRole)
                                                <input
                                                    type="checkbox"
                                                    class="perm-checkbox"
                                                    name="matrix[{{ $limitedAdminRole->id }}][]"
                                                    value="{{ $permission->id }}"
                                                    @checked($limitedAdminHasPerm)
                                                    title="Bật/Tắt quyền cho Admin giới hạn"
                                                >
                                            @endif
                                        </td>

                                        <td class="text-center py-3">
                                            @if ($staffRole)
                                                <input
                                                    type="checkbox"
                                                    class="perm-checkbox"
                                                    name="matrix[{{ $staffRole->id }}][]"
                                                    value="{{ $permission->id }}"
                                                    @checked($staffHasPerm)
                                                    title="Bật/Tắt quyền cho Nhân viên"
                                                >
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

            <div class="d-flex justify-content-end px-3 py-3 border-top">
                <button type="submit" class="btn btn-primary admin-save-button">
                    <i class="bi bi-check2-circle me-1"></i>Lưu phân quyền
                </button>
            </div>
        </form>
        </div>
</div>
@endsection
