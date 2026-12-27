<?php
require __DIR__ . '/lib.php';
start_session();
// Nº 301 (dono, 27/12): NOVA ENTRADA — quem clica no link do site cai
// DIRETO NA CONVERSA: a primeira página passa a ser o chat (chat.php),
// SEM a tela de +18 na frente. Visitante sem conta é mandado pra conversa.
// Nº 307 (dono, 27/12) complementa: conversa só na PRIMEIRA visita —
// da segunda em diante a entrada vai direto pra página de compra.
// Quem JÁ TEM CONTA (login persistente) e entra direto no perfil segue o
// fluxo normal desta página — e a confirmação de +18, que NÃO some do
// site, aparece aqui na PORTA DO CONTEÚDO (idade.php), antes da grade.
$entryUser = current_user();
// Nº 307 (dono, 27/12): o CHAT é só pra PRIMEIRA vez. Quem já entrou
// antes neste aparelho/navegador (cookie persistente — ver
// entry_seen_before() em lib.php) ou já tem conta sem assinatura ativa
// entra DIRETO na página de compra (assinar.php, que mantém a porta
// +18 dela), sem passar pela conversa de novo. Assinante, dono e conta
// de teste seguem o fluxo normal do perfil abaixo, sem chat (nº 283).
$entryPrivileged = $entryUser && (has_active_sub($entryUser) || is_owner($entryUser) || is_owner_test($entryUser));
if (!$entryPrivileged) {
    if ($entryUser || entry_seen_before()) { header('Location: ' . site_url('assinar.php')); exit; }
    entry_mark_seen();
    header('Location: ' . site_url('chat.php')); exit;
}
if (!age_confirmed()) { header('Location: ' . age_gate_url('')); exit; }
$user = current_user();
track_visit(); // Nº 305: visita real do site (1 por visitante/dia)
$sub = has_active_sub($user);
$cover = setting('cover_file');
$avatar = setting('avatar_file');
$plan = avulso_plan();
$priceTxt = $plan ? money((int)$plan['price_cents']) : 'R$ 19,90'; // nº 320: fallback = preço atual do admin (27/12); com plano, vale sempre o do banco
$allPosts = db()->query("SELECT * FROM posts WHERE COALESCE(exclusive,0)=0 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$exclusivePosts = db()->query("SELECT * FROM posts WHERE COALESCE(exclusive,0)=1 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$nPhotos = (int)db()->query("SELECT COUNT(*) FROM posts WHERE kind='photo'")->fetchColumn();
$nVideos = (int)db()->query("SELECT COUNT(*) FROM posts WHERE kind='video'")->fetchColumn();
$nSubs = (int)db()->query("SELECT COUNT(*) FROM users WHERE sub_until > " . time() . " AND COALESCE(is_test,0)=0 AND phone<>'85991886568'")->fetchColumn();
// Nº 275, ajustado pelo nº 292: exibição pública = base 192 + reais. $nSubs (real) não muda; admin usa o real.
$nSubsPublic = public_subscribers_count($nSubs);
// Nº 285: formato desmarcado no admin some de tudo que é público na hora
// (feed, abas, Exclusivo e contadores); nada é apagado do banco.
$allPosts = array_values(array_filter($allPosts, fn($p) => format_enabled((string)$p['kind'])));
$exclusivePosts = array_values(array_filter($exclusivePosts, fn($p) => format_enabled((string)$p['kind'])));
if (!format_enabled('photo')) $nPhotos = 0;
if (!format_enabled('video')) $nVideos = 0;
$aba = $sub ? (($_GET['aba'] ?? '') === 'videos' ? 'videos' : 'fotos') : '';
if ($sub && $aba === 'videos' && !format_enabled('video')) $aba = 'fotos';
if ($sub && $aba === 'fotos' && !format_enabled('photo')) $aba = format_enabled('video') ? 'videos' : 'fotos';
$posts = $allPosts;
if ($sub && $aba === 'fotos') $posts = array_values(array_filter($allPosts, fn($p) => $p['kind'] === 'photo'));
if ($sub && $aba === 'videos') $posts = array_values(array_filter($allPosts, fn($p) => $p['kind'] === 'video'));

// Ícones SVG do template (desenhos, sem emoji)
$icoShare = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V4"/><path d="M8 7l4-4 4 4"/><path d="M5 12v7a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 19v-7"/></svg>';
$icoDotsV = '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>';
$icoDotsH = '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>';
$icoBack = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 5.5L8 12l6.5 6.5"/></svg>';
$icoChat = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5c-1.4 0-2.8-.3-4-.9L3 20l.9-5.5A8.5 8.5 0 1 1 21 11.5z"/><circle cx="8.2" cy="11.5" r=".4" fill="currentColor"/><circle cx="12" cy="11.5" r=".4" fill="currentColor"/><circle cx="15.8" cy="11.5" r=".4" fill="currentColor"/></svg>';
$icoBadge = '<svg class="verified" viewBox="-2 -2 28 28" width="22" height="22" aria-label="Perfil verificado" overflow="visible"><path fill="#ec1163" d="M12 1.8l2.4 2 3.1-.3 1 3 3 1-.3 3.1 2 2.4-2 2.4.3 3.1-3 1-1 3-3.1-.3-2.4 2-2.4-2-3.1.3-1-3-3-1 .3-3.1z"/><path fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M8.4 12.3l2.4 2.4 4.8-5"/></svg>';
$icoLock = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#fff" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg>';
$icoPlay = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="#fff" d="M8.5 5.8v12.4c0 .8.9 1.3 1.6.9l10-6.2c.6-.4.6-1.4 0-1.8l-10-6.2c-.7-.4-1.6.1-1.6.9z"/></svg>';
$icoFeed = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3.5h8L19 8.5v12H6z"/><path d="M13.5 3.5v5.5H19"/><path d="M9 13h6M9 16.5h6"/></svg>';
$icoMedia = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="M4 18l5.2-5.2a1.8 1.8 0 0 1 2.6 0L17 18"/></svg>';
$icoStar = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l2.3 4.9 5.4.7-4 3.7 1.1 5.3L12 16l-4.8 2.6L8.3 13.3l-4-3.7 5.4-.7z"/></svg>';
$fmtCount = function (int $n): string {
    if ($n >= 1000) { $v = $n / 1000; $s = $v >= 100 ? (string)round($v) : rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ','); return $s . ' mil'; }
    return (string)$n;
};

head('Débora — WhatsApp da Débora', 'Converse com a Débora no WhatsApp.');
echo '<main class="profile' . ($sub ? ' profile-sub' : ' profile-visitor') . '">';
// CAPA do template: degradê rosa com ondas, avatar sobreposto, ações sobre a capa
echo '<div class="cover' . ($sub ? ' cover-sub' : '') . '"' . ($cover ? ' style="background-image:url(' . e(site_url('uploads/' . $cover)) . ')"' : '') . ' role="img" aria-label="Capa do perfil">';
if ($sub) echo '<a class="cover-btn cover-back" href="' . e(site_url('')) . '" aria-label="Voltar">' . $icoBack . '</a>';
echo '<div class="cover-actions">';
if (!$sub) echo '<button type="button" class="cover-btn" id="shareBtn" aria-label="Compartilhar perfil">' . $icoShare . '</button>';
echo '<button type="button" class="cover-btn" id="menuBtn" aria-label="Menu do perfil" aria-expanded="false">' . ($sub ? $icoDotsH : $icoDotsV) . '</button>';
echo '<div class="cover-menu" id="coverMenu" hidden>';
if ($user) {
    echo '<a href="' . e(site_url('conta.php')) . '">Minha conta</a>';
    if (is_owner($user)) echo '<a href="' . e(site_url('admin/')) . '">Admin</a>';
} else {
    echo '<a href="' . e(site_url('entrar.php')) . '">Entrar</a>';
}
echo '</div></div></div>';
echo '<div class="avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</div>';
echo '<h1 class="profile-name">Débora Lins ' . $icoBadge . '</h1><p class="handle">@deboralins</p>';
// Nº 322: barrinha de dias restantes também no perfil do assinante/permanente (visível sem precisar abrir a conta)
if ($user && $sub) echo sub_bar_html($user);
if (!$sub) {
    // VISITANTE (mockup): contadores fotos / vídeos / assinantes com divisórias
    echo '<div class="counters"><div><strong>' . $fmtCount($nPhotos) . '</strong><span>fotos</span></div>'
       . '<div><strong>' . $fmtCount($nVideos) . '</strong><span>vídeos</span></div>'
       . '<div><strong>' . $fmtCount($nSubsPublic) . '</strong><span>assinantes</span></div></div>';
    echo '<div class="cta-stack"><a class="btn-subscribe" data-buy="1" href="' . e(site_url('assinar.php')) . '">Assinar · ' . e($priceTxt) . '</a>'
       . '<p class="cta-note">Acesso a 30 dias de conteúdos diários</p>'
       . '<a class="btn-chat" href="' . e(site_url('chat.php')) . '">' . $icoChat . '<span>Conversar comigo</span></a></div>';
} else {
    // ASSINANTE — nº 283 (dono, 26/12): assinante NÃO tem chat. Sem botão
    // 'Conversar comigo' nesta página (a regra falada do dono vale mais que
    // a imagem 2 aprovada, que tinha o botão). Só as abas Fotos / Vídeos.
    // Nº 313: as abas Fotos/Vídeos do assinante passam a viver DENTRO da
    // seção Mídias (abaixo), não mais soltas acima das Postagens.
}
$renderPost313 = function ($p) use ($sub, $icoLock, $icoPlay) {
    // Visitante: mídia TODA borrada, cadeado circular no canto (mockup).
    $locked = !$sub;
    // Nº 296: selo do CARROSSEL (1/N) na grade pública
    $exF296 = json_decode((string)($p['extra_files'] ?? ''), true);
    $carBadge296 = (is_array($exF296) && $exF296) ? '<span class="car-count">1/' . (count($exF296) + 1) . '</span>' : '';
    $carTotal296 = (is_array($exF296) && $exF296) ? (count($exF296) + 1) : 1;
    $h = '<article class="post">';
    if ($p['kind'] === 'photo') {
        if ($locked) {
            $h .= '<div class="media locked"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Publicação exclusiva para assinantes" width="400" height="400" loading="lazy"><span class="lockbadge">' . $icoLock . '</span>' . $carBadge296 . '</div>';
        } else {
            $h .= '<div class="media media-openable" role="button" tabindex="0" aria-label="Abrir foto em tela cheia" data-type="photo" data-full="' . e(site_url('media.php?id=' . $p['id'])) . '" data-count="' . $carTotal296 . '" data-caption="' . e($p['caption'] ?: '') . '"><img src="' . e(site_url('media.php?id=' . $p['id'])) . '" alt="' . e($p['caption'] ?: 'Foto da Débora Lins') . '" width="400" height="400" loading="lazy">' . $carBadge296 . '</div>';
        }
    } else {
        if ($locked) {
            $h .= '<div class="media locked"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Vídeo exclusivo para assinantes" width="400" height="400" loading="lazy"><span class="lockbadge">' . $icoLock . '</span></div>';
        } else {
            $h .= '<div class="media media-video media-openable" role="button" tabindex="0" aria-label="Abrir vídeo em tela cheia" data-type="video" data-full="' . e(site_url('media.php?id=' . $p['id'])) . '" data-count="1" data-caption="' . e($p['caption'] ?: '') . '"><video preload="metadata" src="' . e(site_url('media.php?id=' . $p['id'])) . '" width="400" height="300"></video><span class="playbadge">' . $icoPlay . '</span></div>';
        }
    }
    return $h . '</article>';
};
// Nº 313 (dono, 27/12): POSTAGENS = feed em COLUNA (uma publicação debaixo
// da outra, uma foto por vez, estilo feed do Instagram) — NÃO é grade.
echo '<section class="postagens-sec" id="postagens"><h2 class="section-title">Postagens</h2>';
echo '<div class="feed feed-vertical' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$allPosts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($allPosts as $p) { echo $renderPost313($p); }
echo '</div></section>';
// Nº 313: MÍDIAS = grade Pinterest (masonry, 2 lado a lado) do nº 311.
echo '<section class="midias-sec" id="midias"><h2 class="section-title">Mídias</h2>';
if ($sub) {
    echo '<nav class="tabs">'
       . (format_enabled('photo') ? '<a class="' . ($aba === 'fotos' ? 'on' : '') . '" href="' . e(site_url('?aba=fotos#midias')) . '">Fotos</a>' : '')
       . (format_enabled('video') ? '<a class="' . ($aba === 'videos' ? 'on' : '') . '" href="' . e(site_url('?aba=videos#midias')) . '">Vídeos</a>' : '')
       . '</nav>';
}
echo '<div class="feed feed-masonry' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$posts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($posts as $p) { echo $renderPost313($p); }
echo '</div></section>';
// EXCLUSIVO: pago à parte, por item, mesmo para assinante.
// Nº 313: Exclusivo também é grade Pinterest; SEM nenhum item, mostra
// o aviso 'Em breve' com a cara da página, no lugar da grade.
echo '<section class="exclusive" id="exclusivo"><h2>Exclusivo</h2><p class="hint">Conteúdos especiais vendidos separadamente: você paga só pelo item e ele libera só pra você, mesmo já sendo assinante.</p>';
if (!$exclusivePosts) echo '<div class="soon-card"><span class="soon-star">' . $icoStar . '</span><p class="soon-title">Em breve</p><p class="soon-sub">Novos conteúdos exclusivos chegando por aqui.</p></div>';
echo '<div class="feed feed-masonry feed-exclusive">';
foreach ($exclusivePosts as $p) {
    $unlocked = has_exclusive_access($user, $p);
    echo '<article class="post">';
    if ($unlocked) {
        if ($p['kind'] === 'photo') echo '<div class="media media-openable" role="button" tabindex="0" aria-label="Abrir foto em tela cheia" data-type="photo" data-full="' . e(site_url('media.php?id=' . $p['id'])) . '" data-count="1" data-caption="' . e($p['caption'] ?: '') . '"><img src="' . e(site_url('media.php?id=' . $p['id'])) . '" alt="' . e($p['caption'] ?: 'Conteúdo exclusivo da Débora Lins') . '" width="400" height="400" loading="lazy"></div>';
        else echo '<div class="media media-video media-openable" role="button" tabindex="0" aria-label="Abrir vídeo em tela cheia" data-type="video" data-full="' . e(site_url('media.php?id=' . $p['id'])) . '" data-count="1" data-caption="' . e($p['caption'] ?: '') . '"><video preload="metadata" src="' . e(site_url('media.php?id=' . $p['id'])) . '" width="400" height="300"></video><span class="playbadge">' . $icoPlay . '</span></div>';
    } else {
        echo '<div class="media locked"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Conteúdo exclusivo à venda" width="400" height="400" loading="lazy"><span class="lockbadge">' . $icoLock . '</span></div>';
        echo '<p class="ex-price">' . money((int)($p['price_cents'] ?? 0)) . '</p>'
           . '<a class="btn-small" data-buy="1" href="' . e(site_url('exclusivo.php?id=' . (int)$p['id'])) . '">Liberar por ' . money((int)($p['price_cents'] ?? 0)) . '</a>';
    }
    echo '</article>';
}
echo '</div></section>';
// RODAPÉ FIXO do mockup: barra inferior fixa, 3 abas com ÍCONES
echo '<nav class="bottomtabs" aria-label="Navegação do perfil">'
   . '<a class="on" href="#postagens"><span class="bt-ico">' . $icoFeed . '</span><span class="bt-label">Postagens</span><span class="bt-dot"></span></a>'
   . '<a href="#midias"><span class="bt-ico">' . $icoMedia . '</span><span class="bt-label">Mídias</span></a>'
   . '<a href="#exclusivo"><span class="bt-ico bt-star">' . $icoStar . '<i class="bt-spark"></i></span><span class="bt-label">Exclusivo</span></a>'
   . '</nav>';
echo '<script>(function(){'
   . 'var mb=document.getElementById("menuBtn"),cm=document.getElementById("coverMenu");'
   . 'if(mb&&cm){mb.addEventListener("click",function(ev){ev.stopPropagation();var open=cm.hidden;cm.hidden=!open;mb.setAttribute("aria-expanded",open?"true":"false")});'
   . 'document.addEventListener("click",function(){cm.hidden=true;mb.setAttribute("aria-expanded","false")});}'
   . 'var sb=document.getElementById("shareBtn");'
   . 'if(sb){sb.addEventListener("click",function(){var u=location.href.split("#")[0];'
   . 'if(navigator.share){navigator.share({title:document.title,url:u}).catch(function(){})} '
   . 'else if(navigator.clipboard){navigator.clipboard.writeText(u);sb.classList.add("copied");setTimeout(function(){sb.classList.remove("copied")},1200)}})}'
   . 'document.querySelectorAll(".media-video video").forEach(function(v){var b=v.parentNode.querySelector(".playbadge");if(!b)return;'
   . 'v.addEventListener("play",function(){b.style.display="none"});v.addEventListener("pause",function(){if(v.currentTime===0||v.ended)b.style.display=""});});'
   . '})();</script>';
// Nº 312 (dono, 27/12): VISUALIZADOR em tela cheia — tocar numa foto/vídeo
// LIBERADO abre em tela cheia, com fechar fácil, anterior/próxima (setas,
// teclado e deslize), legenda e contador. Vídeo toca no player do
// visualizador. Itens bloqueados (borrados) NÃO abrem.
echo '<div class="lightbox" id="lightbox" hidden role="dialog" aria-modal="true" aria-label="Visualizador de mídia">'
   . '<button type="button" class="lb-btn lb-close" id="lbClose" aria-label="Fechar">&times;</button>'
   . '<button type="button" class="lb-btn lb-prev" id="lbPrev" aria-label="Anterior">&#8249;</button>'
   . '<figure class="lb-stage"><img id="lbImg" alt="" hidden><video id="lbVideo" controls playsinline hidden></video>'
   . '<figcaption class="lb-meta"><span class="lb-count" id="lbCount"></span><span class="lb-caption" id="lbCaption"></span></figcaption></figure>'
   . '<button type="button" class="lb-btn lb-next" id="lbNext" aria-label="Próxima">&#8250;</button>'
   . '</div>';
echo '<script>(function(){'
   . 'var lb=document.getElementById("lightbox");if(!lb)return;'
   . 'var img=document.getElementById("lbImg"),vid=document.getElementById("lbVideo"),cap=document.getElementById("lbCaption"),cnt=document.getElementById("lbCount");'
   . 'var items=[],flat=[],cur=0,flatIdx=[];'
   . 'document.querySelectorAll(".media-openable").forEach(function(el){var base=el.getAttribute("data-full"),type=el.getAttribute("data-type")||"photo",n=parseInt(el.getAttribute("data-count")||"1",10)||1,cp=el.getAttribute("data-caption")||"";var start=flat.length;for(var i=0;i<n;i++){flat.push({src:i===0?base:base+(base.indexOf("?")>=0?"&":"?")+"idx="+i,type:type,caption:cp})}items.push({el:el,start:start,count:n});flatIdx.push(start);'
   . 'el.addEventListener("click",function(){openAt(start)});'
   . 'el.addEventListener("keydown",function(ev){if(ev.key==="Enter"||ev.key===" "){ev.preventDefault();openAt(start)}});});'
   . 'function show(i){if(!flat.length)return;cur=(i+flat.length)%flat.length;var it=flat[cur];'
   . 'if(it.type==="video"){img.hidden=true;img.removeAttribute("src");vid.hidden=false;vid.src=it.src;var pr=vid.play();if(pr&&pr.catch)pr.catch(function(){})} '
   . 'else{vid.pause();vid.hidden=true;vid.removeAttribute("src");vid.load();img.hidden=false;img.src=it.src;img.alt=it.caption||"Foto da Débora Lins"}'
   . 'cap.textContent=it.caption||"";cnt.textContent=(cur+1)+" / "+flat.length;'
   . 'var multi=flat.length>1;document.getElementById("lbPrev").style.display=multi?"":"none";document.getElementById("lbNext").style.display=multi?"":"none";}'
   . 'function openAt(i){show(i);lb.hidden=false;document.body.style.overflow="hidden";document.getElementById("lbClose").focus()}'
   . 'function closeLb(){lb.hidden=true;vid.pause();vid.removeAttribute("src");vid.load();img.removeAttribute("src");document.body.style.overflow=""}'
   . 'document.getElementById("lbClose").addEventListener("click",closeLb);'
   . 'document.getElementById("lbPrev").addEventListener("click",function(ev){ev.stopPropagation();show(cur-1)});'
   . 'document.getElementById("lbNext").addEventListener("click",function(ev){ev.stopPropagation();show(cur+1)});'
   . 'lb.addEventListener("click",function(ev){if(ev.target===lb)closeLb()});'
   . 'document.addEventListener("keydown",function(ev){if(lb.hidden)return;if(ev.key==="Escape")closeLb();else if(ev.key==="ArrowLeft")show(cur-1);else if(ev.key==="ArrowRight")show(cur+1)});'
   . 'var tx=null;lb.addEventListener("touchstart",function(ev){tx=ev.changedTouches[0].clientX},{passive:true});'
   . 'lb.addEventListener("touchend",function(ev){if(tx===null)return;var dx=ev.changedTouches[0].clientX-tx;tx=null;if(Math.abs(dx)>48)show(dx<0?cur+1:cur-1)},{passive:true});'
   . '})();</script>';
echo '</main>';
foot();
