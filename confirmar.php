<?php
require __DIR__ . '/lib.php';
// Nº 370 (dono, 28/12, URGENTE): pós-pagamento em BRANCO — a página só
// mostrava o sucesso depois de atualizar na mão. CAUSA: esta página
// reconciliava com a API do provedor (reconcile_pending_order: consulta
// individual + listagem + casamento órfão, cada chamada com timeout de
// 20s, encadeadas) ANTES de desenhar qualquer byte. Na 1ª carga depois
// do Pix, essa cadeia demorava/estourava e a resposta vinha vazia
// (branco total, sem nem o estado de espera); na atualização manual o
// pedido já estava 'paid' (webhook/servidor), a reconciliação era
// pulada e a tela de sucesso desenhava na hora — exatamente o sintoma
// do print. CORREÇÃO (nº 370): (1) a carga HTML NUNCA reconcilia nem
// espera a API: lê só o banco (rápido) e desenha NA HORA o estado de
// espera (ou o sucesso, se já estiver pago) — página em branco fica
// impossível por espera da API; (2) a reconciliação roda só dentro do
// check AJAX, protegida por try/catch, e o check SEMPRE devolve JSON;
// (3) headers no-store: o retorno do checkout nunca recebe cópia
// velha/em branco do cache do navegador; (4) CSS crítico da espera
// inline na página: mesmo com o style.css em cache antigo/falhando,
// spinner, textos e botão aparecem; (5) polling SERIAL (uma consulta
// por vez, com timeout no fetch) + reconferência imediata ao voltar/
// restaurar a aba (pageshow, visibilitychange e focus) — quando o
// pagamento confirma, troca sozinha pra tela de sucesso com o botão
// 'Acessar minhas fotos' (nº 336), sem atualizar e sem tocar em nada;
// (6) sem JavaScript, meta refresh recarrega a página (agora leve) até
// o sucesso aparecer; se nenhuma consulta responder por 45s, a
// própria página se recarrega uma vez e recomeça vendo a espera.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
$user = current_user();
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
$uniq = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['o'] ?? ''));
$st = db()->prepare("SELECT o.*, p.label FROM orders o JOIN plans p ON p.id=o.plan_id WHERE o.uniq=? AND o.user_id=?");
$o = null; $loadError = false;
try { $st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC) ?: null; }
catch (Throwable $ex370) { $loadError = true; pay_log('nº 370: erro lendo o pedido ' . $uniq . ' na confirmação: ' . $ex370->getMessage()); }

// Nº 336/370: conferência automática (AJAX) — é AQUI (e no webhook/
// servidor) que a reconciliação com o provedor acontece, nunca na
// carga HTML. try/catch em volta de tudo: o check sempre responde
// JSON com paid true/false, nunca uma página em branco/500.
if (isset($_GET['check'])) {
    $paidCheck = ($o && $o['status'] === 'paid');
    if (!$paidCheck && $o) {
        // Nº 344: se ainda está pendente, RECONCILIA com o provedor —
        // o webhook pode não ter chegado/falhado, mas Pix pago NÃO fica
        // sem ativar. Consulta a cobrança na API oficial, confere o
        // valor e ativa pelo mesmo caminho único do webhook.
        try {
            if (reconcile_pending_order($o)) {
                $st->execute([$uniq, $user['id']]); $o = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                $paidCheck = ($o && $o['status'] === 'paid');
            }
        } catch (Throwable $ex370c) {
            pay_log('nº 370: reconciliação no check falhou pro pedido ' . $uniq . ' (página segue esperando e tentando): ' . $ex370c->getMessage());
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['paid' => $paidCheck, 'found' => (bool)$o]);
    exit;
}

$paid = $o && $o['status'] === 'paid';
track_page('confirmar'); // nº 377: página sem rastreio nenhum — conta a partir de agora
head('Confirmando pagamento — Débora Lins', 'Confirmação automática da sua assinatura.');
// Nº 370: CSS crítico inline da tela de confirmação — garante espera/
// sucesso visíveis mesmo se o assets/style.css estiver em cache
// antigo ou falhar; o desenho completo continua no style.css.
echo '<style>.paywait{text-align:center}.pw-spinner{width:64px;height:64px;margin:14px auto 6px;border-radius:50%;border:7px solid #fbe3ee;border-top-color:#e3006a;animation:pw370spin 1s linear infinite}@keyframes pw370spin{to{transform:rotate(360deg)}}.pw-title{font-size:34px;line-height:1.2;margin:18px 0 10px}.pw-text{font-size:21px;line-height:1.5;margin:10px 0}.pw-bigbtn{display:block;width:100%;text-align:center;font-size:26px;padding:20px 16px}[hidden]{display:none!important}</style>';
echo '<main class="auth paywait">';

if ($loadError) {
    // Nº 370: nem erro de leitura deixa a página em branco — espera
    // visível e recarregamento sozinho até conseguir ler o pedido.
    echo '<div class="pw-spinner" aria-hidden="true"></div>'
       . '<h1 class="pw-title">Confirmando seu pagamento</h1>'
       . '<p class="pw-text">Estamos confirmando seu pagamento, leva só uns instantes.</p>'
       . '<noscript><meta http-equiv="refresh" content="5"></noscript>'
       . '<script>setTimeout(function(){location.reload()},5000);</script>';
} elseif (!$o) {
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
    $selfUrl = site_url('confirmar.php?o=' . urlencode($uniq));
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
       // Nº 356: a espera NÃO é infinita e muda — depois de 2 min sem
       // confirmar, a página avisa, passa a conferir mais devagar e mostra
       // saída (conferir de novo / voltar ao perfil).
       . '<div id="pw-slow" hidden><p class="pw-text pw-warn">Está demorando mais que o normal. Se você já pagou o Pix, pode fechar e voltar aqui depois: assim que o pagamento cair, seu acesso libera sozinho nesta mesma página.</p>'
       . '<p><a class="btn-main pw-bigbtn" href="' . e($selfUrl) . '">Já paguei — conferir de novo agora</a></p>'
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
       // Nº 370: sem JavaScript, a página se recarrega sozinha (a carga
       // agora é leve, sem reconciliação) até o sucesso aparecer.
       . '<noscript><meta http-equiv="refresh" content="6;url=' . e($selfUrl) . '"></noscript>'
       . '<script>(function(){'
       . 'var box=document.getElementById("pw-wait"),done=document.getElementById("pw-done");'
       . 'var el=document.getElementById("pw-elapsed"),cd=document.getElementById("pw-count"),fill=document.getElementById("pw-bar-fill");'
       . 'var start=Date.now(),left=3,pollEvery=3,inFlight=false,stopped=false,lastAnswer=Date.now();'
       . 'function fmt(s){return Math.floor(s/60)+":" + ("0"+(s%60)).slice(-2);}'
       . 'setInterval(function(){var s=Math.floor((Date.now()-start)/1000);if(el)el.textContent=fmt(s);if(fill)fill.style.width=Math.min(92,8+s*2)+"%";'
       // Nº 361/370: depois de 2 min só desacelera (pollEvery=10) e mostra
       // a saída — a conferência continua, nunca trava a contagem.
       . 'if(s>=120){var sl=document.getElementById("pw-slow");if(sl)sl.hidden=false;pollEvery=10;}'
       // Nº 370: nenhuma resposta por 45s (consulta pendurada) — recarrega
       // uma vez; a página nova desenha a espera na hora e recomeça.
       . 'if(!stopped&&Date.now()-lastAnswer>45000){stopped=true;location.reload();}'
       . '},500);'
       . 'setInterval(function(){if(stopped||inFlight)return;left--;if(left<=0){left=pollEvery;check();}if(cd)cd.textContent=Math.max(left,0);},1000);'
       . 'function showDone(){stopped=true;box.hidden=true;done.hidden=false;window.scrollTo(0,0);}'
       . 'function check(){'
       . 'if(inFlight||stopped)return;inFlight=true;'
       . 'var ctl=("AbortController" in window)?new AbortController():null;'
       . 'var to=ctl?setTimeout(function(){try{ctl.abort()}catch(e){}},25000):null;'
       . 'fetch(box.getAttribute("data-check"),{credentials:"same-origin",cache:"no-store",signal:ctl?ctl.signal:undefined}).then(function(r){return r.json();}).then(function(j){lastAnswer=Date.now();if(j&&j.paid){showDone();}}).catch(function(){}).then(function(){if(to)clearTimeout(to);inFlight=false;left=pollEvery;});'
       . '}'
       // Nº 370: retorno do checkout — voltar, restaurar a aba (bfcache),
       // trocar de aba de volta ou só tocar na janela reconferem NA HORA.
       . 'window.addEventListener("pageshow",function(){lastAnswer=Date.now();check();});'
       . 'document.addEventListener("visibilitychange",function(){if(!document.hidden){check();}});'
       . 'window.addEventListener("focus",function(){check();});'
       . 'check();'
       . '})();</script>';
}
echo '</main>';
foot();
