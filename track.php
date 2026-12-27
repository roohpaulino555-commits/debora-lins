<?php
// Nº 305 (dono, 27/12): recebe o beacon de clique no botão de comprar
// (data-buy) das páginas públicas e conta o clique de verdade no banco
// (site_stats). Só aceita kind=buy; qualquer outra coisa é ignorada.
// Sem tela: responde 204 e não guarda nenhum dado pessoal.
require __DIR__ . '/lib.php';
if (($_GET['kind'] ?? '') === 'buy') track_buy_click();
http_response_code(204);
