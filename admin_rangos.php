<?php
/**
 * admin_rangos.php — Administrador de rangos IMSI
 * Cambios:
 *  - Valida que los rangos agregados NO existan previamente (los dupes se ignoran y se informan).
 *  - Botón para descargar los rangos actuales en un .zip (genera ZIP al vuelo con ZipArchive).
 *
 * Funciones:
 *  - Muestra rangos actuales (rangos.txt).
 *  - Agregar nuevos rangos (uno por línea), valida 15d-15d.
 *  - Deduplica y ordena (lexicográfico).
 *  - Crea respaldo antes de escribir, pero SOLO si hay cambios reales.
 *
 * Compatible con PHP 5.4.x
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// ---------- Config ----------
$archivoRangos = __DIR__ . DIRECTORY_SEPARATOR . 'rangos.txt';
$dirBackups    = __DIR__ . DIRECTORY_SEPARATOR . 'backups';

// ---------- Utilidades ----------
function leer_rangos($ruta) {
    $lista = array();
    if (file_exists($ruta)) {
        $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lineas)) {
            foreach ($lineas as $l) {
                $l = trim($l);
                if ($l !== '') $lista[] = $l;
            }
        }
    }
    return $lista;
}

function validar_rango($linea) {
    // 15 dígitos-15 dígitos
    return (bool)preg_match('/^\d{15}-\d{15}$/', $linea);
}

function normalizar_linea($linea) {
    $linea = trim($linea);
    $linea = str_replace("\t", "", $linea);
    // Mantener solo dígitos y guion
    $linea = preg_replace('/[^0-9\-]/', '', $linea);
    return $linea;
}

function ordenar_rangos_lex(&$arr) {
    sort($arr, SORT_STRING);
}

// Crear carpeta de backups si no existe
if (!is_dir($dirBackups)) {
    @mkdir($dirBackups, 0775, true);
}

// ----------- Acción: Descargar ZIP -----------
if (isset($_GET['action']) && $_GET['action'] === 'zip') {
    // Verifica ZipArchive
    if (!class_exists('ZipArchive')) {
        header('Content-Type: text/plain; charset=UTF-8');
        http_response_code(500);
        echo "❌ No se puede crear ZIP: la extensión ZipArchive no está disponible en este PHP.";
        exit;
    }

    // Cargar contenido actual
    $contenido = '';
    if (file_exists($archivoRangos)) {
        $contenido = file_get_contents($archivoRangos);
        if ($contenido === false) $contenido = '';
    }

    $ts = date('Ymd_His');
    $nombreInterno = 'rangos_' . $ts . '.txt';
    $nombreZip     = 'rangos_' . $ts . '.zip';

    // Crear ZIP temporal
    $tmpZip = tempnam(sys_get_temp_dir(), 'rangos_');
    if ($tmpZip === false) {
        header('Content-Type: text/plain; charset=UTF-8');
        http_response_code(500);
        echo "❌ No se pudo crear un archivo temporal para el ZIP.";
        exit;
    }
    // ZipArchive crea .zip sobre el path dado (mejor renombrar con .zip)
    $zipPath = $tmpZip . '.zip';
    @rename($tmpZip, $zipPath);

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE) !== TRUE) {
        @unlink($zipPath);
        header('Content-Type: text/plain; charset=UTF-8');
        http_response_code(500);
        echo "❌ No se pudo inicializar el ZIP.";
        exit;
    }

    $zip->addFromString($nombreInterno, $contenido);
    $zip->close();

    // Enviar archivo
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($zipPath));
    header('Content-Disposition: attachment; filename="' . $nombreZip . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    readfile($zipPath);
    @unlink($zipPath);
    exit;
}

// ----------- Flujo normal (HTML + Guardado) -----------
$mensaje        = '';
$tipoMensaje    = 'info';
$rangosActual   = leer_rangos($archivoRangos);
$setExistentes  = array();
foreach ($rangosActual as $r) {
    $r = normalizar_linea($r);
    if ($r !== '' && validar_rango($r)) {
        $setExistentes[$r] = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nuevos_rangos'])) {
    // Normalizar saltos
    $entrada = isset($_POST['nuevos_rangos']) ? $_POST['nuevos_rangos'] : '';
    $entrada = str_replace("\r\n", "\n", $entrada);
    $entrada = str_replace("\r", "\n", $entrada);
    $lineasNuevas = explode("\n", $entrada);

    $validosNuevos     = array(); // solo los no existentes
    $invalidos         = array();
    $yaExistian        = array();

    foreach ($lineasNuevas as $ln) {
        $ln = normalizar_linea($ln);
        if ($ln === '') continue;

        if (!validar_rango($ln)) {
            $invalidos[] = $ln;
            continue;
        }

        if (isset($setExistentes[$ln])) {
            // Ya estaba en rangos.txt
            $yaExistian[] = $ln;
        } else {
            // Es válido y nuevo
            $validosNuevos[$ln] = true; // usar como set
        }
    }

    // Si no hay nada nuevo que agregar, no tocamos rangos.txt ni generamos backup
    if (count($validosNuevos) === 0) {
        // Mensaje claro con detalle
        $partes = array();
        if (count($yaExistian) > 0) {
            $partes[] = "🔁 Todos los rangos ingresados ya existían (" . count($yaExistian) . ").";
        }
        if (count($invalidos) > 0) {
            $partes[] = "⚠️ Líneas inválidas ignoradas: " . count($invalidos) . ".";
        }
        if (empty($partes)) {
            $partes[] = "No se detectaron líneas para procesar.";
        }
        $mensaje = implode(' ', $partes);
        $tipoMensaje = 'warning';
    } else {
        // Combinar existentes + nuevos
        $setFinal = $setExistentes;
        foreach ($validosNuevos as $r => $trueVal) {
            $setFinal[$r] = true;
        }
        $nuevaLista = array_keys($setFinal);
        ordenar_rangos_lex($nuevaLista);

        // Asegurar que exista el archivo para poder respaldar
        if (!file_exists($archivoRangos)) {
            file_put_contents($archivoRangos, "");
        }

        // Respaldo
        $timestamp = date('Ymd_His');
        $backup    = $dirBackups . DIRECTORY_SEPARATOR . "rangos_{$timestamp}.txt";
        $okBackup  = @copy($archivoRangos, $backup);

        if (!$okBackup) {
            $mensaje = "❌ No se pudo crear el respaldo en $backup. No se realizaron cambios.";
            $tipoMensaje = 'danger';
        } else {
            // Escribir con lock
            $contenido = implode("\n", $nuevaLista) . "\n";
            $fp = @fopen($archivoRangos, 'c+');
            if ($fp === false) {
                $mensaje = "❌ No se pudo abrir rangos.txt para escribir.";
                $tipoMensaje = 'danger';
            } else {
                if (flock($fp, LOCK_EX)) {
                    ftruncate($fp, 0);
                    $bytes = fwrite($fp, $contenido);
                    fflush($fp);
                    flock($fp, LOCK_UN);
                    fclose($fp);

                    if ($bytes === false) {
                        $mensaje = "❌ Error al escribir los cambios en rangos.txt. Revisa permisos.";
                        $tipoMensaje = 'danger';
                    } else {
                        // Refrescar memoria
                        $rangosActual  = $nuevaLista;
                        $setExistentes = array();
                        foreach ($rangosActual as $r) {
                            $setExistentes[$r] = true;
                        }

                        $agregados = count($validosNuevos);
                        $mensaje = "✅ Cambios guardados. Respaldo: <code>" . basename($backup) . "</code>. ".
                                   "Rangos nuevos agregados: <strong>$agregados</strong>.";
                        if (count($yaExistian) > 0) {
                            $mensaje .= " 🔁 Ya existían: " . count($yaExistian) . ".";
                        }
                        if (count($invalidos) > 0) {
                            $mensaje .= " ⚠️ Inválidos ignorados: " . count($invalidos) . ".";
                        }
                        $tipoMensaje = 'success';
                    }
                } else {
                    fclose($fp);
                    $mensaje = "❌ No se pudo obtener bloqueo exclusivo (flock) para escribir en rangos.txt.";
                    $tipoMensaje = 'danger';
                }
            }
        }
    }
}

// ------ HTML ------
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Administrador de rangos IMSI</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
pre.small-pre { max-height: 260px; overflow:auto; background:#0b1220; color:#d6e1ff; padding:1rem; border-radius:.5rem; }
code { white-space: nowrap; }
.btn-zip { white-space: nowrap; }
</style>
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex align-items-center justify-content-between mb-3">
    <h1 class="h3 mb-0">🧩 Administrar <code>rangos.txt</code></h1>
    <div class="d-flex gap-2">
        <a href="verificador.php" class="btn btn-outline-primary">🏠 Regresar al Home</a>
        <a href="?action=zip" class="btn btn-outline-secondary btn-zip">⬇️ Descargar rangos.zip</a>
    </div>
</div>


    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipoMensaje); ?>"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header">➕ Agregar nuevos rangos</div>
                <div class="card-body">
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label">Pegue aquí los rangos (uno por línea):</label>
                            <textarea name="nuevos_rangos" class="form-control" rows="8"
                                      placeholder="704012000000000-704012000009999&#10;704012050000000-704012050000099"></textarea>
                            <div class="form-text">
                                Formato requerido: <code>ddddddddddddddd-ddddddddddddddd</code> (15 dígitos-15 dígitos).
                                Los rangos que ya existan se ignorarán y se listarán como <em>ya existían</em>.
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Guardar (con respaldo)</button>
                    </form>
                    <hr>
                    <p class="text-muted small mb-0">
                        Se crea respaldo en <code>backups/</code> con timestamp <code>YYYYMMDD_HHMMSS</code>.
                        Si no hay cambios (todo ya existía o es inválido), NO se toca el archivo.
                    </p>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header">📄 Rangos actuales (solo lectura)</div>
                <div class="card-body">
                    <?php if (!file_exists($archivoRangos)): ?>
                        <div class="alert alert-warning">No existe <code>rangos.txt</code>. Se creará al guardar.</div>
                    <?php else: ?>
                        <pre class="small-pre"><?php
                            echo htmlspecialchars(implode("\n", $rangosActual));
                        ?></pre>
                        <div class="d-flex gap-2">
                            <a class="btn btn-outline-secondary btn-sm" href="rangos.txt" target="_blank">Abrir rangos.txt</a>
                            <a class="btn btn-outline-secondary btn-sm" href="backups/" target="_blank">Abrir carpeta backups/</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="text-center text-muted small mt-4">
        Admin de rangos IMSI — Compatible con PHP 5.4.x
    </div>
</div>
</body>
</html>
