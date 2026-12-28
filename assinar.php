<?php
require __DIR__ . '/lib.php';
// Nº 376 (dono, 28/12): quem clicou em pagar, fez o cadastro/login e volta
// com buy=1 NÃO cai de novo nesta página pra clicar outra vez — o Pix é
// gerado na hora e a pessoa vai direto pro pagamento (ver bloco abaixo).
$autoBuy = (string)($_GET['buy'] ?? '') === '1';
// Nº 301: página de vendas é porta do conteúdo — +18 (idade.php) antes dela.
if (!age_confirmed()) { header('Location: ' . age_gate_url('assinar.php' . ($autoBuy ? '?buy=1' : ''))); exit; }
$user = current_user();
track_visit(); // Nº 305: visita real do site (1 por visitante/dia)
track_page('assinar'); // nº 377: entrada + visualização de página (toda abertura)
track_checkout_view(); // Nº 338: etapa 2 do funil — chegou na página de pagar (1 por pessoa/dia, só GET)
// MODELO NOVO nº 270: pagamento AVULSO único — 30 dias, sem assinatura recorrente.
$plan = avulso_plan();

if (is_owner_test($user) && empty($_POST['test_real'])) {
    // Nº 344: a conta de teste tem acesso grátis (não gera pedido nem
    // cobrança) — por isso uma "assinatura de teste" feita SÓ com ela
    // nunca aparecia no admin: não existia pedido pago. Pra testar o
    // fluxo DE VERDADE, o botão abaixo segue pelo caminho real (pedido
    // + Pix + confirmação), e a assinatura paga consta nos assinantes
    // do admin marcada como TESTE, com WhatsApp, plano e validade.
    head('Acesso liberado — Débora Lins', 'Conta do dono com acesso permanente.');
    echo '<main class="plans"><h1>Acesso liberado</h1><p class="sub-ok">Conta do dono (teste): acesso grátis permanente a todo o conteúdo, sem vencimento e sem pagamento. Nesse modo, nenhuma assinatura é criada — nada aparece no admin.</p>'
       . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="test_real" value="1"><button class="btn-main" type="submit">Fazer assinatura de teste pelo fluxo real (pagar o Pix)</button></form>'
       . '<p>Pagando pelo fluxo real, a assinatura aparece na hora nos Assinantes do admin, marcada como TESTE.</p>'
       . '<a class="btn-main" href="' . e(site_url('')) . '">Voltar ao perfil</a></main>';
    foot(); exit;
}
// Nº 300 + Nº 376: POST sem login nunca gera Pix — manda pra página de login
// com retorno de COMPRA (buy=1): logou/criou a conta, volta já gerando o Pix.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$user) { header('Location: ' . login_url_for('assinar.php?buy=1')); exit; }
// Nº 376: o mesmo bloco roda no POST normal (logado, clicou em Pagar) E no
// retorno do cadastro/login com buy=1 (GET, já logado) — sem segundo clique.
if ($user && $plan && (($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) || $autoBuy)) {
    // Compra duplicada não cobra duas vezes: pedido pendente é REUSADO (reserva)
    // e reaberto no polling de confirmação, em vez de gerar outro pagamento.
    $st = db()->prepare("SELECT * FROM orders WHERE user_id=? AND plan_id=? AND status='pending' ORDER BY created_at DESC");
    $st->execute([$user['id'], (int)$plan['id']]); $order = $st->fetch(PDO::FETCH_ASSOC);
    // Nº 320: pedido pendente antigo acompanha o preço ATUAL do admin.
    if ($order) $order = refresh_pending_order_amount($order, (int)$plan['price_cents']);
    if (!$order) {
        $uniq = 'dl' . $user['id'] . 'p' . (int)$plan['id'] . 't' . time() . bin2hex(random_bytes(3));
        db()->prepare("INSERT INTO orders (uniq, user_id, plan_id, amount_cents, status, created_at) VALUES (?,?,?,?,'pending',?)")
            ->execute([$uniq, $user['id'], (int)$plan['id'], (int)$plan['price_cents'], time()]);
        $st = db()->prepare("SELECT * FROM orders WHERE uniq=?"); $st->execute([$uniq]); $order = $st->fetch(PDO::FETCH_ASSOC);
    }
    // Nº 319/320: cobrança criada pela API do LivePix com o valor TRAVADO
    // do pedido — que é o preço ATUAL do plano no admin (nº 326),
    // nunca um valor fixo no código — a pessoa cai NESSA cobrança, nunca na página
    // genérica de valor livre. Sem cobrança criada, nada de link genérico:
    // erro claro na tela e o motivo fica no registro de pagamentos.
    $checkout = $order ? livepix_checkout_for_order($order) : null;
    if ($checkout) { header('Location: ' . $checkout); exit; }
    pay_log('compra sem cobrança: pedido ' . ($order['uniq'] ?? '?') . ' ficou pendente, sem redirecionar pra página genérica');
    head('Pagamento indisponível — Débora Lins', 'Tente de novo em instantes.');
    echo '<main class="plans"><h1>Pagamento indisponível no momento</h1><p class="err">Não consegui gerar a sua cobrança de ' . e(money((int)$plan['price_cents'])) . ' agora. Seu pedido ficou salvo e nada foi cobrado — toque em Pagar com Pix de novo em alguns instantes.</p><a class="btn-main" href="' . e(site_url('assinar.php')) . '">Voltar e tentar de novo</a></main>';
    foot(); exit;
}
// Nº 287 (dono, 26/12): checkout com o DESIGN APROVADO
// (files/design-mockups/debora-design-checkout.webp) — layout, textos e
// tamanhos padronizados do template. No topo, 3 miniaturas das fotos REAIS
// da galeria do próprio site, todas do mesmo tamanho, com desfoque leve
// (quase visível) e cadeado no centro.
$thumbs = db()->query("SELECT * FROM posts WHERE COALESCE(exclusive,0)=0 ORDER BY created_at DESC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
$thumbs = array_values(array_filter($thumbs, fn($p) => format_enabled((string)$p['kind'])));
$thumbs = array_slice($thumbs, 0, 3);
$avatar = setting('avatar_file');
$priceTxt = plan_price_txt(); // nº 326: preco SEMPRE o atual do admin; sem plano, nenhum valor inventado
$perDayTxt = plan_per_day_txt();
$days = plan_days(); // nº 326: dias SEMPRE os atuais do admin
$isRenew = $user && (int)$user['sub_until'] > 0;

$icoBadge = '<svg class="ck-verified" viewBox="-2 -2 28 28" width="26" height="26" aria-label="Perfil verificado" overflow="visible"><path fill="#ec1163" d="M12 1.8l2.4 2 3.1-.3 1 3 3 1-.3 3.1 2 2.4-2 2.4.3 3.1-3 1-1 3-3.1-.3-2.4 2-2.4-2-3.1.3-1-3-3-1 .3-3.1z"/><path fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M8.4 12.3l2.4 2.4 4.8-5"/></svg>';
$icoCrown = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="#e3006a" d="M3 8.2l4.6 3L12 5l4.4 6.2L21 8.2l-1.7 9.3a1.6 1.6 0 0 1-1.6 1.3H6.3a1.6 1.6 0 0 1-1.6-1.3L3 8.2z"/></svg>';
$icoLock = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="#e3006a" d="M12 2.8a5 5 0 0 1 5 5V10h.6A2.4 2.4 0 0 1 20 12.4v7A2.6 2.6 0 0 1 17.4 22H6.6A2.6 2.6 0 0 1 4 19.4v-7A2.4 2.4 0 0 1 6.4 10H7V7.8a5 5 0 0 1 5-5zm0 2.4a2.6 2.6 0 0 0-2.6 2.6V10h5.2V7.8A2.6 2.6 0 0 0 12 5.2zm0 7.1a1.9 1.9 0 0 0-1 3.3v1.6a1 1 0 1 0 2 0v-1.6a1.9 1.9 0 0 0-1-3.3z"/></svg>';
$icoCheck = '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 12.5l5 5L19.5 7"/></svg>';
$icoHeart = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="#e3006a" d="M12 20.7C6.4 16.9 3 13.6 3 9.9 3 7.2 5.1 5 7.7 5c1.7 0 3.3.9 4.3 2.3C13 5.9 14.6 5 16.3 5 18.9 5 21 7.2 21 9.9c0 3.7-3.4 7-9 10.8z"/></svg>';
$icoShield = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#e3006a" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 2.6v5.2c0 4.6-3 8.4-7 10.2-4-1.8-7-5.6-7-10.2V5.6L12 3z"/><path d="M9 11.8l2.2 2.2 3.8-4.2"/></svg>';
$icoPix = '<svg viewBox="0 0 24 24" width="29" height="29" aria-hidden="true"><path fill="#fff" d="M12 2.6c.6 0 1.2.2 1.6.7l1.9 1.9a2.3 2.3 0 0 1-3.2 3.2L12 8.1l-.3.3a2.3 2.3 0 0 1-3.2-3.2l1.9-1.9c.4-.5 1-.7 1.6-.7zM2.6 12c0-.6.2-1.2.7-1.6l1.9-1.9a2.3 2.3 0 0 1 3.2 3.2L8.1 12l.3.3a2.3 2.3 0 0 1-3.2 3.2l-1.9-1.9a2.3 2.3 0 0 1-.7-1.6zM12 21.4c-.6 0-1.2-.2-1.6-.7l-1.9-1.9a2.3 2.3 0 0 1 3.2-3.2l.3-.3.3.3a2.3 2.3 0 0 1 3.2 3.2l-1.9 1.9c-.4.5-1 .7-1.6.7zM21.4 12c0 .6-.2 1.2-.7 1.6l-1.9 1.9a2.3 2.3 0 0 1-3.2-3.2l.3-.3-.3-.3a2.3 2.3 0 0 1 3.2-3.2l1.9 1.9c.5.4.7 1 .7 1.6z"/></svg>';
$icoBolt = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="#8a8f98" d="M13.2 2L4.5 13.2h5L8.8 22l8.7-11.2h-5L13.2 2z"/></svg>';
$icoCal = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8a8f98" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>';
$icoLockSm = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="#6f757d" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg>';
$icoCard = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#6f757d" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="M3 10h18"/></svg>';
$icoEyeOff = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#6f757d" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4l16 16"/><path d="M10.6 6.1A9.8 9.8 0 0 1 12 6c5 0 8.5 4.3 9.7 6a13.6 13.6 0 0 1-3 3.5M6.6 8A13.4 13.4 0 0 0 2.3 12c1.2 1.7 4.7 6 9.7 6 1.5 0 2.9-.4 4.1-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

head($isRenew ? 'Renovar acesso — Débora Lins' : 'Desbloqueie tudo agora — Débora Lins', 'Acesso a todas as fotos e aos vídeos curtos exclusivos da Débora Lins por ' . $priceTxt . ' durante ' . $days . ' dias.', 'assinar.php');
echo '<main class="checkout">';
// TOPO do template: avatar com selo, nome, @ e selo de conteúdo exclusivo
echo '<div class="ck-avatar-wrap"><div class="ck-avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</div><span class="ck-avatar-seal">' . $icoBadge . '</span></div>';
echo '<h2 class="ck-name">Débora Lins</h2><p class="ck-handle">@deboralins</p>';
echo '<p class="ck-pill">' . $icoCrown . '<span>Conteúdo exclusivo</span></p>';
echo '<h1 class="ck-title">Desbloqueie tudo<br><span class="ck-agora">agora</span></h1>';
echo '<p class="ck-sub">Assinatura mensal com acesso total</p>';
if ($user && has_active_sub($user)) {
    $d = sub_days_left($user);
    echo '<p class="sub-ok ck-note">Seu acesso está ativo até ' . date('d/m/Y', (int)$user['sub_until']) . ($d <= 5 ? ' — <strong>acaba em ' . $d . ($d === 1 ? ' dia' : ' dias') . '</strong>' : '') . '. Pagando agora, ganha mais ' . $days . ' dias a partir dessa data.</p>';
} elseif ($user && $isRenew) {
    echo '<p class="err ck-note">Seu acesso venceu. Pague de novo para voltar a ver tudo desbloqueado.</p>';
}
// 3 miniaturas REAIS da galeria, mesmo tamanho, desfoque leve + cadeado
echo '<div class="ck-thumbs">';
for ($i = 0; $i < 3; $i++) {
    $p = $thumbs[$i] ?? ($thumbs ? $thumbs[$i % count($thumbs)] : null);
    echo '<div class="ck-thumb">';
    if ($p) echo '<img src="' . e(site_url('media.php?id=' . (int)$p['id'] . '&thumb=1')) . '" alt="Prévia exclusiva da Débora Lins" width="300" height="300" loading="lazy">';
    echo '<span class="ck-thumb-lock">' . $icoLock . '</span></div>';
}
echo '</div>';
// Benefícios do template + nº 367 (dono, 28/12): MAIS UMA linha, no
// mesmo design das atuais — conversar com ela no WhatsApp todo dia
// (o botão do perfil leva o assinante ativo pro wa.me dela).
echo '<ul class="ck-benefits">'
   . '<li><span class="ck-check">' . $icoCheck . '</span>Todas as fotos liberadas</li>'
   . '<li><span class="ck-check">' . $icoCheck . '</span>Vídeos curtos exclusivos</li>'
   . '<li><span class="ck-check">' . $icoCheck . '</span>Conteúdo novo todo dia</li>'
   . '<li><span class="ck-check">' . $icoCheck . '</span>Conversar comigo diariamente no WhatsApp</li>'
   . '</ul>';
// Preço do template
echo '<div class="ck-pricebox"><p class="ck-price">' . e($priceTxt) . ' <span class="ck-per">por<br>' . $days . ' dias</span></p>'
   . '<p class="ck-perday">' . $icoHeart . '<span>' . ($perDayTxt !== '' ? 'sai por ' . e($perDayTxt) . ' por dia' : 'preço definido no plano atual') . '</span></p></div>';
echo '<p class="ck-discreet">' . $icoShield . '<span>Pagamento discreto via Pix, ninguém fica sabendo</span></p>';
// Botão verde do template — pagamento único do LivePix (modelo nº 270):
// logado, o POST cria/reusa o pedido pendente e leva ao LivePix com ref.
// Nº 300 (dono, 27/12) + Nº 376 (dono, 28/12): SEM conta/logado, o botão leva
// à PÁGINA DE LOGIN (WhatsApp + senha; quem não tem conta cria ali, na mesma
// tela) com retorno de COMPRA (assinar.php?buy=1) — logou/criou a conta, o
// fluxo segue DIRETO pro Pix, sem voltar pra esta página e sem segundo
// clique. Quem já chega logado vai direto pro Pix pelo POST, sem ver login.
if ($plan) {
    if ($user) echo '<form method="post" class="ck-form"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><button type="submit" class="ck-pay" data-buy="1">' . $icoPix . '<span>Pagar com Pix</span></button></form>';
    else echo '<a class="ck-pay" data-buy="1" href="' . e(login_url_for('assinar.php?buy=1')) . '">' . $icoPix . '<span>Pagar com Pix</span></a>';
}
echo '<div class="ck-notes">'
   . '<p>' . $icoBolt . '<span>Acesso liberado na hora que o Pix confirma</span></p>'
   . '<p>' . $icoCal . '<span>Sem cobrança automática: acabaram os ' . $days . ' dias,<br>você decide se renova</span></p>'
   . '</div>';
echo '<div class="ck-trust">'
   . '<div>' . $icoLockSm . '<span>Compra segura</span></div>'
   . '<div>' . $icoCard . '<span>Via Pix</span></div>'
   . '<div>' . $icoEyeOff . '<span>100% discreto</span></div>'
   . '</div>';
if (!$user) echo '<p class="ck-login">Já tem conta? <a href="' . e(login_url_for('assinar.php?buy=1')) . '">Entre aqui</a></p>';
echo '</main>';
foot();
