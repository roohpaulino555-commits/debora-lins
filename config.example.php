<?php
// CONFIGURACAO UNICA DO SITE — copie para config.php NO SERVIDOR (nunca no GitHub).
// O endereco do site vive SO aqui (site_url): links, canonical, sitemap e webhook derivam dele.
return [
    // Nº 360 (dono, 28/12): endereco DIRETO atual do site — e o link de
    // divulgacao e sempre este endereco, sem encurtador (nada de l1nq).
    'site_url'         => 'https://voyaging-blueviolet-mink-01.hostingersite.com', // subdominio gratuito da Hostinger; trocar SO com ordem do dono
    'site_name'        => 'Débora Lins',
    'owner_email'      => 'roohpaulino555@gmail.com', // conta do dono / admin (mesmo e-mail, sem grafia diferente)
    'from_email'       => 'no-reply@voyaging-blueviolet-mink-01.hostingersite.com',
    'gsc_verification' => '', // tag de verificacao do Google Search Console (espaco reservado)
    // Pagamento: modelo AVULSO LivePix (decisao do dono nº 270, 2026-12-26,
    // substitui a assinatura recorrente do nº 262/263): pagamento UNICO no
    // preco ATUAL do plano no admin (nº 326) libera +dias do plano atual;
    // evento de assinatura NAO libera acesso.
    // Mercado Pago PROIBIDO neste site (termos proíbem conteúdo adulto).
    // O link da pagina de pagamento e o segredo do webhook tambem podem ser
    // ajustados pelo admin (Configuracoes); o segredo fica SO no servidor.
    'livepix_webhook_secret' => '', // dono cola no config.php do servidor, nunca por chat
    // Nº 319/320: app da API do LivePix (já criado pelo dono) — o site CRIA a
    // cobrança pela API com o valor TRAVADO do pedido (preço atual do plano
    // no admin / preço do item do Exclusivo), nunca pra página de valor livre.
    // client_id/client_secret vivem SÓ neste config.php do servidor.
    // Nº 358: Presentinho sincronizado com a Página dela no Facebook
    // (Página "Débora Domingos"): as 2 fotos da isca são SEMPRE as 2
    // últimas imagens postadas na Página. fb_page_id é o identificador
    // PÚBLICO da Página; fb_page_token é SEGREDO (token de acesso da
    // Página, permissão de leitura do conteúdo) e vive SÓ no servidor:
    // neste config.php OU no admin (Páginas > Página Presentinho, nº 358
    // — fica só no banco do servidor), nunca no GitHub nem no chat.
    'fb_page_id' => '1547709505092778', // Página Débora Domingos
    'fb_page_token' => '', // dono cola no config.php do servidor OU no admin (Páginas), nunca por chat
    'livepix_client_id' => '', // dono cola no config.php do servidor OU no admin (Configurações, nº 325 — fica só no banco do servidor), nunca por chat
    'livepix_client_secret' => '', // idem; o site lê daqui primeiro e, vazio aqui, lê do que o dono salvou no admin
    'db_name' => '', 'db_host' => 'localhost', 'db_user' => '', 'db_pass' => '', // vazio = SQLite em data/ (fora do deploy)
];
