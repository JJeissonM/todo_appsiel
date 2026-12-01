<?php
/**
 * Reclasificación autorizada del Colegio Bilingüe: docentes, año 2026.
 * Uso: php script.php --dry-run|--execute directorio_privado_del_plan
 * --dry-run escribe dentro de una transacción y hace ROLLBACK.
 * Solo crea configuración de docentes y cambia cuentas/auditoría de las filas
 * expresamente identificadas en el plan. No altera valores ni documentos.
 */
$mode = $argv[1] ?? '';
$folder = $argv[2] ?? '';
function requireCondition($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
requireCondition(in_array($mode, ['--dry-run', '--execute'], true), 'Modo inválido.');
$rawSource = file_get_contents($folder . '/antes.json');
$source = json_decode($rawSource, true, 512, JSON_THROW_ON_ERROR);
$plan = json_decode(file_get_contents($folder . '/plan.json'), true, 512, JSON_THROW_ON_ERROR);
requireCondition(hash('sha256', $rawSource) === $plan['fuente_sha256'], 'Snapshot incompatible.');
requireCondition($plan['base'] === 'u883985631_colegiobilingu', 'Destino no autorizado.');
requireCondition(!$plan['incidencias'], 'El plan tiene casos sin resolver.');
$envPath = getenv('COLEGIO_ENV_FILE') ?: dirname(__DIR__, 2) . '/.env';
$env = parse_ini_file($envPath, false, INI_SCANNER_RAW);
$pdo = new PDO('mysql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] .
    ';dbname=' . $env['DB_DATABASE'] . ';charset=utf8mb4', $env['DB_USERNAME'], $env['DB_PASSWORD'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 20,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
function rows($query, $args = []) {
    global $pdo;
    $stmt = $pdo->prepare($query); $stmt->execute($args);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function indexed($items) {
    $result = [];
    foreach ($items as $item) {
        requireCondition(!isset($result[$item['id']]), 'ID duplicado.');
        $result[$item['id']] = $item;
    }
    ksort($result);
    return $result;
}
function unchanged($actual, $expected, $label) {
    requireCondition(indexed($actual) == indexed($expected), 'La fuente cambió: ' . $label);
}
function insertRow($table, $row) {
    global $pdo;
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', array_keys($row)) .
        '`) VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($row));
    return (int)$pdo->lastInsertId();
}
function updateAccounts($table, $changes, $accountIds, $now, $marker) {
    global $pdo;
    foreach (array_chunk($changes, 150) as $chunk) {
        $args = []; $cases = []; $ids = [];
        foreach ($chunk as $row) {
            $cases[] = 'WHEN ? THEN ?';
            $args[] = $row['id']; $args[] = $accountIds[$row['cuenta_destino']];
            $ids[] = $row['id'];
        }
        $sql = 'UPDATE `' . $table . '` SET contab_cuenta_id=CASE id ' . implode(' ', $cases) .
               ' ELSE contab_cuenta_id END,updated_at=?';
        $args[] = $now;
        if ($table === 'contab_movimientos') { $sql .= ',modificado_por=?'; $args[] = $marker; }
        $sql .= ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $args = array_merge($args, $ids);
        $stmt = $pdo->prepare($sql); $stmt->execute($args);
        requireCondition($stmt->rowCount() === count($chunk), 'No se actualizaron todas las filas de ' . $table);
    }
}
requireCondition(rows('SELECT DATABASE() db')[0]['db'] === $plan['base'], 'Conexión a otra base.');
$pdo->exec('SET SESSION innodb_lock_wait_timeout=15');
$pdo->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')");
requireCondition((int)rows("SELECT GET_LOCK('colegio_docentes_costos_20261201',0) ok")[0]['ok'] === 1, 'Otra ejecución está activa.');
$queries = [
    'movimientos'=>"SELECT * FROM contab_movimientos WHERE core_empresa_id=1 AND fecha BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY id",
    'registros'=>"SELECT * FROM nom_doc_registros WHERE core_empresa_id=1 AND fecha BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY id",
    'nom_documentos'=>"SELECT * FROM nom_doc_encabezados WHERE core_empresa_id=1 AND fecha BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY id",
    'consolidados'=>"SELECT * FROM nom_consolidados_prestaciones_sociales WHERE fecha_fin_mes BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY id",
    'contab_documentos'=>"SELECT * FROM contab_doc_encabezados WHERE core_empresa_id=1 AND fecha BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY id",
    'contab_registros'=>"SELECT r.* FROM contab_doc_registros r JOIN contab_doc_encabezados h ON h.id=r.contab_doc_encabezado_id WHERE h.core_empresa_id=1 AND h.fecha BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY r.id",
    'contratos'=>'SELECT * FROM nom_contratos ORDER BY id',
    'grupos'=>'SELECT * FROM nom_grupos_empleados ORDER BY id',
    'conceptos'=>'SELECT * FROM nom_conceptos ORDER BY id',
    'procesos'=>"SELECT * FROM nom_contabilizaciones_procesos WHERE core_empresa_id=1 AND fecha BETWEEN '2026-01-01' AND '2026-12-31' ORDER BY id",
];
try {
    $pdo->beginTransaction();
    foreach ($source['engine'] as $table) {
        $current = rows('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table['TABLE_NAME']]);
        requireCondition(count($current) === 1 && $current[0]['ENGINE'] === 'InnoDB', 'Tabla no transaccional.');
    }
    $groups = rows('SELECT * FROM nom_grupos_empleados WHERE id IN (1,2) ORDER BY id FOR UPDATE');
    requireCondition(count($groups) === 2 && $groups[0]['descripcion'] === 'ADMINISTRACION' && $groups[1]['descripcion'] === 'DOCENTES', 'Grupos incorrectos.');
    $accounts = rows('SELECT * FROM contab_cuentas ORDER BY id FOR UPDATE');
    unchanged($accounts, $source['cuentas'], 'catálogo de cuentas');
    unchanged(rows('SELECT * FROM nom_equivalencias_contables ORDER BY id FOR UPDATE'), $source['equivalencias'], 'equivalencias');
    unchanged(rows('SELECT * FROM nom_parametros_liquidacion_prestaciones_sociales ORDER BY id FOR UPDATE'), $source['parametros'], 'parámetros');
    requireCondition(!rows('SELECT id FROM nom_equivalencias_contables WHERE nom_grupo_empleado_id=2'), 'DOCENTES ya tiene equivalencias; preparar un nuevo plan.');
    requireCondition(!rows('SELECT id FROM nom_parametros_liquidacion_prestaciones_sociales WHERE grupo_empleado_id=2'), 'DOCENTES ya tiene parámetros; preparar un nuevo plan.');
    foreach ($queries as $label=>$query) { unchanged(rows($query), $source[$label], $label); }
    $sourceMovements = indexed($source['movimientos']);
    $sourceDetails = indexed($source['contab_registros']);
    $changesByTable = ['contab_movimientos'=>$plan['movimientos_actualizar'], 'contab_doc_registros'=>$plan['detalles_actualizar']];
    foreach ($changesByTable as $table=>$changes) {
        $seen = [];
        foreach (array_chunk($changes, 150) as $chunk) {
            $ids = array_column($chunk, 'id');
            $locked = indexed(rows('SELECT * FROM `' . $table . '` WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') FOR UPDATE', $ids));
            foreach ($chunk as $change) {
                requireCondition(!isset($seen[$change['id']]), 'Fila duplicada en el plan.'); $seen[$change['id']] = true;
                $expected = $table === 'contab_movimientos' ? $sourceMovements[$change['id']] : $sourceDetails[$change['id']];
                requireCondition(isset($locked[$change['id']]) && $locked[$change['id']] == $expected, 'Cambió una fila a modificar.');
                requireCondition($expected['contab_cuenta_id'] === $change['cuenta_anterior_id'], 'Cuenta de origen inesperada.');
            }
        }
    }
    $now = rows('SELECT NOW() ahora')[0]['ahora'];
    $companyThird = rows('SELECT t.id FROM core_empresas e JOIN core_terceros t ON t.numero_identificacion=e.numero_identificacion AND t.core_empresa_id=e.id WHERE e.id=1');
    requireCondition(count($companyThird) === 1 && (int)$companyThird[0]['id'] === $plan['tercero_empresa_auxiliar'], 'Tercero auxiliar de la empresa inesperado.');
    $byCode = [];
    foreach ($accounts as $account) {
        requireCondition(!isset($byCode[$account['codigo']]), 'Código contable duplicado.');
        $byCode[$account['codigo']] = (int)$account['id'];
    }
    $createdAccounts = []; $createdEquivalences = []; $createdParameters = [];
    foreach ($plan['cuentas_crear'] as $row) {
        requireCondition(!isset($byCode[$row['codigo']]) && $row['codigo'] === '61600518' && $row['contab_cuenta_clase_id'] === 6, 'Nueva cuenta inesperada.');
        $row['creado_por'] = $plan['marca']; $row['modificado_por'] = $plan['marca'];
        $row['created_at'] = $now; $row['updated_at'] = $now;
        $id = insertRow('contab_cuentas', $row); $byCode[$row['codigo']] = $id;
        $createdAccounts[] = ['id'=>$id,'codigo'=>$row['codigo']];
    }
    foreach ($plan['equivalencias_crear'] as $row) {
        $code = $row['cuenta_codigo']; unset($row['cuenta_codigo'], $row['source_equivalencia_id']);
        requireCondition($row['nom_grupo_empleado_id'] === 2 && isset($byCode[$code]), 'Equivalencia inválida.');
        $row['contab_cuenta_id'] = $byCode[$code]; $row['created_at'] = $now; $row['updated_at'] = $now;
        $createdEquivalences[] = insertRow('nom_equivalencias_contables', $row);
    }
    $expectedNewParameters = [];
    foreach ($plan['parametros_crear'] as $row) {
        $code = $row['cuenta_debito_codigo']; unset($row['cuenta_debito_codigo']);
        requireCondition($row['grupo_empleado_id'] === 2 && str_starts_with($code, '6'), 'Parámetro inválido.');
        requireCondition(isset($row['contab_cuenta_cr_id']) && $row['contab_cuenta_cr_id'] > 0, 'Falta la cuenta de pasivo de la prestación.');
        $reference = array_values(array_filter($source['parametros'], function ($param) use ($row) {
            return $param['grupo_empleado_id'] === 1 && $param['concepto_prestacion'] === $row['concepto_prestacion'];
        }));
        requireCondition(count($reference) === 1 && $row['contab_cuenta_cr_id'] === $reference[0]['contab_cuenta_cr_id'], 'Pasivo diferente de ADMINISTRACION.');
        $row['contab_cuenta_db_id'] = $byCode[$code]; $row['created_at'] = $now; $row['updated_at'] = $now;
        $id = insertRow('nom_parametros_liquidacion_prestaciones_sociales', $row);
        $createdParameters[] = $id;
        $expectedNewParameters[] = ['id'=>$id] + $row;
    }
    updateAccounts('contab_movimientos', $plan['movimientos_actualizar'], $byCode, $now, $plan['marca']);
    updateAccounts('contab_doc_registros', $plan['detalles_actualizar'], $byCode, $now, $plan['marca']);
    $afterMovements = indexed(rows($queries['movimientos']));
    $expectedMovements = $sourceMovements;
    foreach ($plan['movimientos_actualizar'] as $change) {
        requireCondition(str_starts_with($change['cuenta_anterior'], '5') && str_starts_with($change['cuenta_destino'], '6'), 'Mapeo fuera de clase 5 a clase 6.');
        $r = &$expectedMovements[$change['id']];
        $r['contab_cuenta_id'] = $byCode[$change['cuenta_destino']]; $r['modificado_por'] = $plan['marca']; $r['updated_at'] = $now;
        unset($r);
    }
    requireCondition($afterMovements == $expectedMovements, 'La comparación completa de movimientos no coincide.');
    $expectedDetails = $sourceDetails;
    foreach ($plan['detalles_actualizar'] as $change) {
        $expectedDetails[$change['id']]['contab_cuenta_id'] = $byCode[$change['cuenta_destino']];
        $expectedDetails[$change['id']]['updated_at'] = $now;
    }
    requireCondition(indexed(rows($queries['contab_registros'])) == $expectedDetails, 'Las líneas de documento no coinciden.');
    foreach (['registros','nom_documentos','consolidados','contab_documentos','contratos','grupos','conceptos','procesos'] as $label) {
        unchanged(rows($queries[$label]), $source[$label], $label . ' después de la carga');
    }
    $newEq = rows('SELECT * FROM nom_equivalencias_contables WHERE nom_grupo_empleado_id=2 ORDER BY nom_concepto_id');
    requireCondition(count($newEq) === count($plan['equivalencias_crear']), 'Número incorrecto de equivalencias.');
    requireCondition(count(array_unique(array_column($newEq,'nom_concepto_id'))) === count($newEq), 'Equivalencias duplicadas.');
    requireCondition(!rows("SELECT e.id FROM nom_equivalencias_contables e JOIN contab_cuentas c ON c.id=e.contab_cuenta_id WHERE e.nom_grupo_empleado_id=2 AND c.codigo LIKE '5%'"), 'DOCENTES conserva cuentas de gasto en equivalencias.');
    unchanged(rows('SELECT * FROM nom_equivalencias_contables WHERE nom_grupo_empleado_id<>2 ORDER BY id'), $source['equivalencias'], 'equivalencias anteriores');
    unchanged(rows('SELECT * FROM nom_parametros_liquidacion_prestaciones_sociales WHERE grupo_empleado_id<>2 ORDER BY id'), $source['parametros'], 'parámetros anteriores');
    unchanged(rows('SELECT * FROM nom_parametros_liquidacion_prestaciones_sociales WHERE grupo_empleado_id=2 ORDER BY id'), $expectedNewParameters, 'parámetros docentes completos');
    $summary = rows("SELECT c.codigo,COUNT(*) filas,ROUND(SUM(m.valor_debito),2) debitos,ROUND(SUM(m.valor_credito),2) creditos,ROUND(SUM(m.valor_saldo),2) neto FROM contab_movimientos m JOIN contab_cuentas c ON c.id=m.contab_cuenta_id WHERE m.modificado_por=? AND m.fecha BETWEEN '2026-01-01' AND '2026-12-31' GROUP BY c.codigo ORDER BY c.codigo", [$plan['marca']]);
    $out = ['estado'=>$mode === '--execute' ? 'COMMITTED' : 'DRY_RUN_ROLLBACK',
        'base'=>$plan['base'],'marca'=>$plan['marca'],'cuentas_creadas'=>$createdAccounts,
        'equivalencias_creadas'=>$createdEquivalences,'parametros_creados'=>$createdParameters,
        'movimientos_reclasificados'=>count($plan['movimientos_actualizar']),
        'detalles_reclasificados'=>count($plan['detalles_actualizar']), 'resumen'=>$summary,
        'importes_fechas_terceros_documentos_sin_cambios'=>true,
        'nomina_contratos_consolidados_administracion_sin_cambios'=>true,
        'plan_sha256'=>hash_file('sha256', $folder . '/plan.json')];
    if ($mode === '--execute') {
        requireCondition(file_put_contents($folder . '/resultado_precommit.json', json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) !== false, 'No se pudo guardar constancia previa al commit.');
        $pdo->commit();
    } else { $pdo->rollBack(); }
    echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, get_class($error) . ': ' . $error->getMessage() . "\n");
    exit(1);
} finally {
    rows("SELECT RELEASE_LOCK('colegio_docentes_costos_20261201')");
}
