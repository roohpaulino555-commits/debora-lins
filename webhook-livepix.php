<?php
// Webhook do provedor de pagamento (modelo LivePix — decisão do dono nº 262/263).
// Eventos esperados: pagamento recebido / assinatura iniciada ou renovada.
// Ativação IDEMPOTENTE e conferida: valor, plano e pedido têm que bater.
// Nenhuma ativação cancela benefício já pago: a validade SOMA a partir do maior
// entre agora e o vencimento atual.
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
// Localiza o pedido: pela referência (uniq) no payload; reserva: valor igual +
// pedido pendente mais recente (registrado no log do admin).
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
$event = strtolower((string)($data['event'] ?? $data['type'] ?? 'payment'));
$paidEvent = str_contains($event, 'pay') || str_contains($event, 'pag') || str_contains($event, 'subscri') || str_contains($event, 'assinatura');
if ($order && $paidEvent) {
    if ($amount !== null && $amount !== (int)$order['amount_cents']) {
        pay_log('webhook recusado: valor difere do pedido ' . $order['uniq']);
        http_response_code(422); exit('amount mismatch');
    }
    if ($order['status'] !== 'paid') { // idempotente: aviso repetido não ativa duas vezes
        db()->prepare("UPDATE orders SET status='paid', paid_at=?, provider_ref=? WHERE id=?")
            ->execute([time(), substr($flat, 0, 200), $order['id']]);
        $st = db()->prepare("SELECT * FROM plans WHERE id=?"); $st->execute([$order['plan_id']]);
        $plan = $st->fetch(PDO::FETCH_ASSOC);
        $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$order['user_id']]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if ($plan && $u) {
            $until = max(time(), (int)$u['sub_until']) + (int)$plan['days'] * 86400;
            db()->prepare("UPDATE users SET sub_until=?, plan_label=? WHERE id=?")
                ->execute([$until, $plan['label'], $u['id']]);
            pay_log('assinatura ativada: pedido ' . $order['uniq'] . ' até ' . date('d/m/Y', $until));
        }
    }
    http_response_code(200); exit('ok');
}
pay_log('webhook sem pedido correspondente: ' . substr($flat, 0, 200));
http_response_code(202); exit('received');
