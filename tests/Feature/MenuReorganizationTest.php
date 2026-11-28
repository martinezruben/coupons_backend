<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\AdminUser;
use App\Models\SecurityAlert;
use App\Support\AdminNavigation;
use App\Support\MenuStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MenuReorganizationTest extends TestCase
{
    use RefreshDatabase;

    private function super(): AdminUser
    {
        $a = AdminUser::factory()->create();
        $a->assignRole(Role::findOrCreate('super-admin', 'admin'));

        return $a;
    }

    private function admin(string ...$permissions): AdminUser
    {
        $a = AdminUser::factory()->create();
        foreach ($permissions as $p) {
            Permission::findOrCreate($p, 'admin');
        }
        $a->givePermissionTo($permissions);

        return $a;
    }

    public function test_the_default_menu_is_balanced_and_organised_by_task(): void
    {
        $groups = collect(MenuStructure::defaults())->keyBy('key');

        $this->assertSame(['operation', 'coupons', 'reports', 'infra', 'access', 'system'], $groups->keys()->all());
        foreach ($groups as $g) {
            $this->assertGreaterThanOrEqual(3, count($g['items']), $g['label']);
            $this->assertLessThanOrEqual(6, count($g['items']), $g['label']);
        }
        $refs = fn (string $k) => collect($groups[$k]['items'])->pluck('ref')->all();

        $this->assertEqualsCanonicalizing(['coupon-cash-close', 'coupon-location-transactions', 'coupon-security-alerts', 'coupon-adjustments', 'coupon-replacements'], $refs('operation'));
        $this->assertContains('customers', $refs('coupons'));
        $this->assertEqualsCanonicalizing(['coupon-reports', 'coupon-batch-report', 'coupon-customer-report'], $refs('reports'));
        $this->assertContains('android-users', $refs('infra'));
        $this->assertEqualsCanonicalizing(['admin-users', 'roles', 'rbac-matrix', 'rbac-users'], $refs('access'));
        $this->assertEqualsCanonicalizing(['audit-log', 'coupon-audit-logs', 'api-request-logs', 'system-settings', 'pulse', 'menu-editor'], $refs('system'));
        $this->assertNotContains('coupon-transactions', collect($groups)->pluck('items')->flatten(1)->pluck('ref')->all()); // lo reemplaza «Transacciones por localidad»

        // Todas las pantallas siguen en el menú: nada se perdió al reorganizar
        $this->assertSame(28, collect($groups)->pluck('items')->flatten(1)->count());
    }

    public function test_a_person_only_sees_the_groups_they_can_use(): void
    {
        // El menú dibuja solo los grupos con alguna pantalla permitida
        $nav = array_values(array_filter(AdminNavigation::groups($this->admin('coupon_cash_close.view')), fn ($g) => $g['items'] !== []));
        $this->assertSame(['Operación'], array_column($nav, 'label'));
        $this->assertSame(['Turnos'], array_column($nav[0]['items'], 'label'));
    }

    public function test_applying_the_recommended_organisation_keeps_what_was_customised(): void
    {
        $admin = $this->super();
        $this->actingAs($admin, 'admin');

        // Un menú guardado con la estructura anterior y personalizaciones
        DB::table('menu_items')->delete();
        DB::table('menu_groups')->delete();
        $old = [
            ['key' => 'customers', 'label' => 'Clientes', 'icon' => 'user-group', 'visible' => true, 'items' => [['kind' => 'screen', 'ref' => 'customers', 'label' => null, 'icon' => null, 'url' => null, 'permission' => null, 'new_tab' => false, 'visible' => true]]],
            ['key' => 'infra', 'label' => 'Infraestructura', 'icon' => 'building-office-2', 'visible' => true, 'items' => [
                ['kind' => 'screen', 'ref' => 'locations', 'label' => 'Sedes', 'icon' => 'map', 'url' => null, 'permission' => null, 'new_tab' => false, 'visible' => true],
                ['kind' => 'screen', 'ref' => 'licenses', 'label' => null, 'icon' => null, 'url' => null, 'permission' => null, 'new_tab' => false, 'visible' => false],
                ['kind' => 'link', 'ref' => null, 'label' => 'Manual', 'icon' => 'academic-cap', 'url' => 'https://ayuda.example.com/manual', 'permission' => null, 'new_tab' => true, 'visible' => true],
            ]],
            ['key' => 'ayuda', 'label' => 'Ayuda', 'icon' => 'light-bulb', 'visible' => true, 'items' => [
                ['kind' => 'link', 'ref' => null, 'label' => 'Soporte', 'icon' => 'envelope', 'url' => '/admin', 'permission' => null, 'new_tab' => false, 'visible' => true],
            ]],
        ];
        MenuStructure::saveStructure($old);

        $this->post(route('admin.menu.apply-recommended'))->assertRedirect(route('admin.menu.index'));

        $groups = collect(MenuStructure::load())->keyBy('key');
        $this->assertSame(['operation', 'coupons', 'reports', 'infra', 'access', 'system', 'ayuda'], $groups->keys()->all());
        $this->assertArrayNotHasKey('customers', $groups->all());   // Clientes ya no es un grupo
        $this->assertContains('customers', collect($groups['coupons']['items'])->pluck('ref')->all());

        $infra = collect($groups['infra']['items']);
        $locations = $infra->firstWhere('ref', 'locations');
        $this->assertSame('Sedes', $locations['label']);          // nombre e icono propios se conservan
        $this->assertSame('map', $locations['icon']);
        $this->assertFalse($infra->firstWhere('ref', 'licenses')['visible']);   // lo oculto sigue oculto
        $this->assertContains('android-users', $infra->pluck('ref')->all());     // y llegan las opciones nuevas del grupo
        $this->assertSame('Manual', $infra->firstWhere('kind', 'link')['label']); // el enlace propio se queda donde estaba
        $this->assertSame('Soporte', collect($groups['ayuda']['items'])->first()['label']);   // el grupo propio también

        $this->assertTrue(AdminAuditLog::where('summary', 'Aplicó la organización recomendada del menú del panel')->exists());
        $names = collect(AdminNavigation::groups($admin))->pluck('label')->all();
        $this->assertContains('Localidades y equipos', $names);
    }

    public function test_only_the_super_admin_can_apply_it(): void
    {
        Permission::findOrCreate('roles.edit', 'admin');
        $other = AdminUser::factory()->create();
        $other->givePermissionTo('roles.edit');
        $this->actingAs($other, 'admin')->post(route('admin.menu.apply-recommended'))->assertForbidden();
    }

    public function test_those_who_could_see_the_old_transactions_screen_keep_access_to_its_replacement(): void
    {
        $viewer = $this->admin('coupon_transactions.view');
        $role = Role::findOrCreate('auditor-x', 'admin');
        $role->givePermissionTo(Permission::findOrCreate('coupon_transactions.view', 'admin'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($viewer->can('coupon_location_transactions.view'));

        (require base_path('database/migrations/2026_12_09_000001_grant_location_transactions_to_transaction_viewers.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue($viewer->fresh()->can('coupon_location_transactions.view'));   // permiso directo
        $this->assertTrue($role->fresh()->hasPermissionTo('coupon_location_transactions.view'));   // por rol
        $this->assertFalse($this->admin()->can('coupon_location_transactions.view'));
    }

    public function test_pending_items_show_as_badges_only_where_the_person_can_resolve_them(): void
    {
        Cache::forget('nav-badges');
        SecurityAlert::create(['type' => 'x', 'severity' => 'high', 'message' => 'A', 'created_at' => now()]);
        SecurityAlert::create(['type' => 'y', 'severity' => 'low', 'message' => 'B', 'created_at' => now()]);
        SecurityAlert::create(['type' => 'z', 'severity' => 'low', 'message' => 'C', 'created_at' => now(), 'resolved_at' => now()]);
        DB::table('coupon_adjustment_requests')->insert(['coupon_type' => 'QRCODE', 'coupon_number' => 'Q1', 'current_balance' => 1, 'new_balance' => 2, 'reason' => 'x', 'status' => 'PENDING', 'created_at' => now(), 'updated_at' => now()]);

        $nav = collect(AdminNavigation::groups($this->admin('coupon_security_alerts.view', 'coupon_adjustments.view')));
        $operation = $nav->firstWhere('label', 'Operación');
        $items = collect($operation['items'])->keyBy('label');
        $this->assertSame(2, $items['Alertas de seguridad']['badge']);   // las resueltas no cuentan
        $this->assertSame(1, $items['Ajustes de saldo']['badge']);
        $this->assertSame(3, $operation['badge']);

        // Sin permiso para esas pantallas no ve la entrada ni su contador
        $plain = collect(AdminNavigation::groups($this->admin('coupon_cash_close.view')));
        $this->assertSame(0, $plain->firstWhere('label', 'Operación')['badge']);

        $html = $this->actingAs($this->admin('coupon_security_alerts.view'), 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('nav-badge', $html);
    }
}
