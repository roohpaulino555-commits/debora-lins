<?php
// Nº 373 (dono, 28/12): endpoint do relógio do Presentinho.
// O tempo de foto revelada é contado NO SERVIDOR, por aparelho, e fica
// guardado no banco (tabela gift_time, lib.php): begin abre a contagem,
// tick liquida o trecho decorrido, stop liquida e fecha. Responde só o
// restante em JSON — reabrir o link não devolve tempo nenhum.
require __DIR__ . '/lib.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || stats_is_bot()) {
    http_response_code(405);
    echo json_encode(['remaining_ms' => 0, 'locked' => true]);
    exit;
}
// Só aceita chamada da própria página do site (quando o navegador manda
// a origem/referência, o host tem que ser o do site).
foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
    if (!empty($_SERVER[$h])) {
        $hh = (string)parse_url((string)$_SERVER[$h], PHP_URL_HOST);
        $sh = (string)parse_url((string)(cfg()['site_url'] ?? ''), PHP_URL_HOST);
        if ($hh !== '' && $sh !== '' && strcasecmp($hh, $sh) !== 0) {
            http_response_code(403);
            echo json_encode(['remaining_ms' => 0, 'locked' => true]);
            exit;
        }
        break;
    }
}
$a = (string)($_POST['a'] ?? '');
try {
    $st = match ($a) {
        'begin' => gift_time_begin(),
        'tick' => gift_time_tick(),
        'stop' => gift_time_stop(),
        default => gift_time_state(),
    };
    echo json_encode(['remaining_ms' => (int)$st['remaining_ms'], 'locked' => !empty($st['locked'])]);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['remaining_ms' => 0, 'locked' => true]);
}
