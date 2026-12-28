<?php
// Nº 357 (dono, 28/12): PÁGINA PRESENTINHO — página de funil pra ele
// mandar o link no Messenger. Design APROVADO pelo dono em
// files/design-mockups/debora-design-pagina-presentinho.webp (regra do
// template): UMA tela de celular, elementos grandes, fundo rosa claro.
// Comportamento: abre com 'Seu presentinho foi entregue' e DUAS fotos
// borradas, compactas, as duas visíveis ao mesmo tempo; tocou numa
// foto, ELA fica visível (a outra continua borrada); depois de abrir a
// primeira, a pessoa tem 30 SEGUNDOS pra olhar — acabou o tempo, as
// fotos borram de novo e TRANCAM (não abrem mais nesta visita). Embaixo,
// o gatilho 'E de onde essas vieram, tem muito mais...' e o botão
// 'Vem ver tudo agora', que leva pro PERFIL dela (de lá a pessoa
// assina e paga pelo fluxo normal — esta página NÃO vende nada).
// Nº 366 (dono, 28/12, SUBSTITUI a fonte do nº 358): as duas fotos da
// isca são SEMPRE as DUAS ÚLTIMAS IMAGENS PUBLICADAS NO PRÓPRIO SITE
// (o conteúdo das Postagens do admin), NÃO as do Facebook: a página
// sincroniza sozinha (gift_site_sync, lib.php) e usa esse par
// (settings presentinho_site_foto1/2, cópias locais em uploads/ —
// fora do deploy; os originais protegidos ficam em data/media/).
// Postou foto nova no site, o par atualiza sozinho. No admin, área
// PÁGINAS, ele só ACOMPANHA o par atual.
// Nº 383 (dono, 28/12): quando o tempo ACABA e as fotos travam, aparece
// LOGO ABAIXO DAS FOTOS um botão rosa bem visível 'Ver todas as fotos'
// (leva pro perfil) e, embaixo dele, a frase 'Seu tempo acabou, clique
// no botão rosa pra você ver mais fotos da Débora.' Vale tanto no
// travamento ao vivo (lockAll, JS) quanto ao abrir já trancado
// (servidor, $giftLocked373). O restante da página segue como estava.
// Página pública de funil:
// NÃO passa pelo portão de idade (quem chega do Messenger cai direto
// no presentinho; o portão 18+ continua na porta do perfil, destino do
// botão). Sem AdSense (site adulto, regra da ficha).
require __DIR__ . '/lib.php';
start_session();
entry_mark_seen();
track_visit();
track_page('presentinho'); // nº 377: entrada + visualização (link direto do Messenger conta igual)
// Nº 373 (dono, 28/12): o limite de 30s é POR APARELHO e fica guardado
// NO SISTEMA (gift_time, lib.php), somando todas as aberturas do link:
// reabrir NÃO zera. O estado vem do servidor antes de renderizar —
// aparelho que já usou tudo abre a página já trancado. Regra silenciosa:
// nenhum texto da página explica esta regra.
$giftState373 = gift_time_state();
$giftRemainingMs373 = (int)$giftState373['remaining_ms'];
$giftLocked373 = !empty($giftState373['locked']);
$giftSecs373 = (int)ceil($giftRemainingMs373 / 1000);
$giftPair366 = gift_site_sync(); // nº 366: par com as 2 últimas imagens publicadas no próprio site
$foto1 = (string)($giftPair366[0]['file'] ?? '');
$foto2 = (string)($giftPair366[1]['file'] ?? '');
$fotoV1 = (int)($giftPair366[0]['v'] ?? $giftPair366[0]['date'] ?? 0); // carimbo pra foto nova não ficar presa no cache do navegador
$fotoV2 = (int)($giftPair366[1]['v'] ?? $giftPair366[1]['date'] ?? 0);
track_impressions('presentinho', ($foto1 !== '' ? 1 : 0) + ($foto2 !== '' ? 1 : 0)); // nº 377: cada foto exibida = 1 impressão
$avatarF = trim(setting('avatar_file', ''));
if ($avatarF !== '' && !is_file(__DIR__ . '/uploads/' . basename($avatarF))) $avatarF = '';

head('Seu presentinho foi entregue — Débora Lins', 'A Débora preparou um presentinho pra você: duas fotos pra ver por 30 segundos. Toque pra revelar.', 'presentinho.php', 'assets/debora-previa-link-presentinho.jpg');
$eyeSvg = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#d6006d" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></svg>';
$lockSvg = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#8a6b76" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#8a6b76" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg>';
$heartSvg = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="#e84393" d="M12 21s-7.5-4.9-10-9.3C.4 8.6 2.3 5 5.7 5c2 0 3.4 1.1 4.3 2.4h4C15 6.1 16.4 5 18.4 5c3.4 0 5.3 3.6 3.6 6.7C19.5 16.1 12 21 12 21z" transform="scale(0.92) translate(1,0)"/></svg>';
$giftSvg = '<svg viewBox="0 0 24 24" width="64" height="64" aria-hidden="true"><rect x="4" y="10" width="16" height="10" rx="1.6" fill="#f06292"/><rect x="3" y="6.8" width="18" height="3.6" rx="1.4" fill="#ec407a"/><rect x="10.9" y="6.8" width="2.2" height="13.2" fill="#f8bbd0"/><path d="M12 6.8C10 6.8 7.6 5.9 7.6 4.3 7.6 2.9 9 2.2 10 2.7c1.2.6 2 2.3 2 4.1zm0 0c2 0 4.4-.9 4.4-2.5 0-1.4-1.4-2.1-2.4-1.6-1.2.6-2 2.3-2 4.1z" fill="#d81b60"/></svg>';
$checkSvg = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#1e9be0"/><path d="M8 12.6l2.7 2.7L16.4 9.4" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
$clockSvg = '<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="#d6006d" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.6"/><path d="M12 7.6V12l3 2"/></svg>';

$card = function (string $foto, string $n, int $v = 0) use ($eyeSvg, $giftLocked373) {
    if ($foto !== '') {
        // Nº 373: aparelho sem saldo já nasce trancado no servidor.
        $cls373 = $giftLocked373 ? ' locked' : '';
        $dis373 = $giftLocked373 ? ' disabled' : '';
        $pill373 = $giftLocked373 ? 'Tempo esgotado' : 'Toque pra revelar';
        return '<button type="button" class="p357-photo' . $cls373 . '" data-photo data-track="revelar"' . $dis373 . ' aria-label="Toque pra revelar a foto ' . $n . '">'
            . '<img src="' . e(site_url('uploads/' . $foto) . ($v > 0 ? '?v=' . $v : '')) . '" alt="Foto da Débora" width="450" height="600" loading="eager" draggable="false">'
            . '<span class="p357-pill">' . $eyeSvg . '<span data-pill-txt>' . $pill373 . '</span></span></button>';
    }
    return '<div class="p357-photo p357-empty" aria-hidden="true"><span class="p357-pill">' . $eyeSvg . '<span>Foto chegando</span></span></div>';
};
?>
<style>
.p357-wrap{min-height:100dvh;max-width:430px;margin:0 auto;padding:14px 18px calc(16px + env(safe-area-inset-bottom));display:flex;flex-direction:column;background:linear-gradient(180deg,#fff5f8 0%,#ffeef5 55%,#ffe3ef 100%);box-sizing:border-box}
.p357-head{display:flex;align-items:center;gap:11px}
.p357-ava{width:52px;height:52px;border-radius:50%;background:#f78fb8 center/cover no-repeat;color:#fff;font-weight:800;font-size:19px;display:flex;align-items:center;justify-content:center;border:3px solid #fff;box-shadow:0 2px 10px rgba(214,0,109,.25);flex:none}
.p357-name{font-size:21px;font-weight:800;color:#33101f;display:flex;align-items:center;gap:6px;line-height:1.1}
.p357-user{font-size:15px;color:#d6006d;margin-top:1px}
.p357-title{font-size:41px;line-height:1.04;font-weight:900;color:#33101f;margin:16px 0 0;letter-spacing:-.5px}
.p357-title .pk{color:#e0218a}
.p357-gift{float:right;margin:2px 0 0 8px;line-height:0}
.p357-sub{font-size:17.5px;color:#4a2436;margin:10px 0 0;display:flex;align-items:center;gap:6px}
.p357-sub strong{color:#e0218a}
.p357-photos{display:grid;grid-template-columns:1fr 1fr;gap:13px;margin-top:16px;flex:1 1 auto;min-height:0}
.p357-photo{position:relative;border:none;padding:0;border-radius:22px;overflow:hidden;background:linear-gradient(150deg,#f8a9c9,#e0218a 60%,#f78fb8);cursor:pointer;box-shadow:0 8px 22px rgba(214,0,109,.22);min-height:190px;width:100%;touch-action:manipulation;-webkit-tap-highlight-color:transparent}
.p357-photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;filter:blur(20px) saturate(1.15);transform:scale(1.18);transition:filter .45s ease,transform .45s ease;-webkit-user-select:none;user-select:none;-webkit-touch-callout:none}
.p357-photo.open img{filter:blur(0);transform:scale(1)}
.p357-photo.locked{cursor:default}
.p357-pill{position:absolute;left:50%;bottom:12px;transform:translateX(-50%);background:rgba(255,255,255,.95);color:#33101f;font-size:14.5px;font-weight:700;border-radius:999px;padding:8px 13px;display:flex;align-items:center;gap:6px;white-space:nowrap;box-shadow:0 3px 10px rgba(0,0,0,.15)}
.p357-photo.open .p357-pill{display:none}
.p357-photo.locked .p357-pill{color:#8a6b76}
.p357-empty{cursor:default;display:block}
.p357-clock{margin:15px auto 0;background:rgba(255,255,255,.92);border-radius:18px;padding:10px 16px;display:flex;align-items:center;gap:11px;box-shadow:0 4px 14px rgba(214,0,109,.13);max-width:340px}
.p357-clock p{margin:0;font-size:16px;color:#4a2436;line-height:1.3}
.p357-clock strong{color:#e0218a}
.p357-more{font-family:Georgia,'Times New Roman',serif;font-style:italic;font-size:21px;color:#d6006d;text-align:center;margin:15px 6px 0;line-height:1.3}
.p357-cta{margin-top:13px;display:flex;align-items:center;justify-content:center;gap:10px;background:linear-gradient(90deg,#d6006d,#f0439a);color:#fff;font-size:21px;font-weight:800;text-decoration:none;border-radius:999px;padding:16px 18px;box-shadow:0 10px 24px rgba(214,0,109,.4)}
.p357-cta .arr{background:rgba(255,255,255,.28);border-radius:50%;width:34px;height:34px;display:flex;align-items:center;justify-content:center;font-size:20px;line-height:1}
.p357-expired{display:none;margin-top:14px;text-align:center}
.p357-expired.show{display:block}
.p357-expired-btn{display:flex;align-items:center;justify-content:center;background:linear-gradient(90deg,#d6006d,#f0439a);color:#fff;font-size:21px;font-weight:800;text-decoration:none;border-radius:999px;padding:16px 18px;box-shadow:0 10px 24px rgba(214,0,109,.45)}
.p357-expired-txt{font-size:16.5px;color:#4a2436;line-height:1.35;margin:10px 4px 0}
</style>
<main class="p357-wrap">
  <div class="p357-head">
    <div class="p357-ava"<?php echo $avatarF ? ' style="background-image:url(' . e(site_url('uploads/' . $avatarF)) . ')"' : ''; ?>><?php echo $avatarF ? '' : 'DL'; ?></div>
    <div>
      <div class="p357-name">Débora Lins <?php echo $checkSvg; ?></div>
      <div class="p357-user">@deboralins</div>
    </div>
  </div>
  <h1 class="p357-title"><span class="p357-gift"><?php echo $giftSvg; ?></span>Seu <span class="pk">presentinho</span> foi entregue</h1>
  <p class="p357-sub">Toque nas fotos pra ver, <strong>meu amor</strong> <?php echo $heartSvg; ?></p>
  <div class="p357-photos">
    <?php echo $card($foto1, '1', $fotoV1); ?>
    <?php echo $card($foto2, '2', $fotoV2); ?>
  </div>
  <div class="p357-expired<?php echo $giftLocked373 ? ' show' : ''; ?>" id="p357-expired">
    <a class="p357-expired-btn" data-track="presentinho" href="<?php echo e(site_url('perfil.php')); ?>">Ver todas as fotos</a>
    <p class="p357-expired-txt">Seu tempo acabou, clique no botão rosa pra você ver mais fotos da Débora.</p>
  </div>
  <div class="p357-clock"><?php echo $clockSvg; ?><p id="p357-clock-txt"><?php if ($giftLocked373) { ?>O tempo acabou, amor. <strong>Quer ver tudo, sem pressa?</strong> É só vir comigo:<?php } else { ?>Depois de abrir, você tem <strong><?php echo $giftSecs373; ?> segundo<?php echo $giftSecs373 === 1 ? '' : 's'; ?></strong> pra olhar<?php } ?></p></div>
  <p class="p357-more">E de onde essas vieram,<br>tem muito mais...</p>
  <a class="p357-cta" data-track="presentinho" href="<?php echo e(site_url('perfil.php')); ?>">Vem ver tudo agora <span class="arr" aria-hidden="true">&rarr;</span></a>
</main>
<script>
(function(){
  var cards=[].slice.call(document.querySelectorAll('[data-photo]'));
  if(!cards.length)return;
  var txt=document.getElementById('p357-clock-txt');
  // Nº 373: o restante vem DO SERVIDOR (por aparelho, somando todas as
  // visitas) e é o servidor quem conta: begin/tick/stop em
  // presentinho-tempo.php. Este script só mostra a contagem que o
  // servidor devolve; recarregar a página não devolve tempo.
  var EP=<?php echo json_encode(site_url('presentinho-tempo.php')); ?>;
  var locked=<?php echo $giftLocked373 ? 'true' : 'false'; ?>;
  var revealed=false, counting=false, endAt=0, iv=null, hb=null;
  function post(a,cb){
    try{
      var body='a='+encodeURIComponent(a);
      fetch(EP,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body,keepalive:true,credentials:'same-origin'})
        .then(function(r){return r.json();}).then(function(j){if(cb)cb(j);}).catch(function(){if(cb)cb(null);});
    }catch(e){if(cb)cb(null);}
  }
  function beacon(a){
    try{
      var body='a='+encodeURIComponent(a);
      if(navigator.sendBeacon){navigator.sendBeacon(EP,new Blob([body],{type:'application/x-www-form-urlencoded'}));}
      else{post(a,null);}
    }catch(e){}
  }
  function lockAll(){
    locked=true; counting=false;
    cards.forEach(function(c){
      c.classList.remove('open'); c.classList.add('locked'); c.disabled=true;
      // Nº 363: desfaz também o estilo inline do revelar (borra de novo de verdade)
      var im=c.querySelector('img'); if(im){im.style.filter='blur(20px) saturate(1.15)';im.style.transform='scale(1.18)';}
      var pl=c.querySelector('.p357-pill'); if(pl)pl.style.display='';
      var p=c.querySelector('[data-pill-txt]'); if(p)p.textContent='Tempo esgotado';
    });
    if(txt)txt.innerHTML='O tempo acabou, amor. <strong>Quer ver tudo, sem pressa?</strong> É só vir comigo:';
    var exp=document.getElementById('p357-expired'); if(exp)exp.classList.add('show');
    if(iv)clearInterval(iv);
    if(hb)clearInterval(hb);
  }
  function showLeft(){
    var left=Math.max(0,Math.ceil((endAt-Date.now())/1000));
    if(txt)txt.innerHTML='Você tem <strong>'+left+' segundo'+(left===1?'':'s')+'</strong> pra olhar';
    if(left<=0){post('stop',null);lockAll();}
  }
  function applyServer(j){
    if(!j)return;
    if(j.locked||j.remaining_ms<=0){lockAll();return;}
    endAt=Date.now()+j.remaining_ms;
    showLeft();
  }
  function startCounting(){
    if(locked||counting)return;
    counting=true;
    post('begin',function(j){
      if(!counting)return;
      applyServer(j);
      if(locked)return;
      if(iv)clearInterval(iv); iv=setInterval(showLeft,250);
      if(hb)clearInterval(hb); hb=setInterval(function(){if(counting)post('tick',applyServer);},2000);
    });
  }
  function stopCounting(){
    if(!counting)return;
    counting=false;
    if(iv)clearInterval(iv);
    if(hb)clearInterval(hb);
    beacon('stop');
  }
  if(locked)lockAll();
  window.addEventListener('pagehide',stopCounting);
  document.addEventListener('visibilitychange',function(){
    if(document.hidden){stopCounting();}
    else if(revealed&&!locked){startCounting();}
  });
  cards.forEach(function(c){
    // Nº 363 (URGENTE): revelar TEM que funcionar no TOQUE (celular).
    // Além do click, ouve pointerup/touchend; e além da classe .open,
    // tira o borrão também por estilo inline na imagem. Cada cartão
    // revela só a própria foto; a contagem (do servidor, nº 373)
    // começa no 1º toque e soma com o que este aparelho já usou.
    function reveal(){
      if(locked||c.classList.contains('open'))return;
      c.classList.add('open');
      var im=c.querySelector('img'); if(im){im.style.filter='blur(0px)';im.style.transform='scale(1)';}
      var pl=c.querySelector('.p357-pill'); if(pl)pl.style.display='none';
      if(!revealed){revealed=true;startCounting();}
    }
    c.addEventListener('click',reveal);
    c.addEventListener('pointerup',reveal);
    c.addEventListener('touchend',function(ev){ev.preventDefault();reveal();},{passive:false});
    c.addEventListener('contextmenu',function(ev){ev.preventDefault();});
  });
})();
</script>
<?php foot(); ?>
