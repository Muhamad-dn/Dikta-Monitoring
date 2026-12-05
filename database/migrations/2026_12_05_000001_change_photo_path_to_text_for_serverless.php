<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE work_order_evidence ALTER COLUMN photo_path TYPE TEXT');
            DB::statement('ALTER TABLE device_histories ALTER COLUMN photo_path TYPE TEXT');
        }
    }

    public function down()
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE work_order_evidence ALTER COLUMN photo_path TYPE VARCHAR(255)');
            DB::statement('ALTER TABLE device_histories ALTER COLUMN photo_path TYPE VARCHAR(255)');
        }
    }
};
