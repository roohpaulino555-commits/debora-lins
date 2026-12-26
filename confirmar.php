<?php
require __DIR__ . '/lib.php';
$user = current_user();
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
$uniq = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['o'] ?? ''));
$st = db()->prepare("SELECT o.*, p.label FROM orders o JOIN plans p ON p.id=o.plan_id WHERE o.uniq=? AND o.user_id=?");
$st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC);
head('Confirmando pagamento — Débora Lins', 'Confirmação automática da sua assinatura.');
echo '<main class="auth"><h1>' . ($o && $o['status'] === 'paid' ? 'Assinatura ativa!' : 'Confirmando seu pagamento') . '</h1>';
if (!$o) echo '<p>Pedido não encontrado nesta conta.</p>';
elseif ($o['status'] === 'paid') echo '<p class="sub-ok">Pagamento confirmado e assinatura liberada. Aproveite!</p><a class="btn-main" href="' . e(site_url('')) . '">Ver o perfil</a>';
else {
    echo '<p>Assim que o pagamento cair, sua assinatura do plano ' . e($o['label']) . ' (' . money((int)$o['amount_cents']) . ') libera sozinha aqui — pode deixar esta página aberta, ela confere a cada poucos segundos.</p>';
    echo '<script>setTimeout(function(){location.reload()}, 6000);</script>';
}
echo '</main>';
foot();
