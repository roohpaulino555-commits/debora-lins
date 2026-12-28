<?php
// Nº 324 (dono, 27/12): MÍDIAS em PÁGINA PRÓPRIA — a grade Pinterest
// (2 colunas) separada do feed de Postagens e do Exclusivo, cada um
// na sua aba/página. Porta do conteúdo: +18 antes de ver (idade.php).
require __DIR__ . '/lib.php';
start_session();
if (!age_confirmed()) { header('Location: ' . age_gate_url('midias.php')); exit; }
$user = current_user();
track_visit();
track_page('midias'); // nº 377: entrada + visualização de página
$paginaAtual = 'midias';
require __DIR__ . '/perfil-comum.php';
// Nº 313: MÍDIAS = grade Pinterest (masonry, 2 lado a lado) do nº 311.
echo '<section class="midias-sec" id="midias"><h2 class="section-title">Mídias</h2>';
if ($sub) {
    echo '<nav class="tabs">'
       . (format_enabled('photo') ? '<a class="' . ($aba === 'fotos' ? 'on' : '') . '" href="' . e(site_url('midias.php?aba=fotos')) . '">Fotos</a>' : '')
       . (format_enabled('video') ? '<a class="' . ($aba === 'videos' ? 'on' : '') . '" href="' . e(site_url('midias.php?aba=videos')) . '">Vídeos</a>' : '')
       . '</nav>';
}
echo '<div class="feed feed-masonry' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$posts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($posts as $p) { echo $renderPost313($p); }
echo '</div></section>';
require __DIR__ . '/perfil-rodape.php';
