<?php
session_start();
require_once __DIR__ . '/../../api_connector.php';

$codTemporada   = $_GET['cod_temporada']   ?? 21;
$codCompeticion = $_GET['cod_competicion'] ?? 29509377;
$codGrupo       = $_GET['cod_grupo']       ?? 29509378;

$cacheDir = __DIR__ . '/cache';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);
$cacheFile = sprintf('%s/cal_%d_%d_%d.json', $cacheDir, $codTemporada, $codCompeticion, $codGrupo);
$cacheTTL = 300;

if (is_file($cacheFile) && (time() - filemtime($cacheFile) < $cacheTTL)) {
    $data = json_decode(file_get_contents($cacheFile), true);
} else {
    $url = ENDPOINT_CALENDARIO . "?cod_temporada={$codTemporada}&codcompeticion={$codCompeticion}&codgrupo={$codGrupo}";
    $resp = call_api_with_retry($url);
    $data = json_decode($resp['body'] ?? '', true);
    if (is_array($data) && !empty($data)) {
        file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}

$jornadas = [];
if (!empty($data['calendario'])) $jornadas = array_merge($jornadas, $data['calendario']);
foreach (['primera_vuelta','segunda_vuelta','tercera_vuelta','cuarta_vuelta'] as $vuelta) {
    if (!empty($data[$vuelta])) $jornadas = array_merge($jornadas, $data[$vuelta]);
}
usort($jornadas, fn($a,$b) => (int)($a['codjornada']??0) <=> (int)($b['codjornada']??0));

$out = [
    'competicion' => $data['competicion'] ?? '',
    'grupo' => $data['grupo'] ?? '',
    'jornadas' => array_map(fn($j) => [
        'codjornada' => $j['codjornada'] ?? '',
        'jornada' => $j['jornada'] ?? '',
        'equipos' => array_map(fn($p) => [
            'fecha' => $p['fecha'] ?? '',
            'hora' => $p['hora'] ?? '',
            'equipo_local' => $p['equipo_local'] ?? '',
            'equipo_visitante' => $p['equipo_visitante'] ?? '',
            'goles_casa' => $p['goles_casa'] ?? null,
            'goles_visitante' => $p['goles_visitante'] ?? null,
            'campo' => $p['campo'] ?? ''
        ], $j['equipos'] ?? [])
    ], $jornadas)
];

header('Content-Type: application/json; charset=utf-8');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>