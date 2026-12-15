
<?php

/**
 * Servidor de teselas vectoriales MVT
 * PHP 7.4 + PDO SQLite + MBTiles
 */

// No mostrar errores internos al navegador.
ini_set('display_errors', '0');

// Ruta del archivo MBTiles combinado.
$mbtiles = dirname(__DIR__) . '/data/marco_geografico.mbtiles';

// Recibir coordenadas XYZ.
$z = isset($_GET['z']) ? filter_var($_GET['z'], FILTER_VALIDATE_INT) : false;
$x = isset($_GET['x']) ? filter_var($_GET['x'], FILTER_VALIDATE_INT) : false;
$y = isset($_GET['y']) ? filter_var($_GET['y'], FILTER_VALIDATE_INT) : false;

// Validar coordenadas.
if (
    $z === false || $x === false || $y === false ||
    $z < 5 || $z > 18
) {
    http_response_code(400);
    exit('Coordenadas inválidas');
}

$max = (1 << $z) - 1;

if ($x < 0 || $x > $max || $y < 0 || $y > $max) {
    http_response_code(400);
    exit('Tesela fuera de rango');
}

// Verificar archivo.
if (!is_file($mbtiles)) {
    http_response_code(500);
    exit('No se encuentra el archivo MBTiles');
}

try {

    // Abrir SQLite.
    $db = new PDO('sqlite:' . $mbtiles);

    $db->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // MBTiles almacena coordenadas TMS.
    // Convertimos Y de XYZ a TMS.
    $tmsY = $max - $y;

    $sql = "
        SELECT tile_data
        FROM tiles
        WHERE zoom_level = :z
        AND tile_column = :x
        AND tile_row = :y
        LIMIT 1
    ";

    $stmt = $db->prepare($sql);

    $stmt->execute([
        ':z' => $z,
        ':x' => $x,
        ':y' => $tmsY
    ]);

    $tile = $stmt->fetchColumn();

    // Si no existe la tesela.
    if ($tile === false || $tile === null) {
        http_response_code(204);
        exit;
    }

    // Evitar que PHP o Apache compriman nuevamente la respuesta.
    ini_set('zlib.output_compression', '0');

    // Limpiar posibles buffers de salida.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    // Detectar si la tesela está comprimida con GZIP.
    $isGzip = (
        strlen($tile) >= 2 &&
        ord($tile[0]) === 0x1f &&
        ord($tile[1]) === 0x8b
    );

    // Descomprimir la tesela dentro de PHP.
    if ($isGzip) {

        $decodedTile = gzdecode($tile);

        if ($decodedTile === false) {
            http_response_code(500);
            exit('Error al descomprimir la tesela GZIP');
        }

        $tile = $decodedTile;
    }

    // Entregar MVT sin compresión HTTP.
    header('Content-Type: application/vnd.mapbox-vector-tile');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen($tile));

    echo $tile;

} catch (Exception $e) {

    error_log('Error MVT: ' . $e->getMessage());

    http_response_code(500);

    exit('Error al consultar SQLite');
}
