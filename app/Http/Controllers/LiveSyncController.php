<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class LiveSyncController extends Controller
{
    public function version()
    {
        $dev = DB::table('devices')->selectRaw('count(*) as c, max(updated_at) as m')->first();
        $wo = DB::table('work_orders')->selectRaw('count(*) as c, max(updated_at) as m')->first();
        $hist = DB::table('device_histories')->selectRaw('count(*) as c, max(id) as m')->first();
        $unread = 0;

        if (auth()->check() && in_array(auth()->user()->role, ['admin', 'koordinator'])) {
            try {
                $unread = DB::table('admin_notifications')->where('is_read', false)->count();
            } catch (\Throwable $e) {
                $unread = 0;
            }
        }

        $rawSignature = implode('|', [
            $dev->c ?? 0,
            $dev->m ?? '',
            $wo->c ?? 0,
            $wo->m ?? '',
            $hist->c ?? 0,
            $hist->m ?? 0,
            $unread,
        ]);

        return response()->json([
            'version' => md5($rawSignature),
            'unread_notifications' => (int) $unread,
        ]);
    }
}
