<?php
// Confirmação da compra do Exclusivo (reconciliação nº 345 em lib.php).
require __DIR__ . '/lib.php';
$user = current_user();
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
$uniq = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['o'] ?? ''));
$st = db()->prepare("SELECT * FROM exclusive_purchases WHERE uniq=? AND user_id=?");
$st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC);
// Nº 345: igual à assinatura (nº 344) — se ainda está pendente, reconcilia
// com o provedor na hora: Pix pago NÃO fica sem liberar nem sem contar
// no 'Vendido hoje' do admin, mesmo se o webhook não tiver chegado.
if ($o && $o['status'] !== 'paid') {
    if (reconcile_pending_exclusive($o)) {
        $st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC);
    }
}
head('Confirmando pagamento — Débora Lins', 'Confirmação automática da compra exclusiva.');
echo '<main class="auth"><h1>' . ($o && $o['status'] === 'paid' ? 'Item liberado!' : 'Confirmando seu pagamento') . '</h1>';
if (!$o) echo '<p>Compra não encontrada nesta conta.</p>';
elseif ($o['status'] === 'paid') echo '<p class="sub-ok">Pagamento confirmado e o item exclusivo liberado só pra você.</p><a class="btn-main" href="' . e(site_url('exclusivo-lista.php')) . '">Ver o item</a>';
else {
    echo '<p>Assim que o pagamento cair, este item (' . money((int)$o['amount_cents']) . ') libera sozinho aqui — pode deixar esta página aberta, ela confere a cada poucos segundos.</p>';
    echo '<script>setTimeout(function(){location.reload()}, 6000);</script>';
}
echo '</main>';
foot();
