<?php
require __DIR__ . '/lib.php';
$user = current_user();
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
if (isset($_POST['logout']) && csrf_ok()) { logout_user(); header('Location: ' . site_url('')); exit; }
if (isset($_POST['newpass']) && csrf_ok()) {
    $np = (string)($_POST['newpass'] ?? '');
    if (strlen($np) >= 6) {
        db()->prepare("UPDATE users SET pass_hash=? WHERE id=?")->execute([password_hash($np, PASSWORD_DEFAULT), $user['id']]);
        db()->prepare("DELETE FROM remember_tokens WHERE user_id=?")->execute([$user['id']]); // revoga tokens antigos
        $msg = 'Senha trocada. Nos outros aparelhos, será preciso entrar de novo.';
    } else $msg = 'A nova senha precisa de pelo menos 6 caracteres.';
}
$orders = db()->prepare("SELECT o.*, p.label FROM orders o JOIN plans p ON p.id=o.plan_id WHERE o.user_id=? ORDER BY o.created_at DESC");
$orders->execute([$user['id']]); $orders = $orders->fetchAll(PDO::FETCH_ASSOC);
track_page('conta'); // nº 377: entrada + visualização de página
head('Minha conta — Débora Lins', 'Sua conta: assinatura, validade e compras.');
echo '<main class="auth"><h1>Minha conta</h1>';
echo '<p>Celular: ' . e($user['phone']) . '</p>';
if (is_owner_test($user)) {
    echo '<p class="sub-ok">Conta do dono (teste): acesso grátis permanente a todo o conteúdo, sem vencimento.</p>';
    echo sub_bar_html($user);
} elseif (has_active_sub($user)) {
    $dl = sub_days_left($user);
    if ($dl <= 5) echo '<p class="sub-warn"><strong>Seu acesso acaba em ' . $dl . ($dl === 1 ? ' dia' : ' dias') . '</strong> — ativo até ' . date('d/m/Y', (int)$user['sub_until']) . '. Renove agora e os ' . plan_days_txt() . ' somam a partir do vencimento.</p>';
    else echo '<p class="sub-ok">Acesso ativo até ' . date('d/m/Y', (int)$user['sub_until']) . '.</p>';
    echo sub_bar_html($user);
    echo '<a class="btn-ghost" data-buy="1" href="' . e(site_url('assinar.php')) . '">Renovar por mais ' . plan_days_txt() . '</a>';
} elseif ((int)$user['sub_until'] > 0) { echo '<p class="sub-warn">Seu acesso venceu em ' . date('d/m/Y', (int)$user['sub_until']) . '.</p>'; echo sub_bar_html($user); echo '<a class="btn-main" data-buy="1" href="' . e(site_url('assinar.php')) . '">Pagar e liberar de novo</a>'; }
else { echo '<p>Você ainda não liberou seu acesso.</p>'; echo sub_bar_html($user); echo '<a class="btn-main" data-buy="1" href="' . e(site_url('assinar.php')) . '">Liberar por ' . plan_days_txt() . '</a>'; }
if (!empty($msg)) echo '<p class="ok">' . e($msg) . '</p>';
echo '<h2>Minhas compras</h2>';
if (!$orders) echo '<p>Nenhuma compra ainda.</p>';
foreach ($orders as $o) echo '<p>' . e($o['label']) . ' — ' . money((int)$o['amount_cents']) . ' — ' . ($o['status'] === 'paid' ? 'pago em ' . date('d/m/Y', (int)$o['paid_at']) : 'aguardando pagamento') . '</p>';
echo '<h2>Trocar senha</h2><form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<label>Nova senha<input type="password" name="newpass" required></label><button class="btn-ghost">Salvar nova senha</button></form>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><button class="btn-ghost" name="logout" value="1">Sair da conta</button></form></main>';
foot();
