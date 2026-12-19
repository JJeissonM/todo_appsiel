<?php
namespace App\Inventarios\Services;

class InventoryTransactionPermissions
{
    public static function allows($user, $type, $action)
    {
        $types = [1 => 'entradas', 3 => 'salidas'];
        if (!isset($types[(int)$type])) {
            return true;
        }
        if (!$user || !in_array($action, ['editar', 'anular'], true)) {
            return false;
        }
        if ($action === 'editar') {
            $blocks = (int)$type === 1
                ? ['inv_bloqueo_modificar_entradas_almacen', 'compras_bloqueo_modificar_entradas_por_compras']
                : ['inv_bloqueo_modificar_salidas_transferencias'];
            foreach ($blocks as $permission) {
                if ($user->can($permission)) {
                    return false;
                }
            }
        }
        return $user->can('inventarios.' . $types[(int)$type] . '.' . $action);
    }

    public static function authorize($document, $action)
    {
        if (!self::allows(auth()->user(), $document->core_tipo_transaccion_id, $action)) {
            abort(403, 'No tiene permiso para ' . $action . ' esta transacción de inventario.');
        }
    }
}
