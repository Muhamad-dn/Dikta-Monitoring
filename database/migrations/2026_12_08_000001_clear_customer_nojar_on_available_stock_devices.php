<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        $stockStatuses = ['tersedia_hb_jkt', 'tersedia_hb_ckr', 'tersedia_pt', 'tersedia_hb_dikta'];

        $stockDeviceIds = DB::table('devices')
            ->whereIn('stock_status', $stockStatuses)
            ->pluck('id');

        if ($stockDeviceIds->isNotEmpty()) {
            DB::table('devices')
                ->whereIn('id', $stockDeviceIds)
                ->update([
                    'current_technician_id' => null,
                    'nojar' => null,
                    'customer_name' => null,
                    'address' => null,
                    'activity' => null,
                ]);

            DB::table('work_orders')
                ->whereIn('device_id', $stockDeviceIds)
                ->whereNotIn('status', ['selesai', 'terinstal'])
                ->update([
                    'status' => 'selesai',
                    'completion_time' => now(),
                    'status_notes' => 'Pembersihan otomatis data alokasi perangkat yang telah kembali ke Stok HB.',
                ]);
        }
    }

    public function down()
    {
        // Data cleanup is one-way
    }
};
