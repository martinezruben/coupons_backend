<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Cobros de cupones» sale del menú y su lugar es «Transacciones por localidad»: quien podía ver los cobros (por rol o
 * de forma directa) conserva el acceso a la pantalla que los reemplaza en el menú.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $old = DB::table('permissions')->where('name', 'coupon_transactions.view')->where('guard_name', 'admin')->value('id');
        if (! $old) {
            return;
        }
        $new = DB::table('permissions')->where('name', 'coupon_location_transactions.view')->where('guard_name', 'admin')->value('id')
            ?? DB::table('permissions')->insertGetId(['name' => 'coupon_location_transactions.view', 'guard_name' => 'admin', 'created_at' => now(), 'updated_at' => now()]);

        foreach (DB::table('role_has_permissions')->where('permission_id', $old)->pluck('role_id') as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $new, 'role_id' => $roleId]);
        }
        foreach (DB::table('model_has_permissions')->where('permission_id', $old)->get() as $row) {
            DB::table('model_has_permissions')->insertOrIgnore(['permission_id' => $new, 'model_type' => $row->model_type, 'model_id' => $row->model_id]);
        }
    }

    public function down(): void
    {
        // Intencionalmente vacío.
    }
};
