<?php
// Nº 324: RODAPÉ COMUM das páginas separadas — barra inferior com as
// 3 abas ligando cada uma à SUA página (sem âncoras na mesma tela):
// Postagens = index.php, Mídias = midias.php, Exclusivo =
// exclusivo-lista.php. A aba da página atual fica marcada (.on).
$abaOn = $paginaAtual ?? 'postagens';
echo '<nav class="bottomtabs" aria-label="Navegação do perfil">'
   . '<a' . ($abaOn === 'postagens' ? ' class="on"' : '') . ' data-track="nav_postagens" href="' . e(site_url('')) . '\"><span class="bt-ico">' . $icoFeed . '</span><span class="bt-label">Postagens</span>' . ($abaOn === 'postagens' ? '<span class="bt-dot"></span>' : '') . '</a>'
   . '<a' . ($abaOn === 'midias' ? ' class="on"' : '') . ' data-track="nav_midias" href="' . e(site_url('midias.php')) . '\"><span class="bt-ico">' . $icoMedia . '</span><span class="bt-label">Mídias</span>' . ($abaOn === 'midias' ? '<span class="bt-dot"></span>' : '') . '</a>'
   . '<a' . ($abaOn === 'exclusivo' ? ' class="on"' : '') . ' data-track="nav_exclusivo" href="' . e(site_url('exclusivo-lista.php')) . '\"><span class="bt-ico bt-star">' . $icoStar . '<i class="bt-spark"></i></span><span class="bt-label">Exclusivo</span>' . ($abaOn === 'exclusivo' ? '<span class="bt-dot"></span>' : '') . '</a>'
   . '</nav>';
echo '<script>(function(){'
   . 'var mb=document.getElementById("menuBtn"),cm=document.getElementById("coverMenu");'
   . 'if(mb&&cm){mb.addEventListener("click",function(ev){ev.stopPropagation();var open=cm.hidden;cm.hidden=!open;mb.setAttribute("aria-expanded",open?"true":"false")});'
   . 'document.addEventListener("click",function(){cm.hidden=true;mb.setAttribute("aria-expanded","false")});}'
   . 'var sb=document.getElementById("shareBtn");'
   . 'if(sb){sb.addEventListener("click",function(){var u="' . e(divulgacao_link('')) . '";'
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
   . '<span class="lb-lock" id="lbLock" hidden><span class="lb-lock-ico">' . ($icoLockBig ?? $icoLock ?? '') . '</span><a class="btn-unlock-img" data-buy="1" data-track="assinar" href="' . e(site_url('assinar.php')) . '">Desbloquear a imagem</a></span>'
   . '<figcaption class="lb-meta"><span class="lb-count" id="lbCount"></span><span class="lb-caption" id="lbCaption"></span></figcaption></figure>'
   . '<button type="button" class="lb-btn lb-next" id="lbNext" aria-label="Próxima">&#8250;</button>'
   . '</div>';
echo '<script>(function(){'
   . 'var lb=document.getElementById("lightbox");if(!lb)return;'
   . 'var img=document.getElementById("lbImg"),vid=document.getElementById("lbVideo"),cap=document.getElementById("lbCaption"),cnt=document.getElementById("lbCount");'
   . 'var items=[],flat=[],cur=0,flatIdx=[];'
   . 'document.querySelectorAll(".media-openable").forEach(function(el){var base=el.getAttribute("data-full"),type=el.getAttribute("data-type")||"photo",n=parseInt(el.getAttribute("data-count")||"1",10)||1,cp=el.getAttribute("data-caption")||"",lk=el.getAttribute("data-locked")==="1";var start=flat.length;for(var i=0;i<n;i++){flat.push({src:i===0?base:base+(base.indexOf("?")>=0?"&":"?")+"idx="+i,type:type,caption:cp,locked:lk})}items.push({el:el,start:start,count:n});flatIdx.push(start);'
   . 'el.addEventListener("click",function(ev){if(ev.target&&ev.target.closest&&ev.target.closest("a"))return;openAt(start)});'
   . 'el.addEventListener("keydown",function(ev){if(ev.key==="Enter"||ev.key===" "){ev.preventDefault();openAt(start)}});});'
   . 'function show(i){if(!flat.length)return;cur=(i+flat.length)%flat.length;var it=flat[cur];var lkEl=document.getElementById("lbLock");if(lkEl)lkEl.hidden=!it.locked;img.classList.toggle("lb-blurred",!!it.locked);'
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
