<?php
require __DIR__ . '/lib.php';
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$user = current_user();
$plans = db()->query("SELECT * FROM plans WHERE active=1 ORDER BY days")->fetchAll(PDO::FETCH_ASSOC);
$livepix = trim(setting('livepix_url', ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && $user) {
    $planId = (int)($_POST['plan_id'] ?? 0);
    $st = db()->prepare("SELECT * FROM plans WHERE id=? AND active=1"); $st->execute([$planId]);
    $plan = $st->fetch(PDO::FETCH_ASSOC);
    if ($plan) {
        // Compra duplicada não cobra duas vezes: pedido pendente do mesmo plano é REUSADO
        $st = db()->prepare("SELECT * FROM orders WHERE user_id=? AND plan_id=? AND status='pending' ORDER BY created_at DESC");
        $st->execute([$user['id'], $planId]); $order = $st->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $uniq = 'dl' . $user['id'] . 'p' . $planId . 't' . time() . bin2hex(random_bytes(3));
            db()->prepare("INSERT INTO orders (uniq, user_id, plan_id, amount_cents, status, created_at) VALUES (?,?,?,?,'pending',?)")
                ->execute([$uniq, $user['id'], $planId, (int)$plan['price_cents'], time()]);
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
}
head('Assinar — Débora Lins', 'Assine o perfil da Débora Lins e desbloqueie todas as fotos e vídeos exclusivos.');
echo '<main class="plans"><h1>Assine e desbloqueie tudo</h1>';
echo '<ul class="benefits"><li>Todas as fotos e vídeos, sem borrão e sem cadeado</li>'
   . '<li>Publicações novas direto no seu feed</li>'
   . '<li>Bate-papo exclusivo comigo dentro do site</li>'
   . '<li>Cancele quando quiser: o período já pago continua seu até o fim</li></ul>';
if (!$user) echo '<p>Para assinar, primeiro <a href="' . e(site_url('entrar.php')) . '">entre ou crie sua conta</a> com seu celular. Leva menos de um minuto.</p>';
foreach ($plans as $p) {
    echo '<div class="plan"><h2>' . e($p['label']) . '</h2><p class="price">' . money((int)$p['price_cents']) . '</p>';
    if ($user) echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="plan_id" value="' . (int)$p['id'] . '"><button class="btn-main">Assinar ' . e($p['label']) . '</button></form>';
    echo '</div>';
}
if ($user && !$livepix) echo '<p class="hint">O pagamento é confirmado automaticamente e sua assinatura libera na hora, sem comprovante e sem espera.</p>';
echo '</main>';
foot();
