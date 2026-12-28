<?php
// Nº 365 (dono, 28/12): EXECUÇÃO DA LIBERAÇÃO PELO SERVIDOR — canal da
// Central pra rodar a liberação NA HORA, sem esperar o dono e sem o
// login do admin (que só abre no celular dele).
//
// Segurança: chamar esta página NÃO libera nada por si só. Quem libera
// é server_release365() (lib.php), que só ativa pedido/compra quando a
// API oficial do LivePix confirma, pra cobrança daquele pedido (ou
// órfã casada por reference/horário): pago de verdade + valor exato +
// pagamento ainda não consumido — e a ativação é a ÚNICA e idempotente
// (activate_paid_order/_exclusive). Sem pagamento pago casável, a
// resposta é só o diagnóstico. Trava anti-repetição: rodadas com menos
// de 20s da anterior devolvem a última conferência gravada na base.
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
$last = (int)setting('release365_last_run', '0');
if ($last > 0 && time() - $last < 20 && (string)($_GET['force'] ?? '') !== '1') {
    $prev = json_decode(setting('release365_last_result', ''), true);
    echo json_encode(['ok' => true, 'throttled' => true, 'note' => 'Rodada do nº 365 feita há menos de 20s — devolvendo a última conferência gravada na base.', 'result' => is_array($prev) ? $prev : null], JSON_UNESCAPED_UNICODE);
    exit;
}
$res = server_release365();
// Conferência final na base (passo 5 do pedido): relê cada liberação.
$verified = [];
foreach ($res['released'] as $r) {
    if (($r['type'] ?? '') === 'assinatura') {
        $st = db()->prepare("SELECT o.status, o.paid_at, u.phone, u.sub_until FROM orders o JOIN users u ON u.id=o.user_id WHERE o.uniq=?");
        $st->execute([(string)$r['uniq']]); $v = $st->fetch(PDO::FETCH_ASSOC);
        if ($v) $verified[] = ['uniq' => (string)$r['uniq'], 'status' => (string)$v['status'], 'phone' => (string)$v['phone'],
            'sub_until' => (int)$v['sub_until'], 'sub_until_br' => date('d/m/Y H:i', (int)$v['sub_until']),
            'paid_at_br' => $v['paid_at'] ? date('d/m/Y H:i', (int)$v['paid_at']) : ''];
    } else {
        $st = db()->prepare("SELECT status, paid_at FROM exclusive_purchases WHERE uniq=?");
        $st->execute([(string)$r['uniq']]); $v = $st->fetch(PDO::FETCH_ASSOC);
        if ($v) $verified[] = ['uniq' => (string)$r['uniq'], 'status' => (string)$v['status'],
            'paid_at_br' => $v['paid_at'] ? date('d/m/Y H:i', (int)$v['paid_at']) : ''];
    }
}
echo json_encode(['ok' => true, 'request' => 365, 'checked_pending' => (int)$res['checked'],
    'released' => $res['released'], 'verified_in_db' => $verified,
    'diagnostics' => $res['diagnostics'] ?? [], 'payments_seen' => $res['payments_seen'] ?? [],
    'paid_recent' => $res['paid_recent'] ?? [], 'pending_accounts' => $res['pending_accounts'] ?? [],
    'list_probe' => $res['list_probe'] ?? null, 'get_probes' => $res['get_probes'] ?? [],
    'when_br' => date('d/m/Y H:i')], JSON_UNESCAPED_UNICODE);
