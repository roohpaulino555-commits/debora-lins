<?php
// Nº 323 (dono, 27/12): CANAL DO VIGIA DA CENTRAL (nº 249) — é DESTA
// mesma tabela (owner_notifications) que o vigia lê os avisos de novo
// inscrito/assinante do site Débora Lins pra avisar o dono no chat
// principal e no WhatsApp, com o site e o nome/identificador da pessoa.
//
// Segurança: canal FECHADO por chave. A chave é gerada uma vez e fica
// SÓ no banco do servidor (settings.vigia_feed_key, criada em lib.php);
// ela NÃO vai pro GitHub, pro chat nem pra página pública. Sem a chave
// certa (cabeçalho X-Vigia-Key ou parâmetro k), responde 403 e não
// entrega nada. Uso do vigia: GET ?since=<último id lido> devolve em
// JSON só os avisos NOVOS depois daquele id, em ordem crescente — o
// vigia guarda o maior id e nunca repete nem perde aviso.
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
$key = trim(setting('vigia_feed_key', ''));
$given = (string)($_SERVER['HTTP_X_VIGIA_KEY'] ?? $_GET['k'] ?? '');
if ($key === '' || $given === '' || !hash_equals($key, $given)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}
$since = max(0, (int)($_GET['since'] ?? 0));
$st = db()->prepare("SELECT id, kind, title, body, created_at FROM owner_notifications WHERE id>? ORDER BY id ASC LIMIT 100");
$st->execute([$since]);
$items = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $n) {
    $items[] = [
        'id' => (int)$n['id'],
        'kind' => (string)$n['kind'], // cadastro | assinatura | exclusivo
        'site' => (string)cfg()['site_name'],
        'site_url' => site_url(''),
        'title' => (string)$n['title'],
        'body' => (string)$n['body'],
        'created_at' => (int)$n['created_at'],
        'when' => date('d/m/Y H:i', (int)$n['created_at']),
    ];
}
$last = $items ? (int)$items[count($items) - 1]['id'] : $since;
echo json_encode(['ok' => true, 'site' => (string)cfg()['site_name'], 'last_id' => $last, 'notifications' => $items]);
