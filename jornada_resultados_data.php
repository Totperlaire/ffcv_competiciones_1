<?php
session_start();
require_once __DIR__ . '/../../api_connector.php';

$pIdTemporada   = $_GET['pIdTemporada']   ?? 21;
$pIdCompeticion = $_GET['pIdCompeticion'] ?? 29509377;
$pIdGrupo       = $_GET['pIdGrupo']       ?? 29509378;
$pIdJornada     = $_GET['pIdJornada']     ?? 1;
$pIdJuego       = $_GET['pIdJuego']       ?? '';

$url = ENDPOINT_PARTIDOS . "?pIdTemporada={$pIdTemporada}&pIdCompeticion={$pIdCompeticion}&pIdGrupo={$pIdGrupo}&pIdJornada={$pIdJornada}" . ($pIdJuego !== '' ? "&pIdJuego={$pIdJuego}" : '');
$resp = call_api_with_retry($url);
$data = json_decode($resp['body'] ?? '', true);

$out = [
    'endpoint' => $url,
    'status_code' => $resp['code'],
    'resultados' => $data['resultados'] ?? [],
    'sesion_ok' => $data['sesion_ok'] ?? '0'
];

header('Content-Type: application/json; charset=utf-8');
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
