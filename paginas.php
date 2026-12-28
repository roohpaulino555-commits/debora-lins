<?php
// Páginas institucionais (texto real deste site, ligado no rodapé e no sitemap)
function page(string $slug): void {
    require __DIR__ . '/lib.php';
    // Nº 326: preço/dias exibidos nestas páginas = ATUAIS do plano no admin,
    // nunca valor fixo no texto (helpers de lib.php leem o banco na hora).
    $planPg = avulso_plan();
    $pricePg = plan_price_txt(); if ($pricePg === '') $pricePg = 'o valor atual do plano'; // nº 326: nunca valor fixo
    $daysPg = plan_days();
    $pages = [
      'sobre' => ['Sobre — Débora Lins', 'O que é este site e como ele funciona.', '<h1>Sobre</h1><p>Este é o perfil oficial da criadora <strong>Débora Lins</strong> (@deboralins): um espaço de assinatura onde ela publica fotos e vídeos curtos exclusivos para os assinantes.</p><p>A vitrine é pública e limpa: você vê a capa, a foto de perfil, a bio e os contadores. As publicações marcadas como exclusivas aparecem borradas para quem não assina e ficam totalmente liberadas para quem tem assinatura ativa.</p><p>A assinatura é feita aqui mesmo, com confirmação automática do pagamento e liberação na hora, sem comprovante e sem espera.</p>'],
      'contato' => ['Contato — Débora Lins', 'Como falar com a equipe do site.', '<h1>Contato</h1><p>Para falar sobre sua assinatura, sua conta ou uma compra, envie e-mail para <a href="mailto:contato@' . ($_SERVER['HTTP_HOST'] ?? '') . '">o e-mail de contato exibido no rodapé do provedor</a> informando o celular cadastrado. Assinantes falam com a Débora pelo WhatsApp dela, pelo botão do perfil.</p>'],
      'privacidade' => ['Política de Privacidade — Débora Lins', 'Como seus dados são tratados neste site.', '<h1>Política de Privacidade</h1><p>Coletamos só o necessário para o site funcionar: seu número de celular e a senha (guardada com hash forte, nunca em texto puro) para a sua conta; o registro das suas compras e a validade da sua assinatura.</p><p>Não vendemos seus dados. A mídia exclusiva é servida apenas para contas logadas com assinatura ativa. Você pode pedir a exclusão da sua conta e dos seus dados pelo contato do site.</p><p>Este site é exclusivo para maiores de 18 anos.</p>'],
      'cookies' => ['Política de Cookies — Débora Lins', 'Quais cookies o site usa e como rever sua escolha.', '<h1>Política de Cookies</h1><p>Usamos cookies essenciais (login, segurança e a confirmação de maioridade), que ficam sempre ligados porque o site não funciona sem eles. Cookies de análise ou de anúncios, quando existirem, só são ativados depois do seu aceite.</p><p>Sua escolha fica lembrada por 1 ano. Para rever a escolha, toque abaixo:</p><p><button class="btn-main" onclick="try{localStorage.removeItem(\'cookieConsent\')}catch(e){};document.cookie=\'cookieConsent=;max-age=0;path=/\';location.reload()">Rever minha escolha de cookies</button></p>'],
      'termos' => ['Termos de Uso — Débora Lins', 'Regras do site, da assinatura e das compras.', '<h1>Termos de Uso</h1><p><strong>Maioridade:</strong> este site é exclusivo para maiores de 18 anos. Ao confirmar a idade na entrada, você declara ter 18 anos ou mais.</p><p><strong>Assinatura:</strong> o site tem um plano único de ' . $pricePg . ' por ' . $daysPg . ' dias: acesso a todas as fotos e aos vídeos curtos exclusivos da Débora Lins. O pagamento confirmado ativa o acesso automaticamente por ' . $daysPg . ' dias. Mudanças de preço valem só para compras novas: quem já pagou mantém o período contratado até o fim, sem cancelamento por mudança no site.</p><p><strong>Conteúdo:</strong> as fotos e os vídeos curtos são para uso pessoal do assinante; não é permitido baixar para redistribuir, revender ou publicar em outro lugar.</p><p><strong>Exclusivo:</strong> itens marcados como Exclusivo são vendidos separadamente, pelo preço exibido em cada item, e NÃO fazem parte da assinatura: mesmo assinante só vê o item aberto depois de pagar por ele. Pago e confirmado, o item fica liberado na conta que comprou.</p><p><strong>Conta:</strong> sua conta é pessoal, com login por celular e senha. Compras duplicadas não são cobradas duas vezes: um pedido aguardando pagamento é sempre o mesmo pedido.</p>'],
    ];
    if (!isset($pages[$slug])) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
    [$t, $d, $html] = $pages[$slug];
    track_page('institucional'); // nº 377: páginas institucionais também contam visualização
    head($t, $d, $slug . '.php');
    echo '<main class="page">' . $html;
    if ($slug === 'sobre') {
        echo '<div class="faq"><h2>Perguntas frequentes</h2>'
          . '<details><summary>Como assino?</summary><p>Crie sua conta com o celular, pague o plano único de ' . $pricePg . ' por ' . $daysPg . ' dias na página de assinar: a confirmação é automática e o conteúdo libera na hora.</p></details>'
          . '<details><summary>Posso ver antes de assinar?</summary><p>Sim: a vitrine mostra a capa, a bio e os contadores. As publicações exclusivas aparecem borradas até a assinatura.</p></details>'
          . '<details><summary>E se eu pagar duas vezes sem querer?</summary><p>Não acontece: um pedido aguardando pagamento é sempre o mesmo, e um pagamento confirmado ativa a assinatura uma única vez.</p></details></div>';
    }
    echo '</main>'; foot();
}
