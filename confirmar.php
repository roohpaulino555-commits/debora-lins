<?php
require __DIR__ . '/lib.php';
$user = current_user();
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
$uniq = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['o'] ?? ''));
$st = db()->prepare("SELECT o.*, p.label FROM orders o JOIN plans p ON p.id=o.plan_id WHERE o.uniq=? AND o.user_id=?");
$st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC);
// Nº 344: se ainda está pendente, RECONCILIA com o provedor na hora —
// o webhook pode não ter chegado/falhado, mas Pix pago NÃO fica sem
// ativar (e sem aparecer no admin). Consulta a cobrança na API oficial,
// confere o valor e ativa pelo mesmo caminho único do webhook.
if ($o && $o['status'] !== 'paid') {
    if (reconcile_pending_order($o)) {
        $st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC);
    }
}

// Nº 336: conferência automática (AJAX) — a página esperando pergunta
// sozinha a cada poucos segundos e troca pra tela de sucesso na hora
// que confirma, sem a pessoa precisar recarregar nem adivinhar nada.
if (isset($_GET['check'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['paid' => ($o && $o['status'] === 'paid')]);
    exit;
}

$paid = $o && $o['status'] === 'paid';
head('Confirmando pagamento — Débora Lins', 'Confirmação automática da sua assinatura.');
echo '<main class="auth paywait">';

if (!$o) {
    echo '<h1 class="pw-title">Pedido não encontrado</h1>'
       . '<p class="pw-text">Não encontrei esse pagamento nesta conta.</p>'
       . '<a class="btn-main pw-bigbtn" href="' . e(site_url('assinar.php')) . '">Voltar para assinar</a>';
} elseif ($paid) {
    // ESTADO 2 — CONFIRMOU (servidor): sucesso na voz dela + 1 botão grande.
    echo '<div id="pw-done">'
       . '<p class="pw-heart" aria-hidden="true">✓</p>'
       . '<h1 class="pw-title">Pagamento confirmado, meu amor!</h1>'
       . '<p class="pw-text">Sua assinatura está liberada.</p>'
       . '<p class="pw-love">Divirta-se, meu amor</p>'
       . '<a class="btn-main pw-bigbtn" href="' . e(site_url('')) . '">Acessar minhas fotos</a>'
       . '</div>';
} else {
    // ESTADO 1 — ESPERANDO: temporizador/progresso visível, letras
    // grandes e super explicativo; confere sozinho a cada 3 segundos.
    $checkUrl = site_url('confirmar.php?o=' . urlencode($uniq) . '&check=1');
    $profileUrl = site_url('');
    echo '<div id="pw-wait" data-check="' . e($checkUrl) . '" data-profile="' . e($profileUrl) . '">'
       . '<div class="pw-spinner" aria-hidden="true"></div>'
       . '<h1 class="pw-title">Confirmando seu pagamento</h1>'
       . '<p class="pw-text">Estamos confirmando seu pagamento, leva só uns instantes.</p>'
       . '<p class="pw-text pw-warn">Não feche esta página.</p>'
       . '<p class="pw-text">Seu plano: <strong>' . e($o['label']) . ' (' . money((int)$o['amount_cents']) . ')</strong></p>'
       . '<div class="pw-bar" role="progressbar" aria-label="Confirmando seu pagamento"><span id="pw-bar-fill"></span></div>'
       . '<p class="pw-timer">Tempo esperando: <strong id="pw-elapsed">0:00</strong></p>'
       . '<p class="pw-text pw-next">Vou conferir de novo em <strong id="pw-count">3</strong> segundos…</p>'
       // Nº 356: a espera NÃO é mais infinita e muda — depois de 2 min sem
       // confirmar, a página avisa, passa a conferir mais devagar e mostra
       // saída (conferir de novo / voltar ao perfil). Se o Pix já foi pago,
       // a reconciliação (nº 344/356) ativa sozinha numa dessas conferidas
       // ou na próxima abertura desta página/admin — nada fica perdido.
       . '<div id="pw-slow" hidden><p class="pw-text pw-warn">Está demorando mais que o normal. Se você já pagou o Pix, pode fechar e voltar aqui depois: assim que o pagamento cair, seu acesso libera sozinho nesta mesma página.</p>'
       . '<p><a class="btn-main pw-bigbtn" href="' . e(site_url('confirmar.php?o=' . urlencode($uniq))) . '">Já paguei — conferir de novo agora</a></p>'
       . '<p><a href="' . e(site_url('')) . '">Voltar ao perfil</a></p></div>'
       . '</div>'
       // Molde do estado de sucesso, montado pelo script na hora que confirma.
       . '<div id="pw-done" hidden>'
       . '<p class="pw-heart" aria-hidden="true">✓</p>'
       . '<h1 class="pw-title">Pagamento confirmado, meu amor!</h1>'
       . '<p class="pw-text">Sua assinatura está liberada.</p>'
       . '<p class="pw-love">Divirta-se, meu amor</p>'
       . '<a class="btn-main pw-bigbtn" id="pw-go" href="' . e($profileUrl) . '">Acessar minhas fotos</a>'
       . '</div>'
       . '<script>(function(){'
       . 'var box=document.getElementById("pw-wait"),done=document.getElementById("pw-done");'
       . 'var el=document.getElementById("pw-elapsed"),cd=document.getElementById("pw-count"),fill=document.getElementById("pw-bar-fill");'
       . 'var start=Date.now(),left=3,pollEvery=3;'
       . 'function fmt(s){return Math.floor(s/60)+":" + ("0"+(s%60)).slice(-2);}'
       . 'setInterval(function(){var s=Math.floor((Date.now()-start)/1000);if(el)el.textContent=fmt(s);if(fill)fill.style.width=Math.min(92,8+s*2)+"%";},500);'
       . 'setInterval(function(){left--;if(left<=0){left=pollEvery;check();}if(cd)cd.textContent=left;},1000);'
       . 'function check(){fetch(box.getAttribute("data-check"),{credentials:"same-origin",cache:"no-store"}).then(function(r){return r.json();}).then(function(j){if(j&&j.paid){box.hidden=true;done.hidden=false;window.scrollTo(0,0);}}).catch(function(){});}'
       // Nº 361: o código do nº 356 fazia left=Math.max(left,10) A CADA
       // segundo depois dos 2 min — a contagem nunca chegava a zero e a
       // página PARAVA de conferir pra sempre. Agora só desacelera o
       // intervalo (pollEvery=10) e a conferência continua sem parar.
       . 'setInterval(function(){var s=Math.floor((Date.now()-start)/1000);if(s>=120){var sl=document.getElementById("pw-slow");if(sl)sl.hidden=false;pollEvery=10;}},1000);'
       . 'check();'
       . '})();</script>';
}
echo '</main>';
foot();
