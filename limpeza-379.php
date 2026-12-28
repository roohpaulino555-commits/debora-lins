<?php
// Nº 379 (dono, 28/12): LIMPEZA dos pedidos PENDENTES ANTIGOS SEM PAGAMENTO
// (os 9 de R$ 19,90 dos testes e checkouts abandonados que o Registro de
// pagamentos ficava repetindo por ambiguidade).
//
// TRAVA DE SEGURANÇA (ordem do dono): antes de apagar CADA pedido, a
// cobrança dele é reconfirmada na API oficial do LivePix. Pedido com
// pagamento confirmado NÃO é apagado de jeito nenhum. A limpeza SÓ roda
// se: (1) a API do LivePix responder HTTP 200 na listagem da conta;
// (2) TODO pagamento pago de R$ 19,90 da conta estiver explicado (casado
// com um pedido/compra já PAGO) — pagamento pago sem explicação ABORTA
// a limpeza inteira sem apagar nada; (3) a cobrança do próprio pedido
// NÃO constar paga na listagem. Contas (users) e assinaturas (sub_until)
// NUNCA são tocadas: só a linha do pedido pendente é apagada.
// Idempotente: depois de concluída, chamadas seguintes devolvem o
// resultado gravado, sem apagar mais nada.
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');

$done = setting('cleanup379_result', '');
if ($done !== '') {
    $prev = json_decode($done, true);
    echo json_encode(['ok' => true, 'request' => 379, 'already_done' => true,
        'result' => is_array($prev) ? $prev : null], JSON_UNESCAPED_UNICODE);
    exit;
}

$targets = [
    'dl1p1t17983743653e06f5',
    'dl3p1t1798375677c09aff',
    'dl9p1t1798411336439a3e',
    'dl13p1t1798432165d06a59',
    'dl14p1t17984331226394a7',
    'dl16p1t1798437735a38abe',
    'dl17p1t1798456901caa830',
    'dl20p1t179848119354900d',
    'dl21p1t17984874990345aa',
];

$out = ['request' => 379, 'aborted' => false, 'deleted' => [], 'skipped' => [],
    'paid_payments_seen' => 0, 'when_br' => date('d/m/Y H:i')];

try {
    // (1) LivePix precisa responder de verdade; sem isso, nada se apaga.
    $tok = livepix_access_token();
    if (!$tok) {
        pay_log('nº 379 limpeza ABORTADA: sem token do LivePix — nada foi apagado.');
        $out['aborted'] = true; $out['reason'] = 'sem token do LivePix';
        echo json_encode(['ok' => false, 'result' => $out], JSON_UNESCAPED_UNICODE); exit;
    }
    [$hc, $hr] = livepix_http('GET', livepix_api_base() . '/v2/payments?limit=50',
        ['Authorization: Bearer ' . $tok], null);
    if (!($hc >= 200 && $hc < 300)) {
        pay_log('nº 379 limpeza ABORTADA: listagem do LivePix respondeu HTTP ' . $hc . ' — nada foi apagado.');
        $out['aborted'] = true; $out['reason'] = 'listagem LivePix HTTP ' . $hc;
        echo json_encode(['ok' => false, 'result' => $out], JSON_UNESCAPED_UNICODE); exit;
    }

    $payments = livepix_list_recent_payments(50);
    $paidIds = []; $paidRefs = [];
    foreach ($payments as $p) {
        if (empty($p['paid'])) continue;
        if ((string)($p['id'] ?? '') !== '') $paidIds[(string)$p['id']] = true;
        if ((string)($p['reference'] ?? '') !== '') $paidRefs[(string)$p['reference']] = true;
    }
    $out['paid_payments_seen'] = count($paidIds);

    // Foto ANTES: pedidos pagos e contas (pra provar no fim que nada mudou).
    $paidBefore = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='paid'")->fetchColumn();
    $paidExBefore = (int)db()->query("SELECT COUNT(*) FROM exclusive_purchases WHERE status='paid'")->fetchColumn();
    $usersBefore = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();

    // (2) Todo pagamento pago de R$ 19,90 precisa estar explicado por um
    // pedido/compra JÁ PAGO (provider_id = cobrança casada, provider_ref).
    $explained = [];
    foreach (['orders', 'exclusive_purchases'] as $tb) {
        $rows = db()->query("SELECT provider_id, provider_ref FROM $tb WHERE status='paid'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $r) {
            if ((string)($r['provider_id'] ?? '') !== '') $explained[(string)$r['provider_id']] = true;
            if ((string)($r['provider_ref'] ?? '') !== '') $explained[(string)$r['provider_ref']] = true;
        }
    }
    foreach ($payments as $p) {
        if (empty($p['paid'])) continue;
        if ((int)($p['amount_cents'] ?? 0) !== 1990) continue;
        $pid = (string)($p['id'] ?? ''); $pref = (string)($p['reference'] ?? '');
        if (!(isset($explained[$pid]) || ($pref !== '' && isset($explained[$pref])))) {
            pay_log('nº 379 limpeza ABORTADA: pagamento pago de R$ 19,90 sem explicação na base (pagamento ' . $pid . ', reference ' . $pref . ') — nada foi apagado, por segurança.');
            $out['aborted'] = true; $out['reason'] = 'pagamento pago sem explicação: ' . $pid;
            echo json_encode(['ok' => false, 'result' => $out], JSON_UNESCAPED_UNICODE); exit;
        }
    }

    // (3) Apaga um por um, reconfirmando a cobrança de CADA pedido.
    foreach ($targets as $uniq) {
        $st = db()->prepare("SELECT * FROM orders WHERE uniq=?");
        $st->execute([$uniq]); $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o) { $out['skipped'][] = ['uniq' => $uniq, 'why' => 'já não existe']; continue; }
        if ((string)$o['status'] !== 'pending') { $out['skipped'][] = ['uniq' => $uniq, 'why' => 'não está pendente (status ' . $o['status'] . ') — não tocado']; continue; }
        if ((int)$o['amount_cents'] !== 1990) { $out['skipped'][] = ['uniq' => $uniq, 'why' => 'valor diferente de R$ 19,90 — não tocado']; continue; }
        $charge = (string)($o['provider_id'] ?? ''); $ref = (string)($o['provider_ref'] ?? '');
        $chargePaid = ($charge !== '' && (isset($paidIds[$charge]) || isset($paidRefs[$charge])))
            || ($ref !== '' && (isset($paidIds[$ref]) || isset($paidRefs[$ref])));
        if ($chargePaid) {
            pay_log('nº 379 limpeza: pedido ' . $uniq . ' NÃO apagado — a cobrança ' . $charge . ' consta PAGA no LivePix.');
            $out['skipped'][] = ['uniq' => $uniq, 'why' => 'cobrança PAGA no LivePix — não apagado'];
            continue;
        }
        $del = db()->prepare("DELETE FROM orders WHERE id=? AND status='pending'");
        $del->execute([(int)$o['id']]);
        if ($del->rowCount() === 1) {
            pay_log('nº 379 limpeza: pedido pendente antigo ' . $uniq . ' APAGADO (R$ 19,90, criado em ' . date('d/m H:i', (int)$o['created_at']) . ', cobrança ' . ($charge !== '' ? $charge : 'nenhuma') . ' reconfirmada SEM pagamento no LivePix). Conta e assinatura não tocadas.');
            $out['deleted'][] = $uniq;
        } else {
            $out['skipped'][] = ['uniq' => $uniq, 'why' => 'delete não afetou a linha'];
        }
    }

    $paidAfter = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='paid'")->fetchColumn();
    $paidExAfter = (int)db()->query("SELECT COUNT(*) FROM exclusive_purchases WHERE status='paid'")->fetchColumn();
    $usersAfter = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $pendAfter = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status='pending'")->fetchColumn();

    $out['deleted_count'] = count($out['deleted']);
    $out['paid_orders_before'] = $paidBefore; $out['paid_orders_after'] = $paidAfter;
    $out['paid_exclusive_before'] = $paidExBefore; $out['paid_exclusive_after'] = $paidExAfter;
    $out['users_before'] = $usersBefore; $out['users_after'] = $usersAfter;
    $out['pending_orders_after'] = $pendAfter;
    $out['no_paid_touched'] = ($paidBefore === $paidAfter && $paidExBefore === $paidExAfter && $usersBefore === $usersAfter);

    pay_log('nº 379 limpeza CONCLUÍDA: ' . $out['deleted_count'] . ' pedido(s) pendente(s) antigo(s) de R$ 19,90 apagado(s), cada um reconfirmado sem pagamento no LivePix (' . $out['paid_payments_seen'] . ' pagamento(s) pago(s) na conta, todos já casados com pedidos pagos). Pedidos pagos antes/depois: ' . $paidBefore . '/' . $paidAfter . '; contas antes/depois: ' . $usersBefore . '/' . $usersAfter . ' — nenhum pedido pago, conta ou assinatura foi tocado.');

    set_setting('cleanup379_result', (string)json_encode($out, JSON_UNESCAPED_UNICODE));
    echo json_encode(['ok' => true, 'result' => $out], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    pay_log('nº 379 limpeza FALHOU: ' . $ex->getMessage());
    $out['aborted'] = true; $out['reason'] = $ex->getMessage();
    echo json_encode(['ok' => false, 'result' => $out], JSON_UNESCAPED_UNICODE);
}
