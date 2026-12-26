<?php
require __DIR__ . '/lib.php';
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$user = current_user();
// MODELO NOVO nº 270: pagamento AVULSO único — 30 dias, sem assinatura recorrente.
$plan = avulso_plan();
$livepix = trim(setting('livepix_url', ''));

if (is_owner_test($user)) {
    head('Acesso liberado — Débora Lins', 'Conta do dono com acesso permanente.');
    echo '<main class="plans"><h1>Acesso liberado</h1><p class="sub-ok">Conta do dono (teste): acesso grátis permanente a todo o conteúdo, sem vencimento e sem pagamento.</p><a class="btn-main" href="' . e(site_url('')) . '">Voltar ao perfil</a></main>';
    foot(); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && $user && $plan) {
    // Compra duplicada não cobra duas vezes: pedido pendente é REUSADO (reserva)
    // e reaberto no polling de confirmação, em vez de gerar outro pagamento.
    $st = db()->prepare("SELECT * FROM orders WHERE user_id=? AND plan_id=? AND status='pending' ORDER BY created_at DESC");
    $st->execute([$user['id'], (int)$plan['id']]); $order = $st->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        $uniq = 'dl' . $user['id'] . 'p' . (int)$plan['id'] . 't' . time() . bin2hex(random_bytes(3));
        db()->prepare("INSERT INTO orders (uniq, user_id, plan_id, amount_cents, status, created_at) VALUES (?,?,?,?,'pending',?)")
            ->execute([$uniq, $user['id'], (int)$plan['id'], (int)$plan['price_cents'], time()]);
        $order = ['uniq' => $uniq];
    }
    if ($livepix) {
        $sep = str_contains($livepix, '?') ? '&' : '?';
        header('Location: ' . $livepix . $sep . 'ref=' . urlencode($order['uniq']));
    } else {
        header('Location: ' . site_url('confirmar.php?o=' . urlencode($order['uniq'])));
    }
    exit;
}
$isRenew = $user && (int)$user['sub_until'] > 0;
head($isRenew ? 'Renovar acesso — Débora Lins' : 'Liberar acesso — Débora Lins', 'Acesso a todas as fotos e aos vídeos curtos exclusivos da Débora Lins.');
echo '<main class="plans"><h1>' . ($isRenew ? 'Renove seu acesso' : 'Libere seu acesso por 30 dias') . '</h1>';
echo '<p class="plan-desc">Acesso a todas as fotos e aos vídeos curtos exclusivos da Débora Lins.</p>';
echo '<ul class="benefits"><li>Todas as fotos e vídeos curtos, sem borrão e sem cadeado</li>'
   . '<li>Publicações novas direto no seu feed durante os 30 dias</li>'
   . '<li>Pagamento único, sem mensalidade automática: você renova só se quiser</li>'
   . '<li>Renovou antes de vencer? Os 30 dias somam a partir do seu vencimento atual — você nunca perde dia pago</li></ul>';
if ($user && has_active_sub($user)) {
    $d = sub_days_left($user);
    echo '<p class="sub-ok">Seu acesso está ativo até ' . date('d/m/Y', (int)$user['sub_until']) . ($d <= 5 ? ' — <strong>acaba em ' . $d . ($d === 1 ? ' dia' : ' dias') . '</strong>' : '') . '. Pagando agora, ganha mais 30 dias a partir dessa data.</p>';
} elseif ($user && $isRenew) {
    echo '<p class="err">Seu acesso venceu. Pague de novo para voltar a ver tudo desbloqueado.</p>';
}
if (!$user) echo '<p>Você não precisa de cadastro pra conversar comigo. O cadastro só acontece na hora de pagar, dentro da nossa conversa: <a href="' . e(site_url('chat.php?buy=sub')) . '">toque aqui pra conversar com a Débora</a> e ela pede seu número de WhatsApp e a criação da sua senha ali mesmo — depois é só pagar. Já tem conta? <a href="' . e(site_url('entrar.php')) . '">Entre aqui</a>.</p>';
if ($plan) {
    echo '<div class="plan"><h2>Plano único — ' . (int)$plan['days'] . ' dias de acesso</h2><p class="price">' . money((int)$plan['price_cents']) . '</p><p>Acesso a todas as fotos e aos vídeos curtos exclusivos da Débora Lins.</p><p class="hint">Pagamento único via Pix. Sem assinatura automática.</p>';
    if ($user) echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><button class="btn-main">' . ($isRenew ? 'Pagar e renovar por mais 30 dias' : 'Pagar e liberar meu acesso') . '</button></form>';
    else echo '<a class="btn-main" href="' . e(site_url('chat.php?buy=sub')) . '">Conversar com a Débora e liberar meu acesso</a>';
    echo '</div>';
}
if ($user) echo '<p class="hint">Depois de pagar, a confirmação é automática e seu acesso libera sozinho aqui no site — sem comprovante e sem espera.</p>';
echo '</main>';
foot();
