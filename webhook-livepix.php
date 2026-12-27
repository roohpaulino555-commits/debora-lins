<?php
// Webhook do LivePix — MODELO AVULSO nº 270 + COBRANÇA TRAVADA nº 319/320.
// Nº 320: o valor conferido é o do PEDIDO gerado, que nasce/atualiza com o
// preço ATUAL do admin (plano ou item do Exclusivo) — sem valor fixo aqui.
// Nº 319 (dono, 27/12): a cobrança é criada pela API (POST /v2/payments) com
// o valor TRAVADO do pedido e o id dela fica guardado no pedido/compra
// (provider_id). Este webhook SÓ libera quando as três coisas batem:
// (1) o pagamento é DAQUELA cobrança (resource.id / id == provider_id do
// pedido pendente, ou a referência uniq daquele pedido no payload legado);
// (2) o valor CONFIRMADO é EXATAMENTE o valor do pedido — o evento v2 não
// traz valor, então o valor é conferido consultando o pagamento na API
// (GET /v2/payments/{id}, amount em centavos); no payload legado, o valor
// precisa vir no corpo e bater exatamente (em centavos ou em reais);
// (3) pagamento de OUTRO valor, sem valor conferível, ou casado só pelo
// valor (sem cobrança/pedido identificado) NÃO libera nada — a regra antiga
// de "casar pelo valor com o pedido pendente mais recente" foi REMOVIDA.
// Idempotente: o mesmo pagamento nunca ativa duas vezes. Renovar soma os
// dias a partir do maior entre agora e o vencimento atual.
require __DIR__ . '/lib.php';
$raw = file_get_contents('php://input') ?: '';
$secret = (string)(cfg()['livepix_webhook_secret'] ?? '');
if ($secret === '') $secret = trim(setting('livepix_webhook_secret', '')); // nº 325: segredo salvo pelo dono no admin (banco do servidor)
$given = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ($_GET['secret'] ?? '');
if ($secret !== '' && !hash_equals($secret, (string)$given)) {
    pay_log('webhook recusado: segredo não confere');
    http_response_code(401); exit('unauthorized');
}
$data = json_decode($raw, true) ?: [];
$flat = $raw;
$event = strtolower((string)($data['event'] ?? $data['type'] ?? ''));

// 1) Evento de assinatura NÃO é pagamento: registra e ignora.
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
$isPayment = $event === '' || $event === 'new' || str_contains($event, 'pay') || str_contains($event, 'pag') || str_contains($event, 'pix') || str_contains($event, 'donat') || str_contains($event, 'order');
if (!$isPayment) {
    pay_log('webhook ignorado: evento não é pagamento (' . $event . ')');
    http_response_code(202); exit('not a payment event');
}

// Id do pagamento no provedor: resource.id (v2), transaction_id etc. (legado).
$providerRef = '';
foreach ([(string)($data['resource']['id'] ?? ''), (string)($data['transaction_id'] ?? ''), (string)($data['transactionId'] ?? ''), (string)($data['payment_id'] ?? ''), (string)($data['paymentId'] ?? '')] as $cand) {
    if ($cand !== '') { $providerRef = $cand; break; }
}
if ($providerRef === '' && !empty($data['id']) && is_scalar($data['id'])) $providerRef = (string)$data['id'];
if ($providerRef === '' && !empty($data['data']['id']) && is_scalar($data['data']['id'])) $providerRef = (string)$data['data']['id'];

// Valor vindo no payload (legado): aceito SÓ se bater EXATAMENTE com o
// esperado, em centavos (ex.: 1990) ou em reais (ex.: 19.90). Sem chute de escala.
function webhook_amount_matches($v, int $expectedCents): bool {
    if (!is_numeric($v)) return false;
    $f = (float)$v;
    if ($f <= 0) return false;
    return (int)round($f * 100) === $expectedCents || (int)round($f) === $expectedCents;
}
function webhook_payload_amount(array $data) {
    foreach (['amount', 'value', 'price'] as $k) if (isset($data[$k]) && is_numeric($data[$k])) return $data[$k];
    foreach (['resource', 'data', 'payment'] as $sub) {
        if (isset($data[$sub]) && is_array($data[$sub])) {
            foreach (['amount', 'value', 'price'] as $k) if (isset($data[$sub][$k]) && is_numeric($data[$sub][$k])) return $data[$sub][$k];
        }
    }
    return null;
}
// Conferência de valor da cobrança: API primeiro (fonte oficial, centavos);
// sem API, só o valor do payload — e ele é OBRIGATÓRIO nesse caso.
function webhook_amount_ok(string $providerId, int $expectedCents, array $data): bool {
    if ($providerId !== '') {
        $pay = livepix_get_payment($providerId);
        if ($pay !== null) return $pay['amount_cents'] === $expectedCents;
    }
    $amt = webhook_payload_amount($data);
    return $amt !== null && webhook_amount_matches($amt, $expectedCents);
}

// Já processado? (mesma referência de provedor nunca ativa duas vezes)
if ($providerRef !== '') {
    $st = db()->prepare("SELECT id FROM orders WHERE status='paid' AND provider_ref=?");
    $st->execute([$providerRef]);
    if ($st->fetchColumn()) { http_response_code(200); exit('already processed'); }
    $st = db()->prepare("SELECT id FROM exclusive_purchases WHERE status='paid' AND provider_ref=?");
    $st->execute([$providerRef]);
    if ($st->fetchColumn()) { http_response_code(200); exit('already processed'); }
}

// Localiza a compra: (a) pela cobrança da API (provider_id), (b) pela
// referência uniq do pedido no payload legado. NUNCA só pelo valor.
$buy = null; $order = null;
if ($providerRef !== '') {
    $st = db()->prepare("SELECT * FROM exclusive_purchases WHERE provider_id=?"); $st->execute([$providerRef]);
    $buy = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$buy) {
        $st = db()->prepare("SELECT * FROM orders WHERE provider_id=?"); $st->execute([$providerRef]);
        $order = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
if (!$buy && preg_match('/dx\d+x\d+t\d+[a-f0-9]{6}/', $flat, $mx)) {
    $st = db()->prepare("SELECT * FROM exclusive_purchases WHERE uniq=?"); $st->execute([$mx[0]]);
    $buy = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$order && !$buy && preg_match('/dl\d+p\d+t\d+[a-f0-9]{6}/', $flat, $m)) {
    $st = db()->prepare("SELECT * FROM orders WHERE uniq=?"); $st->execute([$m[0]]);
    $order = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($buy) {
    if (!webhook_amount_ok($providerRef !== '' ? $providerRef : (string)($buy['provider_id'] ?? ''), (int)$buy['amount_cents'], $data)) {
        pay_log('webhook exclusivo recusado (nº 319): valor não confere com a cobrança da compra ' . $buy['uniq']);
        http_response_code(422); exit('amount mismatch or unverifiable');
    }
    if ($buy['status'] !== 'paid') {
        db()->prepare("UPDATE exclusive_purchases SET status='paid', paid_at=?, provider_ref=? WHERE id=?")
            ->execute([time(), $providerRef !== '' ? $providerRef : (string)($buy['provider_id'] ?? ''), $buy['id']]);
        // Nº 323: venda confirmada do Exclusivo cai no sininho do dono
        // (só nesta transição pendente->pago: repetição não duplica).
        $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([(int)$buy['user_id']]);
        if ($bu = $st->fetch(PDO::FETCH_ASSOC)) notify_new_exclusive($bu, (int)$buy['amount_cents'], (string)$buy['uniq']);
        chat_end_conversation_for_user((int)$buy['user_id']);
        pay_log('exclusivo liberado: item ' . $buy['post_id'] . ' compra ' . $buy['uniq']);
    }
    http_response_code(200); exit('ok');
}
if ($order) {
    if (!webhook_amount_ok($providerRef !== '' ? $providerRef : (string)($order['provider_id'] ?? ''), (int)$order['amount_cents'], $data)) {
        pay_log('webhook recusado (nº 319): valor não confere com a cobrança do pedido ' . $order['uniq']);
        http_response_code(422); exit('amount mismatch or unverifiable');
    }
    if ($order['status'] !== 'paid') {
        db()->prepare("UPDATE orders SET status='paid', paid_at=?, provider_ref=? WHERE id=?")
            ->execute([time(), $providerRef !== '' ? $providerRef : (string)($order['provider_id'] ?? ''), $order['id']]);
        $st = db()->prepare("SELECT * FROM plans WHERE id=?"); $st->execute([$order['plan_id']]);
        $plan = $st->fetch(PDO::FETCH_ASSOC);
        $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$order['user_id']]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if ($plan && $u) {
            $until = max(time(), (int)$u['sub_until']) + (int)$plan['days'] * 86400;
            db()->prepare("UPDATE users SET sub_until=?, plan_label=? WHERE id=?")
                ->execute([$until, $plan['label'], $u['id']]);
            // Nº 323: ASSINATURA PAGA confirmada cai no sininho do dono
            // com quem foi e quando (e alimenta o vigia nº 249). Só aqui,
            // na transição pendente->pago — idempotente por construção.
            notify_new_subscription($u, (string)$plan['label'], (int)$order['amount_cents'], (string)$order['uniq']);
            chat_end_conversation_for_user((int)$u['id']);
            pay_log('acesso liberado (+' . (int)$plan['days'] . ' dias): pedido ' . $order['uniq'] . ' até ' . date('d/m/Y', $until));
        }
    }
    http_response_code(200); exit('ok');
}
pay_log('webhook sem cobrança/pedido correspondente (nº 319: nada liberado): ' . substr($flat, 0, 200));
http_response_code(202); exit('received');
