<?php
// Nº 324 (dono, 27/12): EXCLUSIVO em PÁGINA PRÓPRIA — a grade de itens
// vendidos separadamente fica só nesta aba/página, separada das
// Postagens e das Mídias. Porta do conteúdo: +18 antes de ver.
require __DIR__ . '/lib.php';
start_session();
if (!age_confirmed()) { header('Location: ' . age_gate_url('exclusivo-lista.php')); exit; }
$user = current_user();
track_visit();
track_page('exclusivo'); // nº 377: entrada + visualização de página
$paginaAtual = 'exclusivo';
require __DIR__ . '/perfil-comum.php';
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
require __DIR__ . '/perfil-rodape.php';
