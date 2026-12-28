# Débora Lins — site
Perfil único estilo Privacy (assinatura de conteúdo adulto, vitrine limpa, feed borrado para não assinantes).
PHP + SQLite (data/ fora do deploy). Config única em config.php no servidor (site_url).
Pagamento: LivePix pela API (nº 319, 2026-12-27) — o site cria a cobrança com o valor
TRAVADO do pedido (POST /v2/payments, credenciais do app só no config.php do servidor),
webhook em webhook-livepix.php confere cobrança + valor exato consultando a API antes
de ativar, automático e idempotente. Página genérica de valor livre nunca é usada.
SEM AdSense (site adulto).
Link de divulgação (nº 360, 2026-12-28): sempre o endereço direto do site
(https://voyaging-blueviolet-mink-01.hostingersite.com/), sem encurtador
(nada de l1nq) em nenhuma peça, botão ou texto — ver divulgacao_link() em lib.php.
Admin em /admin/ — setup da senha pelo dono na própria tela.
