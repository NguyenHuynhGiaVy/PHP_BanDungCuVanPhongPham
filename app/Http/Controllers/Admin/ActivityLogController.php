<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless(
            $user->hasPermission('manage_products') || $user->hasPermission('manage_orders'),
            403,
        );

        return view('admin.activity-logs.index', [
            'activityLogs' => AdminActivityLog::query()
                ->with('user:id,full_name,email')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(30),
        ]);
    }
}
