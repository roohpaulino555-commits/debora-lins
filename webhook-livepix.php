<?php
// Webhook do LivePix — MODELO AVULSO nº 270 (dono, 26/12).
// SÓ pagamento único CONFIRMADO libera acesso. Evento de ASSINATURA do LivePix
// NUNCA libera (a assinatura recorrente saiu do modelo: barrava o público).
// Ativação IDEMPOTENTE e conferida: valor, plano e pedido têm que bater, e o
// mesmo pagamento (mesma referência do provedor) nunca ativa duas vezes.
// Nenhuma ativação cancela benefício já pago: os dias SOMAM a partir do maior
// entre agora e o vencimento atual — renovar cedo nunca perde dia pago.
require __DIR__ . '/lib.php';
$raw = file_get_contents('php://input') ?: '';
$secret = (string)(cfg()['livepix_webhook_secret'] ?? '');
$given = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ($_GET['secret'] ?? '');
if ($secret !== '' && !hash_equals($secret, (string)$given)) {
    pay_log('webhook recusado: segredo não confere');
    http_response_code(401); exit('unauthorized');
}
$data = json_decode($raw, true) ?: [];
$flat = $raw;
$event = strtolower((string)($data['event'] ?? $data['type'] ?? ''));

// 1) Evento de assinatura NÃO é pagamento: registra e ignora, sem liberar nada.
if (str_contains($event, 'subscri') || str_contains($event, 'assinatura') || str_contains($event, 'recurr')) {
    pay_log('webhook de assinatura ignorado (modelo avulso nº 270): ' . substr($flat, 0, 200));
    http_response_code(202); exit('subscription event ignored');
}
// 2) Status, quando vier, precisa ser de pagamento confirmado.
$status = strtolower((string)($data['status'] ?? $data['payment_status'] ?? ''));
if ($status !== '' && !in_array($status, ['paid', 'pago', 'confirmed', 'confirmado', 'completed', 'complete', 'approved', 'aprovado'], true)) {
    pay_log('webhook ignorado: pagamento ainda não confirmado (' . $status . ')');
    http_response_code(202); exit('not confirmed');
}
$isPayment = $event === '' || str_contains($event, 'pay') || str_contains($event, 'pag') || str_contains($event, 'pix') || str_contains($event, 'donat') || str_contains($event, 'order');
if (!$isPayment) {
    pay_log('webhook ignorado: evento não é pagamento (' . $event . ')');
    http_response_code(202); exit('not a payment event');
}

// Referência do provedor: se esse pagamento já foi processado, não ativa de novo.
$providerRef = '';
foreach (['transaction_id', 'transactionId', 'payment_id', 'paymentId', 'id'] as $k) {
    if (!empty($data[$k]) && is_scalar($data[$k])) { $providerRef = (string)$data[$k]; break; }
}
if ($providerRef !== '') {
    $st = db()->prepare("SELECT id FROM orders WHERE status='paid' AND provider_ref=?");
    $st->execute([$providerRef]);
    if ($st->fetchColumn()) { http_response_code(200); exit('already processed'); }
}

// EXCLUSIVO nº 274: compra avulsa por item (uniq dx...) libera SÓ aquele item.
if (preg_match('/dx\d+x\d+t\d+[a-f0-9]{6}/', $flat, $mx)) {
    $st = db()->prepare("SELECT * FROM exclusive_purchases WHERE uniq=?"); $st->execute([$mx[0]]);
    $buy = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($buy) {
        $amt = null;
        foreach (['amount', 'value', 'price'] as $k) if (isset($data[$k]) && is_numeric($data[$k])) { $amt = (int)round(((float)$data[$k]) * (abs((float)$data[$k]) < 10000 ? 100 : 1)); break; }
        if ($amt !== null && $amt !== (int)$buy['amount_cents']) { pay_log('webhook exclusivo recusado: valor difere ' . $buy['uniq']); http_response_code(422); exit('amount mismatch'); }
        if ($providerRef !== '') {
            $st2 = db()->prepare("SELECT id FROM exclusive_purchases WHERE status='paid' AND provider_ref=?"); $st2->execute([$providerRef]);
            if ($st2->fetchColumn()) { http_response_code(200); exit('already processed'); }
        }
        if ($buy['status'] !== 'paid') {
            db()->prepare("UPDATE exclusive_purchases SET status='paid', paid_at=?, provider_ref=? WHERE id=?")->execute([time(), $providerRef !== '' ? $providerRef : substr($flat, 0, 200), $buy['id']]);
            chat_end_conversation_for_user((int)$buy['user_id']); // nº 295: comprou = conversa encerrada
            pay_log('exclusivo liberado: item ' . $buy['post_id'] . ' compra ' . $buy['uniq']);
        }
        http_response_code(200); exit('ok');
    }
}
// Localiza o pedido: pela referência (uniq) no payload; reserva (polling de
// reserva do nº 270): valor igual + pedido pendente mais recente.
$order = null;
if (preg_match('/dl\d+p\d+t\d+[a-f0-9]{6}/', $flat, $m)) {
    $st = db()->prepare("SELECT * FROM orders WHERE uniq=?"); $st->execute([$m[0]]);
    $order = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
$amount = null;
foreach (['amount', 'value', 'price'] as $k) if (isset($data[$k]) && is_numeric($data[$k])) { $amount = (int)round(((float)$data[$k]) * (abs((float)$data[$k]) < 10000 ? 100 : 1)); break; }
if (!$order && $amount) {
    $st = db()->prepare("SELECT * FROM orders WHERE status='pending' AND amount_cents=? ORDER BY created_at DESC LIMIT 1");
    $st->execute([$amount]); $order = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($order) pay_log('webhook casou pedido por valor: ' . $order['uniq']);
}
if ($order) {
    if ($amount !== null && $amount !== (int)$order['amount_cents']) {
        pay_log('webhook recusado: valor difere do pedido ' . $order['uniq']);
        http_response_code(422); exit('amount mismatch');
    }
    if ($order['status'] !== 'paid') { // idempotente: aviso repetido não ativa duas vezes
        db()->prepare("UPDATE orders SET status='paid', paid_at=?, provider_ref=? WHERE id=?")
            ->execute([time(), $providerRef !== '' ? $providerRef : substr($flat, 0, 200), $order['id']]);
        $st = db()->prepare("SELECT * FROM plans WHERE id=?"); $st->execute([$order['plan_id']]);
        $plan = $st->fetch(PDO::FETCH_ASSOC);
        $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$order['user_id']]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if ($plan && $u) {
            $until = max(time(), (int)$u['sub_until']) + (int)$plan['days'] * 86400;
            db()->prepare("UPDATE users SET sub_until=?, plan_label=? WHERE id=?")
                ->execute([$until, $plan['label'], $u['id']]);
            chat_end_conversation_for_user((int)$u['id']); // nº 295: comprou = conversa encerrada
            pay_log('acesso liberado (+' . (int)$plan['days'] . ' dias): pedido ' . $order['uniq'] . ' até ' . date('d/m/Y', $until));
        }
    }
    http_response_code(200); exit('ok');
}
pay_log('webhook sem pedido correspondente: ' . substr($flat, 0, 200));
http_response_code(202); exit('received');
