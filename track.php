<?php
// Nº 305 (dono, 27/12) + Nº 377 (dono, 28/12): recebe o beacon de clique
// dos botões marcados das páginas públicas (data-buy = comprar;
// data-track="nome" = assinar, whatsapp, presentinho, navegação etc.)
// e conta o clique de verdade no banco (site_stats/site_engagement).
// Lista FECHADA de tipos em track_click_kind() (lib.php); qualquer
// outra coisa é ignorada. Sem tela: responde 204 e não guarda nenhum
// dado pessoal.
require __DIR__ . '/lib.php';
track_click_kind((string)($_GET['kind'] ?? ''));
http_response_code(204);
