<?php
// Nº 324 (dono, 27/12): TOPO COMUM das páginas SEPARADAS do perfil.
// Postagens (index.php), Mídias (midias.php) e Exclusivo
// (exclusivo-lista.php) são PÁGINAS SEPARADAS, cada uma na sua aba —
// nunca mais as três seções juntas na mesma tela (correção do nº 313).
// Este parcial carrega os dados, o cabeçalho do perfil (capa, avatar,
// contadores/CTA) e o render de cada publicação; cada página inclui
// este arquivo, renderiza SÓ a sua seção e inclui perfil-rodape.php.
// Espera $paginaAtual = 'postagens'|'midias'|'exclusivo' e $user já
// resolvido pela página chamadora (a entrada chat/assinar é só do index).
$sub = has_active_sub($user);
$cover = setting('cover_file');
$avatar = setting('avatar_file');
$plan = avulso_plan();
$priceTxt = plan_price_txt(); // nº 326: preco SEMPRE o atual do admin; sem plano, o botao sai sem valor (nada inventado)
$daysTxt = plan_days_txt();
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
// Nº 372 (dono, 28/12): formato DESMARCADO no admin some do contador
// do perfil — o bloco do formato NÃO é impresso (nada de mostrar 0).
// Marcado de novo, o bloco volta. Ver a montagem dos contadores abaixo.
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
// Nº 347 (dono, 27/12): LOGO OFICIAL DO WHATSAPP (glifo preenchido) no
// botão de conversar do perfil — não é mais o balão genérico.
// Nº 350 (dono, 27/12, complemento do nº 347): botão VERDE inteiro (verde
// do WhatsApp #25D366, ver .btn-whatsapp no CSS), logo BRANCA por cima.
$icoWhatsApp = '<svg class="wa-logo" viewBox="0 0 24 24" width="22" height="22" fill="#fff" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>';
$icoBadge = '<svg class="verified" viewBox="-2 -2 28 28" width="22" height="22" aria-label="Perfil verificado" overflow="visible"><path fill="#ec1163" d="M12 1.8l2.4 2 3.1-.3 1 3 3 1-.3 3.1 2 2.4-2 2.4.3 3.1-3 1-1 3-3.1-.3-2.4 2-2.4-2-3.1.3-1-3-3-1 .3-3.1z"/><path fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M8.4 12.3l2.4 2.4 4.8-5"/></svg>';
$icoLock = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#fff" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 7.83-1.17"/><circle cx="12" cy="15" r="1.6" fill="#e3006a" stroke="none"/></svg>';
// Nº 386 (dono, 29/12): cadeado MAIOR, central, do borrado do não assinante.
// Nº 387 (dono, 29/12): cadeado GRANDE aposentado — vale só o
// cadeadozinho PEQUENO dentro da pílula 'Desbloquear a foto'
// (.btn-unlock-img, ver CSS). $icoLockBig segue definido porque o
// lightbox (perfil-rodape.php) ainda o referencia como reserva.
// Nº 388 (dono, 29/12, CORREÇÃO com desenho aprovado
// files/botao-desbloquear-mockup-v1.jpg): o cadeado é ABERTO — a
// argola NÃO fecha do lado direito (a ponta fica levantada, sem
// encostar no corpo). Nos nº 386/387 a argola fechava dos dois
// lados (cadeado trancado), fora do desenho.
$icoLockBig = '<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#fff" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 7.83-1.17"/><circle cx="12" cy="15" r="1.6" fill="#e3006a" stroke="none"/></svg>';
$icoPlay = '<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path fill="#fff" d="M8.5 5.8v12.4c0 .8.9 1.3 1.6.9l10-6.2c.6-.4.6-1.4 0-1.8l-10-6.2c-.7-.4-1.6.1-1.6.9z"/></svg>';
$icoFeed = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3.5h8L19 8.5v12H6z"/><path d="M13.5 3.5v5.5H19"/><path d="M9 13h6M9 16.5h6"/></svg>';
$icoMedia = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="M4 18l5.2-5.2a1.8 1.8 0 0 1 2.6 0L17 18"/></svg>';
$icoStar = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l2.3 4.9 5.4.7-4 3.7 1.1 5.3L12 16l-4.8 2.6L8.3 13.3l-4-3.7 5.4-.7z"/></svg>';
$fmtCount = function (int $n): string {
    if ($n >= 1000) { $v = $n / 1000; $s = $v >= 100 ? (string)round($v) : rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ','); return $s . ' mil'; }
    return (string)$n;
};
$titulos324 = [
  'postagens' => ['Postagens — Débora Lins', 'Feed de publicações da Débora Lins, uma debaixo da outra.', ''],
  'midias' => ['Mídias — Débora Lins', 'Grade de fotos e vídeos da Débora Lins.', 'midias.php'],
  'exclusivo' => ['Exclusivo — Débora Lins', 'Conteúdos exclusivos da Débora Lins, vendidos separadamente por item.', 'exclusivo-lista.php'],
];
[$titulo324, $desc324, $path324] = $titulos324[$paginaAtual] ?? $titulos324['postagens'];
// Nº 437 (dono, 30/12): prévia do link do PERFIL — TROCA a imagem do
// nº 385 (banner com a palavra WhatsApp) pelo símbolo do WhatsApp
// (balão verde com telefone branco sobre fundo verde) que o dono mandou.
// Só a página do perfil (Postagens: index e /perfil, que são a mesma
// vitrine) passa essa imagem como og:image/twitter:image, hospedada
// no próprio site em assets/, igual ao Presentinho (nº 374). Título
// e descrição seguem os neutros de sempre (nº 314); Mídias e
// Exclusivo não ganham a prévia e a prévia do Presentinho não muda.
$ogImage384 = ($paginaAtual === 'postagens') ? 'assets/debora-previa-perfil-simbolo-whatsapp.jpg' : '';
head($titulo324, $desc324, $path324, $ogImage384);
// Nº 388 (dono, 29/12, CORREÇÃO com desenho aprovado): estilo CRÍTICO
// da pílula embutido na própria página. Nos nº 386/387 a pílula só
// existia no style.css externo, cuja versão (?v=) nunca mudou: o
// aparelho de quem já tinha visitado seguia com a folha ANTIGA em
// cache e via o texto apagado no canto, sem botão rosa e sem
// cadeado. Com a regra embutida aqui (e a versão do CSS nova, nº 388
// no lib.php), a pílula rosa central aparece sempre, em qualquer
// aparelho. Vale pra grade do perfil, Postagens, Mídias e tela cheia.
echo '<style>'
   . '.profile .media.locked{position:relative}'
   . '.lockcenter{position:absolute;inset:0;z-index:3;display:flex;align-items:center;justify-content:center;padding:12px;box-sizing:border-box;text-align:center;pointer-events:none}'
   . '.btn-unlock-img{pointer-events:auto;display:inline-flex;align-items:center;gap:6px;background:#e3006a;color:#fff;font-weight:800;font-size:12.5px;line-height:1.2;text-decoration:none;padding:7px 12px;border-radius:999px;box-shadow:0 3px 10px rgba(0,0,0,.28);max-width:92%;white-space:nowrap}'
   . '.btn-unlock-ico{display:inline-flex;align-items:center;line-height:0;flex:none}'
   . '.btn-unlock-ico svg{width:13px;height:13px}'
   . '.btn-unlock-img:active{background:#c4005c}'
   . '.lb-lock{position:absolute;inset:0;z-index:3;display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box;text-align:center}'
   . '.lb-lock[hidden]{display:none}'
   . '</style>';
echo '<main class="profile' . ($sub ? ' profile-sub' : ' profile-visitor') . '">';
// CAPA do template: degradê rosa com ondas, avatar sobreposto, ações sobre a capa
echo '<div class="cover' . ($sub ? ' cover-sub' : '') . '"' . ($cover ? ' style="background-image:url(' . e(site_url('uploads/' . $cover)) . ')"' : '') . ' role="img" aria-label="Capa do perfil">';
if ($sub) echo '<a class="cover-btn cover-back" data-track="nav_postagens" href="' . e(site_url('')) . '\" aria-label="Voltar">' . $icoBack . '</a>';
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
// Nº 355 (dono, 27/12): BIO DO ADMIN NO PERFIL — a descrição salva na
// aba Perfil do admin (setting 'bio') tem que aparecer AQUI, embaixo
// do nome/@, e mudar no site sempre que ele editar no admin. Antes
// este arquivo nunca lia setting('bio'): salvava no admin e não
// aparecia em nenhuma página pública. Sem bio salva, nada é exibido
// (nenhum texto inventado no lugar).
$bio355 = trim((string)setting('bio', ''));
if ($bio355 !== '') echo '<p class="bio profile-bio">' . nl2br(e($bio355)) . '</p>';
// Nº 322: barrinha de dias restantes também no perfil do assinante/permanente (visível sem precisar abrir a conta)
if ($user && $sub) echo sub_bar_html($user);
if (!$sub) {
    // VISITANTE (mockup): contadores fotos / vídeos / assinantes com divisórias
    // Nº 372: só entra no HTML o contador de formato MARCADO no admin
    // (nº 285); vídeo (ou foto) desmarcado some daqui, sem mostrar zero.
    echo '<div class="counters">'
       . (format_enabled('photo') ? '<div><strong>' . $fmtCount($nPhotos) . '</strong><span>fotos</span></div>' : '')
       . (format_enabled('video') ? '<div><strong>' . $fmtCount($nVideos) . '</strong><span>vídeos</span></div>' : '')
       . '<div><strong>' . $fmtCount($nSubsPublic) . '</strong><span>assinantes</span></div></div>';
    // Nº 347 (dono, 27/12): ASSINAR vai DIRETO pra compra (assinar.php),
    // sem passar pela conversa.
    // Nº 367 (dono, 28/12, reverte o nº 359 com comportamento novo): o
    // botão verde 'Conversar comigo no WhatsApp' VOLTA ao perfil. Quem
    // NÃO é assinante (ou está deslogado) clica e vai pro CHECKOUT
    // (assinar.php) — nunca pro WhatsApp de verdade.
    // Nº 380 (dono, 28/12): TESTE DE CONVERSÃO provisório — texto do botão principal vira 'Ver fotos por <preço do admin>'; preço continua vindo de plan_price_txt() (nº 326), nunca fixo. Mesmo botão/contador (data-track="assinar", data-buy=1); 'Pagar com Pix' do checkout não muda. Reverter = voltar este texto para 'Assinar'.
    // Nº 438 (dono, 30/12): o texto agora vem do ADMIN (Configurações >
    // 'Texto do botão de assinatura', subscribe_button_text() em lib.php),
    // lido do banco a cada abertura, sem cache (nº 353); {preco} no texto
    // vira o preço atual do admin. Mesmo destino (assinar.php) e mesma
    // contagem (data-track="assinar", data-buy=1).
    echo '<div class="cta-stack"><a class="btn-subscribe" data-buy="1" data-track="assinar" href="' . e(site_url('assinar.php')) . '">' . e(subscribe_button_text()) . '</a>'
       . '<p class="cta-note">Acesso a ' . e($daysTxt) . ' de conteúdos diários</p>'
       . '<a class="btn-chat btn-whatsapp" data-track="whatsapp" href="' . e(site_url('assinar.php')) . '">' . $icoWhatsApp . 'Conversar comigo no WhatsApp</a></div>';
} else {
    // ASSINANTE — nº 367: assinante ATIVO clica no botão do WhatsApp e
    // abre o WhatsApp dela de verdade (wa.me). O destino vem do admin
    // (Configurações: 'Link do WhatsApp da Débora', setting
    // debora_whatsapp_link). Sem link configurado (ou link inválido),
    // o botão aparece mas NÃO abre nada externo.
    $waLink367 = trim((string)setting('debora_whatsapp_link', ''));
    if ($waLink367 !== '' && !preg_match('#^https?://#i', $waLink367) && stripos($waLink367, 'wa.me/') === 0) $waLink367 = 'https://' . $waLink367;
    if (!preg_match('#^https?://(wa\.me|api\.whatsapp\.com)/#i', $waLink367)) $waLink367 = '';
    echo '<div class="cta-stack">';
    if ($waLink367 !== '') echo '<a class="btn-chat btn-whatsapp" data-track="whatsapp" href="' . e($waLink367) . '" target="_blank" rel="noopener">' . $icoWhatsApp . 'Conversar comigo no WhatsApp</a>';
    else echo '<button type="button" class="btn-chat btn-whatsapp" aria-disabled="true">' . $icoWhatsApp . 'Conversar comigo no WhatsApp</button>';
    echo '</div>';
    // Nº 313: as abas Fotos/Vídeos do assinante passam a viver DENTRO da
    // seção Mídias (abaixo), não mais soltas acima das Postagens.
}
// Nº 375 (dono, 28/12): NAVEGAÇÃO TAMBÉM NO TOPO — a MESMA fileira de
// ícones do rodapé (Postagens · Mídias · Exclusivo, com o destaque da
// página atual e os MESMOS destinos da barra de baixo) aparece TAMBÉM
// logo ABAIXO do botão do WhatsApp, pra pessoa navegar por cima sem
// precisar ir até o fim da página. A barra do rodapé
// (perfil-rodape.php) continua como está.
$abaTop375 = $paginaAtual ?? 'postagens';
echo '<nav class="bottomtabs toptabs" aria-label="Navegação do perfil">'
   . '<a' . ($abaTop375 === 'postagens' ? ' class="on"' : '') . ' data-track="nav_postagens" href="' . e(site_url('')) . '\"><span class="bt-ico">' . $icoFeed . '</span><span class="bt-label">Postagens</span>' . ($abaTop375 === 'postagens' ? '<span class="bt-dot"></span>' : '') . '</a>'
   . '<a' . ($abaTop375 === 'midias' ? ' class="on"' : '') . ' data-track="nav_midias" href="' . e(site_url('midias.php')) . '\"><span class="bt-ico">' . $icoMedia . '</span><span class="bt-label">Mídias</span>' . ($abaTop375 === 'midias' ? '<span class="bt-dot"></span>' : '') . '</a>'
   . '<a' . ($abaTop375 === 'exclusivo' ? ' class="on"' : '') . ' data-track="nav_exclusivo" href="' . e(site_url('exclusivo-lista.php')) . '\"><span class="bt-ico bt-star">' . $icoStar . '<i class="bt-spark"></i></span><span class="bt-label">Exclusivo</span>' . ($abaTop375 === 'exclusivo' ? '<span class="bt-dot"></span>' : '') . '</a>'
   . '</nav>';
$renderPost313 = function ($p) use ($sub, $icoLock, $icoLockBig, $icoPlay) {
    // Nº 386 (dono, 29/12): NÃO assinante/deslogado — TODA imagem do
    // conteúdo BORRADA, com CADEADO e botão BEM NO MEIO (o botão leva
    // pro checkout assinar.php). Assinante ativo: sem borrado, sem
    // cadeado, sem botão, imagem limpa.
    // Nº 387 (dono, 29/12, AJUSTE do nº 386): o botão sobre a foto é
    // PEQUENO — uma pílula compacta bem no MEIO da imagem, menor que
    // o botão 'Ver fotos por R$ 19,90' do perfil, com um cadeadozinho
    // ($icoLock, 16px) e o texto 'Desbloquear a foto'. Um em CADA
    // foto, sempre no centro. Sem o círculo grande do nº 386.
    // A foto borrada também ABRE em tela cheia (lightbox), mas lá
    // continua borrada, com a mesma pílula no meio — o original nunca
    // é servido (media.php só entrega o thumb borrado pra quem não
    // assina; data-full do bloqueado = thumb).
    $locked = !$sub;
    $lockCenter386 = $locked ? '<span class="lockcenter"><a class="btn-unlock-img" data-buy="1" data-track="assinar" href="' . e(site_url('assinar.php')) . '"><span class="btn-unlock-ico">' . $icoLock . '</span>Desbloquear a foto</a></span>' : '';
    // Nº 296: selo do CARROSSEL (1/N) na grade pública
    $exF296 = json_decode((string)($p['extra_files'] ?? ''), true);
    $carBadge296 = (is_array($exF296) && $exF296) ? '<span class="car-count">1/' . (count($exF296) + 1) . '</span>' : '';
    $carTotal296 = (is_array($exF296) && $exF296) ? (count($exF296) + 1) : 1;
    $h = '<article class="post">';
    if ($p['kind'] === 'photo') {
        if ($locked) {
            $h .= '<div class="media locked media-openable media-locked-openable" role="button" tabindex="0" aria-label="Abrir foto bloqueada em tela cheia" data-type="photo" data-locked="1" data-full="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" data-count="1" data-caption="' . e($p['caption'] ?: '') . '"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Publicação exclusiva para assinantes" width="400" height="400" loading="lazy">' . $lockCenter386 . $carBadge296 . '</div>';
        } else {
            $h .= '<div class="media media-openable" role="button" tabindex="0" aria-label="Abrir foto em tela cheia" data-type="photo" data-full="' . e(site_url('media.php?id=' . $p['id'])) . '" data-count="' . $carTotal296 . '" data-caption="' . e($p['caption'] ?: '') . '"><img src="' . e(site_url('media.php?id=' . $p['id'])) . '" alt="' . e($p['caption'] ?: 'Foto da Débora Lins') . '" width="400" height="400" loading="lazy">' . $carBadge296 . '</div>';
        }
    } else {
        if ($locked) {
            $h .= '<div class="media locked media-openable media-locked-openable" role="button" tabindex="0" aria-label="Abrir vídeo bloqueado em tela cheia" data-type="photo" data-locked="1" data-full="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" data-count="1" data-caption="' . e($p['caption'] ?: '') . '"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Vídeo exclusivo para assinantes" width="400" height="400" loading="lazy">' . $lockCenter386 . '</div>';
        } else {
            $h .= '<div class="media media-video media-openable" role="button" tabindex="0" aria-label="Abrir vídeo em tela cheia" data-type="video" data-full="' . e(site_url('media.php?id=' . $p['id'])) . '" data-count="1" data-caption="' . e($p['caption'] ?: '') . '"><video preload="metadata" src="' . e(site_url('media.php?id=' . $p['id'])) . '" width="400" height="300"></video><span class="playbadge">' . $icoPlay . '</span></div>';
        }
    }
    return $h . '</article>';
};
