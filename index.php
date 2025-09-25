<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ─── Manejo de errores ───────────────────────────────
function mi_error_handler($errno, $errstr, $errfile, $errline) {
    file_put_contents("errorlog.txt", "[" . date("Y-m-d H:i:s") . "] ERROR: $errstr in $errfile on line $errline\n", FILE_APPEND);
    return false;
}
function mi_exception_handler($e) {
    file_put_contents("errorlog.txt", "[" . date("Y-m-d H:i:s") . "] EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
}
function mi_shutdown_handler() {
    $error = error_get_last();
    if ($error && in_array($error['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR))) {
        file_put_contents("errorlog.txt", "[" . date("Y-m-d H:i:s") . "] FATAL: {$error['message']} in {$error['file']} on line {$error['line']}\n", FILE_APPEND);
    }
}
set_error_handler("mi_error_handler");
set_exception_handler("mi_exception_handler");
register_shutdown_function("mi_shutdown_handler");

date_default_timezone_set('America/Guatemala');

// ─── Ajax limpieza de log ─────────────────────────────
if (isset($_GET['ajax_limpiar_log'])) {
    file_put_contents("log.txt", "");
    echo "✔️ Log limpiado exitosamente.";
    exit;
}

// ─── Funciones ────────────────────────────────────────
function leerRangos($ruta) {
    $rangos = array();
    if (file_exists($ruta)) {
        $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if (preg_match('/^\d{15}-\d{15}$/', $linea)) {
                list($ini, $fin) = explode('-', $linea);
                $rangos[] = array($ini, $fin); // mantener como strings
            }
        }
    }
    return $rangos;
}

function verificarIMSI($valor, $rangos) {
    if (!ctype_digit($valor)) return false;
    foreach ($rangos as $rango) {
        $ini = $rango[0];
        $fin = $rango[1];
        if (strcmp($valor, $ini) >= 0 && strcmp($valor, $fin) <= 0) {
            return true;
        }
    }
    return false;
}

function registrarLog($linea) {
    $timestamp = date("Y-m-d H:i:s");
    file_put_contents("log.txt", "[$timestamp] $linea\n", FILE_APPEND);
}

// ─── Acciones GET de descarga ─────────────────────────
if (isset($_GET['descargar_csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename="resultados.csv"');
    echo "IMSI,Resultado,Fecha\n";
    if (file_exists("resultados.csv")) readfile("resultados.csv");
    exit;
}

if (isset($_GET['descargar_log'])) {
    header('Content-Type: text/plain');
    header('Content-Disposition: attachment;filename="log.txt"');
    readfile("log.txt");
    exit;
}

// ─── Carga y procesamiento ───────────────────────────
$rangos = leerRangos("rangos.txt");
$resultados = array();
$lineas_csv = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $imsis = array();

    if (!empty($_POST['manual_input'])) {
        $partes = explode(',', $_POST['manual_input']);
        foreach ($partes as $parte) {
            $imsis[] = trim($parte);
        }
    }

    if (isset($_FILES['archivo']) && is_uploaded_file($_FILES['archivo']['tmp_name'])) {
        $contenido = file_get_contents($_FILES['archivo']['tmp_name']);
        $lineas = explode("\n", $contenido);
        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if ($linea !== '') $imsis[] = $linea;
        }
    }

    foreach ($imsis as $entrada) {
        if (strpos($entrada, '-') !== false) {
            $partes = explode('-', $entrada);
            if (count($partes) === 2 && ctype_digit($partes[0]) && ctype_digit($partes[1])) {
                for ($i = $partes[0]; strcmp($i, $partes[1]) <= 0; $i++) {
                    $estado = verificarIMSI($i, $rangos);
                    $fecha = date("Y-m-d H:i:s");
                    $resultados[] = array($i, $estado, $fecha);
                    $lineas_csv[] = "$i," . ($estado ? "ENCONTRADO" : "NO encontrado") . ",$fecha";
                    registrarLog("$i " . ($estado ? "ENCONTRADO" : "NO encontrado"));
                    if (!ctype_digit($i)) break;
                    if ($i === $partes[1]) break;
                }
            }
        } else {
            $estado = verificarIMSI($entrada, $rangos);
            $fecha = date("Y-m-d H:i:s");
            $resultados[] = array($entrada, $estado, $fecha);
            $lineas_csv[] = "$entrada," . ($estado ? "ENCONTRADO" : "NO encontrado") . ",$fecha";
            registrarLog("$entrada " . ($estado ? "ENCONTRADO" : "NO encontrado"));
        }
    }

    file_put_contents("resultados.csv", "IMSI,Resultado,Fecha\n" . implode("\n", $lineas_csv));
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Verificador de IMSI v1.3</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5">
    <h1 class="mb-4 text-primary text-center">🔎 Verificador de IMSI v1.3</h1>
    <div class="card shadow-sm">
        <div class="card-body">
            <form method="post" enctype="multipart/form-data" class="mb-4">
                <div class="mb-3">
                    <label class="form-label">IMSI(s) o rangos (coma o guión):</label>
                    <input type="text" name="manual_input" class="form-control"
                           placeholder="704012000000000,704012000000100-704012000000110">
                </div>
                <div class="mb-3">
                    <label class="form-label">O subir archivo .txt:</label>
                    <input type="file" name="archivo" class="form-control" accept=".txt">
                </div>
                <button type="submit" class="btn btn-primary w-100">Verificar IMSI</button>
            </form>

            <div class="d-flex flex-wrap gap-2 justify-content-between mb-3">
                <a href="?descargar_csv=1" class="btn btn-success">📄 Descargar CSV</a>
                <a href="?descargar_log=1" class="btn btn-secondary">📝 Descargar log</a>
                <button type="button" class="btn btn-danger" onclick="limpiarLog()">🧹 Limpiar log</button>
                <span id="logstatus" class="text-muted small ms-2"></span>
                <a href="?ver_log=1" class="btn btn-outline-secondary">👁 Ver log.txt</a>
                <a href="?ver_errorlog=1" class="btn btn-outline-danger">👁 Ver errorlog.txt</a>
				<a class="btn btn-outline-primary" href="admin_rangos.php">⚙️ Administrar rangos</a>

            </div>

            <?php if (!empty($resultados)): ?>
				<div id="resultados_container">
				<div class="alert alert-success">
					Se encontraron <?php echo count($resultados); ?> resultado(s).
				</div>
				<table class="table table-bordered table-hover">
					<thead class="table-light">
                    <tr>
                        <th>IMSI</th>
                        <th>Resultado</th>
                        <th>Fecha</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($resultados as $fila): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($fila[0]); ?></td>
                            <td class="<?php echo $fila[1] ? 'text-success' : 'text-danger'; ?>">
                                <?php echo $fila[1] ? '✅ ENCONTRADO' : '❌ NO encontrado'; ?>
                            </td>
                            <td><?php echo $fila[2]; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if (isset($_GET['ver_log']) && file_exists("log.txt")): ?>
                <div class="card card-body mb-3">
                    <h5 class="text-secondary">Contenido de <code>log.txt</code>:</h5>
                    <pre class="bg-light p-3" style="max-height: 300px; overflow-y: auto;"><?php echo htmlspecialchars(file_get_contents("log.txt")); ?></pre>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['ver_errorlog']) && file_exists("errorlog.txt")): ?>
                <div class="card card-body mb-3">
                    <h5 class="text-danger">Contenido de <code>errorlog.txt</code>:</h5>
                    <pre class="bg-light p-3 text-danger-emphasis" style="max-height: 300px; overflow-y: auto;"><?php echo htmlspecialchars(file_get_contents("errorlog.txt")); ?></pre>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <footer class="text-center mt-4 text-muted small">
        Verificador IMSI PHP - v1.3 - Creado por Synyster Rick © <?php echo date('Y'); ?>
    </footer>
</div>

<script>
function limpiarLog() {
    const status = document.getElementById("logstatus");
    const resultadosDiv = document.getElementById("resultados_container");

    status.innerText = "⏳ Limpiando...";
    fetch("?ajax_limpiar_log=1")
        .then(r => r.text())
        .then(texto => {
            status.innerText = texto;
            if (resultadosDiv) resultadosDiv.innerHTML = ""; // Limpiar resultados
        })
        .catch(() => status.innerText = "❌ Error al limpiar.");
}
</script>

</body>
</html>
