<?php
require __DIR__ . '/lib.php';
http_response_code(404);
head('Página não encontrada — Débora Lins', 'Esta página não existe.');
echo '<main class="auth"><h1>Página não encontrada</h1><p>Este endereço não existe por aqui.</p><a class="btn-main" href="' . e(site_url('')) . '">Voltar ao perfil</a></main>';
foot();
