<?php
use App\Inventarios\Services\InventoryTransactionPermissions;

class InventoryTransactionPermissionsTest extends TestCase
{
    public function test_los_cuatro_permisos_son_independientes()
    {
        foreach ([1 => 'entradas', 3 => 'salidas'] as $type => $label) {
            foreach (['editar', 'anular'] as $action) {
                $user = new InventoryPermissionsUser(['inventarios.' . $label . '.' . $action]);
                foreach ([1, 3] as $otherType) {
                    foreach (['editar', 'anular'] as $otherAction) {
                        $this->assertSame($type === $otherType && $action === $otherAction,
                            InventoryTransactionPermissions::allows($user, $otherType, $otherAction));
                    }
                }
            }
        }
    }

    public function test_bloqueos_antiguos_impiden_editar_pero_no_anular()
    {
        $user = new InventoryPermissionsUser(['inventarios.entradas.editar', 'inventarios.entradas.anular', 'inv_bloqueo_modificar_entradas_almacen']);
        $this->assertFalse(InventoryTransactionPermissions::allows($user, 1, 'editar'));
        $this->assertTrue(InventoryTransactionPermissions::allows($user, 1, 'anular'));
        $this->assertFalse(InventoryTransactionPermissions::allows(null, 3, 'editar'));
        $this->assertTrue(InventoryTransactionPermissions::allows($user, 2, 'editar'));
    }
}

class InventoryPermissionsUser
{
    private $permissions;
    public function __construct($permissions) { $this->permissions = $permissions; }
    public function can($permission) { return in_array($permission, $this->permissions, true); }
}
