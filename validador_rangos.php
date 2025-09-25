<?php
echo "<h2>Validador de rangos.txt</h2>";

$ruta = "rangos.txt";
if (!file_exists($ruta)) {
    die("<p style='color:red;'>❌ No se encontró el archivo rangos.txt</p>");
}

$lineas = file($ruta, FILE_IGNORE_NEW_LINES);
$linea_num = 1;

foreach ($lineas as $linea) {
    $original = $linea;
    $linea = trim($linea);
    $valida = preg_match('/^\d{15}-\d{15}$/', $linea);
    $invisibles = preg_replace('/[^\x20-\x7E]/', '?', $original);

    if ($valida) {
        echo "<p style='color:green;'>✅ Línea $linea_num válida: <code>$linea</code></p>";
    } else {
        echo "<p style='color:red;'>❌ Línea $linea_num inválida: <code>$invisibles</code></p>";
    }
    $linea_num++;
}
?>
