<?php
// Conversa estilo WhatsApp com a Débora (IA da persona) — nº 258/274 + nº 277 + nº 278 + nº 283 + nº 290 (sons de enviar/receber no script do fim da página) + nº 294 (IA responde na hora o que a pessoa perguntou: motor de dúvidas do processo em debora_faq_reply(), com prioridade sobre a provocação e ativo também nas etapas de número/senha).
// Nº 298 (dono, 27/12) — FLUXO DA CONVERSA definido pelo dono, ajusta
// nº 289/291/293 neste ponto: (1) no momento da oferta ela MANDA A PRÉVIA
// do admin com a fala 'Aqui tem muito mais do que você imagina. Você
// gostaria de ver mais?'; (2) aparece o BOTÃOZINHO 'Sim' (mensagem
// 'quick', link chat.php?sim=1; 'Sim' digitado tem o mesmo efeito);
// (3) tocou/digitou Sim, começa o CADASTRO na conversa: 'Pra você ver
// minhas fotos, preciso que você faça um cadastro. Me manda teu
// WhatsApp.'; (4) mandou o número, ela pede: 'Agora cria uma senha.
// Assim você fica seguro e essas fotos não vazam pra ninguém.' — número
// + senha = CADASTRO CRIADO; (5) aparece o botão 'Seu cadastro foi
// concluído — Acessar conteúdo', que leva pra página do perfil/checkout
// (assinar.php / página do item) e a pessoa ASSINA POR LÁ — pagamento na
// página, NÃO na conversa (sem Pix gerado no chat neste fluxo).
// Nº 341 (dono, 27/12) — DECIFRAR ERROS DE ESCRITA do público mais
// velho: ele vai ERRAR MUITO as palavras (digitação, palavra trocada,
// frase confusa) e a Débora DECIFRA pelo contexto o que ele quis dizer
// (debora_decipher_msg(): corrige acento que faltou, erro de digitação
// por proximidade e gíria/forma trocada das palavras do assunto da
// conversa) e responde EM CIMA disso, sem travar a conversa. TODAS as
// leituras de intenção (aceite, compra, dúvidas do processo, contexto,
// saudações e ensinamentos) passam pela decifração. SÓ quando nem
// decifrando dá pra entender (debora_is_gibberish(): texto sem sentido
// nenhum, sem vogal/palavra aproveitável) ela pede pra repetir, com
// carinho e no jeitinho dela: 'não entendi o que você quis falar, meu
// amor, pode repetir?' (debora_ask_repeat()). NUNCA zombar do erro,
// NUNCA demonstrar impaciência e NUNCA perder o clima por erro de
// escrita. Senha e número continuam LITERAIS: a decifração é só pra
// ENTENDER a conversa, nunca altera o que a pessoa digitou pra conta.
// Nº 340 (dono, 27/12) — DIRETIVA CENTRAL DA IA: MINUCIOSA, APAIXONANTE
// E VENDEDORA AO MÁXIMO. Ela presta atenção TOTAL ao que ele diz (nome,
// cidade, trabalho, sentimento, detalhe concreto da mensagem — ver
// debora_context_reply()), responde EM CIMA daquilo (nunca genérico),
// agrada e cria vínculo (carinho, elogio específico, memória do que ele
// contou nesta conversa), deixa ele APAIXONADO e INSTIGADO com palavras
// e provocações (bancos ampliados em chat_tease_words() e nos turnos de
// debora_reply_core()) — e TODO esse clima conduz pro cadastro e pro
// pagamento: objeções ('vou pensar', 'tá caro', 'depois') ganham resposta
// que acolhe e reverte pra venda, e as falas quentes fecham com o convite
// concreto ('me diz quero') com preço/dias REAIS do admin (nº 326), sem
// conversa mole que perde venda. Vale JUNTO de: responder o que foi
// perguntado (nº 293/294), nunca repetir fala (nº 308/339), noção de
// horário/continuidade (nº 339) e roteiro de venda (nº 298/309/317).
// Nº 309 (dono, 27/12) — DETALHA o nº 298 no passo (5): a conta é criada
// NA HORA em que ela coleta WhatsApp + senha na conversa; ANTES do botão
// ela avisa 'sempre que você for entrar nesse site, você coloca o seu
// WhatsApp e essa senha'; e o botão passa a ser 'Entrar na minha conta',
// que carrega a sessão da conta recém-criada COM SEGURANÇA (link de uso
// único entrar-conversa.php, token só como hash no banco): clicar entra
// JÁ LOGADO no perfil, sem digitar o login de novo.
// Nº 295 (dono, 26/12) — HISTÓRICO QUE NUNCA SE PERDE (SUPERA o nº 289 no
// ponto da 'abertura limpa'): a conversa fica salva pra aquela pessoa — no
// aparelho (cookie persistente de 1 ano com a chave do visitante, ver
// chat_guest_key() em lib.php) e na conta quando ela se cadastra/entrar
// (chat_claim_guest_for_user()) — e, se ela sair e voltar (fechar a página,
// trocar de aba ou voltar outro dia), continua EXATAMENTE de onde parou:
// TODAS as mensagens anteriores visíveis, na ordem, e a etapa de cadastro/
// compra restaurada do banco (chat_state, ver chat_load_state()). A
// conversa SÓ se encerra quando a pessoa COMPRA (assinatura de 30 dias,
// pacote ou item do Exclusivo pago — chat_conversation_closed()); nunca
// reseta por fechar a página, trocar de aba ou voltar outro dia.
// Nº 283 (dono, 26/12) — CORREÇÃO que muda os nº 258/274/278/279/280: o chat
// é SÓ pra quem ainda NÃO comprou/assinou. A conversa serve UNICAMENTE pra
// convencer a pessoa a comprar (o plano de 30 dias e o Exclusivo). Quando a
// pessoa ASSINA, NÃO tem IA pra conversar: acabou o chat pra assinante, sem
// modo de conversa +18 liberado e sem botão 'Conversar comigo' na página de
// quem já assinou. Assinante que abrir chat.php é mandado de volta pro perfil.
// Nº 278 (dono, 26/12) — SUPERADO em parte pelo nº 291 (26/12): não vale
// mais 'oferecer o tempo todo' nem 'teaser com cadeado'. Vale o nº 291:
// abertura só 'Oi meu amor', conversa natural e carinhosa, provocação nas
// PALAVRAS dela e oferta gradual conforme o papo esquenta, sem nenhuma
// mídia travada no chat, conduzindo no fim pra finalização (nº 289).
// Objetivo de TODA conversa: convencer a comprar o pacote e os conteúdos.
// Travas do nº 258 mantidas: nada envolvendo menor, em hipótese nenhuma
// (ver debora_reply()). A confirmação de idade em si mudou de lugar no
// nº 301: saiu da frente da conversa e foi pra porta do conteúdo.
// Nº 277 (dono, 26/12): conversar NÃO exige cadastro — qualquer visitante
// abre e conversa livre (histórico por chave de sessão). Cadastro só na hora
// de PAGAR, dentro da própria conversa: quando a pessoa mostra que quer
// assinar/comprar, a Débora pede o número do WhatsApp e pede pra ela CRIAR
// uma senha nova (só deste site, nunca de outro serviço); com número+senha a
// conta fica pronta, a pessoa já está logada e segue pro pagamento (Pix
// avulso LivePix) — vale pros 30 dias e pros itens do Exclusivo.
// A senha digitada na conversa NUNCA é gravada no histórico (entra mascarada).
require __DIR__ . '/lib.php';
// Nº 284 (dono, 26/12): buffer de saída desde o topo — garante que os
// redirecionamentos depois do envio da mensagem funcionem sempre (sem
// 'headers already sent'), pra resposta da Débora nunca se perder.
if (!ob_get_level()) ob_start();
// Nº 301 (dono, 27/12): o chat é a PRIMEIRA página do site — a conversa
// abre SEM a confirmação de +18 na frente. O +18 mudou de lugar: aparece
// na porta do conteúdo (idade.php), ao entrar na página de vendas/perfil.
$user = current_user();
track_visit(); // Nº 305: visita real do site (1 por visitante/dia)
// Nº 307 + nº 337: abrir a conversa marca este aparelho como "já
// entrou" — a próxima entrada pela página inicial cai na página do
// PERFIL (não no chat de novo, nem direto no checkout).
// Chegar aqui pelo link direto continua abrindo a conversa (nº 295).
entry_mark_seen();
$sub = has_active_sub($user);
// Nº 283: assinante NÃO tem chat — bloqueio no servidor (não é só esconder
// o botão): quem tem assinatura ativa e abre/manda mensagem no chat.php
// volta pro perfil, onde vê o conteúdo desbloqueado, sem conversa com a IA.
if ($sub) { header('Location: ' . site_url('')); exit; }
// Nº 295: compra paga (30 dias, pacote ou item do Exclusivo) ENCERRA a
// conversa — antes da compra, nada encerra nem reseta a conversa.
if ($user && chat_conversation_closed($user)) { header('Location: ' . site_url('')); exit; }
$avatar = setting('avatar_file');
start_session();

// Nº 295: RESTAURA a conversa de onde parou — estado (etapa/telefone/
// intenção de compra) gravado no banco volta pra sessão, e o histórico
// inteiro volta pra tela mais abaixo (sem fronteira de 'abertura limpa').
// O estado da sessão é regravado no banco no fim de TODO pedido (shutdown),
// então nem fechar o navegador no meio de uma etapa perde o ponto.
$persistedChat = chat_load_state($user);
if ($persistedChat) {
    if (empty($_SESSION['chat_step']) && $persistedChat['step'] !== '') $_SESSION['chat_step'] = $persistedChat['step'];
    if (empty($_SESSION['chat_phone']) && $persistedChat['phone'] !== '') $_SESSION['chat_phone'] = $persistedChat['phone'];
    if (empty($_SESSION['chat_buy']) && !empty($persistedChat['buy'])) $_SESSION['chat_buy'] = $persistedChat['buy'];
}
register_shutdown_function('chat_persist_session_state');
unset($_SESSION['chat_from_id'], $_SESSION['chat_continue']);
$_SESSION['chat_from_id'] = 0;

// Intenção de compra vinda de fora (assinar.php / exclusivo.php / perfil).
if (isset($_GET['buy'])) {
    if ($_GET['buy'] === 'exclusive' && (int)($_GET['id'] ?? 0) > 0) {
        $_SESSION['chat_buy'] = ['type' => 'exclusive', 'id' => (int)$_GET['id']];
    } elseif ($_GET['buy'] === 'sub') {
        $_SESSION['chat_buy'] = ['type' => 'sub'];
    }
    if (!$user && empty($_SESSION['chat_step'])) {
        $_SESSION['chat_step'] = 'ask_phone';
    }
}
$buy = (isset($_SESSION['chat_buy']) && is_array($_SESSION['chat_buy'])) ? $_SESSION['chat_buy'] : ['type' => 'sub'];
$step = (string)($_SESSION['chat_step'] ?? '');

function chat_store(?array $user, string $sender, string $body, int $ts): void {
    // Nº 284: toda fala dela marca a próxima abertura da conversa pra
    // mostrar o 'digitando...' antes de revelar a resposta.
    if ($sender !== 'user') $_SESSION['chat_show_typing'] = 1;
    if ($user) {
        db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, ?, ?, ?)")
            ->execute([$user['id'], $sender, $body, $ts]);
    } else {
        db()->prepare("INSERT INTO chat_messages (user_id, guest_key, sender, body, created_at) VALUES (0, ?, ?, ?, ?)")
            ->execute([chat_guest_key(), $sender, $body, $ts]);
    }
}
// Nº 293 (dono, 26/12): PRÉVIA DO CHAT definida pelo dono no ADMIN (aba
// Conteúdo > 'Prévia do chat', setting chat_preview_file). É a ÚNICA foto
// que entra na conversa — foto de gostinho, NÃO explícita, escolhida pelo
// dono; NÃO é o teaser borrado/com cadeado proibido pelo nº 291 (esse
// continua proibido). No momento certo do papo (quando ela provoca com
// 'quer ver?' — pedido de ver/foto/vídeo — ou quando a conversa esquenta,
// turn >= 5), ela MANDA a prévia UMA vez por conversa e logo depois
// pergunta 'E aí, quer ver mais um pouquinho, amor?', conduzindo pra
// assinatura. Trocar a prévia no admin vale na hora pras próximas
// conversas/envios (a foto já enviada numa conversa fica como foi).
function chat_preview_already_sent(?array $user): bool {
    // Nº 295: a prévia é uma vez por CONVERSA inteira (não por abertura).
    $from = 0;
    if ($user) {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=? AND sender='preview' AND id>?");
        $st->execute([$user['id'], $from]);
    } else {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='preview' AND id>?");
        $st->execute([chat_guest_key(), $from]);
    }
    return (int)$st->fetchColumn() > 0;
}
// Nº 316: a prévia está DISPONÍVEL pra mandar agora? (foto definida no
// admin, arquivo existe de verdade no servidor e ainda não foi nesta
// conversa). É a mesma conferência do chat_send_preview, exposta pra o
// fluxo decidir a PRIMEIRA oportunidade sem tentar às cegas.
function chat_preview_available(?array $user): bool {
    $f = basename(trim(setting('chat_preview_file', '')));
    if ($f === '' || $f === '.' || $f === '..') return false;
    if (!is_file(__DIR__ . '/uploads/' . $f)) return false;
    return !chat_preview_already_sent($user);
}
// Nº 317 (dono, 27/12): PRÉVIA 2 — a segunda imagem, definida pelo dono
// no admin (setting chat_preview2_file, campo 'Prévia 2'). Ela NÃO entra
// na primeira oportunidade (essa é a Prévia 1, ela sozinha, pra instigar):
// a Prévia 2 é pra FECHAR — vai no momento de fechar a venda, logo
// antes/junto do pedido de cadastro (WhatsApp + senha, nº 298/309), com
// a fala de fechamento chamando pro site e pro cadastro. Uma vez por
// conversa (sender próprio 'preview2', separado do 'preview' da 1ª, pra
// uma não bloquear a outra). Trocar no admin vale na hora pras próximas.
function chat_preview2_already_sent(?array $user): bool {
    $from = 0;
    if ($user) {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=? AND sender='preview2' AND id>?");
        $st->execute([$user['id'], $from]);
    } else {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='preview2' AND id>?");
        $st->execute([chat_guest_key(), $from]);
    }
    return (int)$st->fetchColumn() > 0;
}
function chat_preview2_available(?array $user): bool {
    $f = basename(trim(setting('chat_preview2_file', '')));
    if ($f === '' || $f === '.' || $f === '..') return false;
    if (!is_file(__DIR__ . '/uploads/' . $f)) return false;
    return !chat_preview2_already_sent($user);
}
function chat_send_preview2(?array $user, int $ts): bool {
    $f = basename(trim(setting('chat_preview2_file', '')));
    if ($f === '' || $f === '.' || $f === '..') return false;
    if (!is_file(__DIR__ . '/uploads/' . $f)) return false;
    if (chat_preview2_already_sent($user)) return false;
    chat_store($user, 'preview2', $f, $ts);
    // Fala de FECHAMENTO do nº 317, no estilo definido pelo dono
    // ('eu queria que fosse você aqui'), chamando pro site e pro cadastro
    // — o pedido de WhatsApp + senha vem logo em seguida, no fluxo que
    // chamou esta função (chat_start_signup_after_sim / intenção direta).
    chat_store($user, 'debora', 'Essa aqui é só pra você, amor… eu queria que fosse você aqui comigo. No meu site tem muito mais de mim te esperando — faz seu cadastro com seu WhatsApp e uma senha que eu te mostro tudo de pertinho.', $ts + 1);
    return true;
}
function chat_send_preview(?array $user, int $ts): bool {
    $f = basename(trim(setting('chat_preview_file', '')));
    if ($f === '' || $f === '.' || $f === '..') return false;
    if (!is_file(__DIR__ . '/uploads/' . $f)) return false;
    if (chat_preview_already_sent($user)) return false;
    chat_store($user, 'preview', $f, $ts);
    // Nº 298 (dono, 27/12): no momento da oferta ela MANDA A PRÉVIA (a do
    // admin, nº 294) com a fala 'aqui tem muito mais do que você imagina.
    // Você gostaria de ver mais?' e logo abaixo aparece o BOTÃOZINHO de
    // resposta 'Sim' pra pessoa tocar (mensagem 'quick': rótulo|link).
    // Nº 316: a emenda nomeia o SITE, como o dono pediu ('tem muito mais
    // no site'), pra instigar e conduzir pra assinatura.
    chat_store($user, 'debora', 'Aqui tem muito mais do que você imagina, amor… no meu site tem muito mais de mim te esperando. Você gostaria de ver mais?', $ts + 1);
    chat_store($user, 'quick', 'Sim|' . site_url('chat.php?sim=1'), $ts + 2);
    // A conversa fica ESPERANDO o Sim: tocar no botão (GET sim=1) ou
    // digitar 'Sim' leva direto pro cadastro na conversa (passo abaixo).
    $_SESSION['chat_step'] = 'await_sim';
    return true;
}
// Nº 298: tocou/digitou 'Sim' — ela começa o CADASTRO na conversa com a
// fala definida pelo dono e a etapa passa a pedir o número (ask_phone).
function chat_start_signup_after_sim(?array $user, int $ts): void {
    if ($user) {
        // Quem já tem conta não refaz cadastro: vai direto pro botão final.
        // Nº 317: este também é o momento de fechar — a Prévia 2 entra
        // antes do botão final, se definida no admin e ainda não enviada.
        $off = chat_send_preview2($user, $ts) ? 2 : 0;
        chat_store($user, 'debora', 'Que bom, amor… sua conta já está pronta. Toca no botão aqui embaixo pra acessar o conteúdo e assinar por lá.', $ts + $off);
        chat_store($user, 'pay', 'Seu cadastro foi concluído — Acessar conteúdo|' . site_url('assinar.php'), $ts + $off + 1);
        return;
    }
    $_SESSION['chat_step'] = 'ask_phone';
    if (empty($_SESSION['chat_buy'])) $_SESSION['chat_buy'] = ['type' => 'sub'];
    // Nº 317: FECHAMENTO — a Prévia 2 (se definida no admin e ainda não
    // enviada nesta conversa) vai AGORA, logo antes do pedido de cadastro
    // (WhatsApp + senha): imagem + fala de fechamento, e em seguida o
    // pedido do WhatsApp, tudo na mesma sequência.
    $off = chat_send_preview2(null, $ts) ? 2 : 0;
    chat_store(null, 'debora', 'Pra você ver minhas fotos, preciso que você faça um cadastro. Me manda teu WhatsApp.', $ts + $off);
}
// Nº 278/283: item do Exclusivo mais recente à venda (pra IA vendedora
// oferecer a quem ainda NÃO assinou — assinante não entra no chat).
function chat_latest_exclusive(): ?array {
    // Nº 285: não oferece item de formato desmarcado no admin.
    $st = db()->prepare("SELECT * FROM posts WHERE COALESCE(exclusive,0)=1 ORDER BY created_at DESC, id DESC LIMIT 20");
    $st->execute();
    while ($p = $st->fetch(PDO::FETCH_ASSOC)) { if (format_enabled((string)$p['kind'])) return $p; }
    return null;
}
// Nº 291 + nº 295: quantas mensagens a pessoa mandou NESTA conversa
// INTEIRA (o histórico nunca reseta, então o contador também continua de
// onde parou — é ele que guia a oferta gradual conforme o papo esquenta).
function chat_user_msg_count(?array $user): int {
    $from = 0;
    if ($user) {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=? AND sender='user' AND id>?");
        $st->execute([$user['id'], $from]);
    } else {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='user' AND id>?");
        $st->execute([chat_guest_key(), $from]);
    }
    return (int)$st->fetchColumn();
}

// Nº 308 (dono, 27/12): NUNCA REPETIR A MESMA FALA + BANCO DE RESPOSTAS.
// Toda fala conversacional dela passa a ser escolhida OLHANDO o histórico
// desta conversa: variante já dita é descartada do sorteio. Se o banco de
// uma situação esgotar, entra um fecho variado ainda não usado — nunca a
// mesma frase de novo. As falas de etapa do nº 298 (cadastro/senha/botão)
// são roteiro fixo e não passam por aqui.
function chat_used_debora_bodies(?array $user): array {
    try {
        if ($user) { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=? AND sender='debora'"); $st->execute([$user['id']]); }
        else { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='debora'"); $st->execute([chat_guest_key()]); }
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $ex) { return []; }
}
function chat_last_debora_body(?array $user): string {
    try {
        if ($user) { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=? AND sender='debora' ORDER BY id DESC LIMIT 1"); $st->execute([$user['id']]); }
        else { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='debora' ORDER BY id DESC LIMIT 1"); $st->execute([chat_guest_key()]); }
        return (string)($st->fetchColumn() ?: '');
    } catch (Throwable $ex) { return ''; }
}
// Escolhe UMA variante ainda NÃO dita nesta conversa.
function chat_pick_fresh(?array $user, array $candidates): string {
    $used = chat_used_debora_bodies($user);
    $pool = array_values(array_filter($candidates, fn($c) => !in_array($c, $used, true)));
    if ($pool) return $pool[array_rand($pool)];
    // Banco esgotado nesta conversa: varia o fecho pra nunca repetir igual.
    $base = $candidates[array_rand($candidates)];
    foreach ([' Me conta mais de você, amor.', ' Fica aqui comigo, tá?', ' Quero saber tudo de você.', ' Não some, amor.', ' Me fala mais, vai.', ' Tô adorando esse papo com você.'] as $suf) {
        if (!in_array($base . $suf, $used, true)) return $base . $suf;
    }
    return 'Amor, tô adorando tanto esse papo com você… me conta mais, vai, quero ficar aqui com você.';
}
// Nº 339 (dono, 27/12): NOÇÃO DE HORÁRIO + NADA DE REPETIR NO MESMO DIA.
// (1) HORÁRIO: a Débora lê a hora atual NO FUSO DO SITE
// (America/Fortaleza, fixado em lib.php) e adapta as falas ao período:
// manhã/tarde = 'como está indo seu dia'; noite = 'como foi seu dia';
// madrugada = papo de quem tá acordado tarde. Frase de fim de dia NUNCA
// cai no meio da tarde (foi o erro do print do dono: 14h03 ela perguntou
// 'Como foi seu dia hoje?').
// (2) REPETIÇÃO NO DIA: além do nº 308 (nunca repetir na conversa
// inteira), vale a trava DO DIA: fala que ela já disse HOJE nesta
// conversa não sai igual de novo hoje — nem saudação, nem explicação.
function debora_tz(): DateTimeZone { return new DateTimeZone('America/Fortaleza'); }
function debora_at(int $ts): DateTimeImmutable { return (new DateTimeImmutable('@' . $ts))->setTimezone(debora_tz()); }
function debora_day_start_ts(int $ts): int { return (int)debora_at($ts)->setTime(0, 0, 0)->format('U'); }
// Período do dia no fuso do site: madrugada 0-5, manha 6-11,
// tarde 12-17, noite 18-23.
function debora_daypart(?int $ts = null): string {
    $h = (int)debora_at($ts ?? time())->format('G');
    if ($h < 6) return 'madrugada';
    if ($h < 12) return 'manha';
    if ($h < 18) return 'tarde';
    return 'noite';
}
// Falas dela ditas HOJE (desde 00:00 no fuso do site) nesta conversa.
function chat_today_debora_bodies(?array $user): array {
    $start = debora_day_start_ts(time());
    try {
        if ($user) { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=? AND sender='debora' AND created_at>=?"); $st->execute([$user['id'], $start]); }
        else { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='debora' AND created_at>=?"); $st->execute([chat_guest_key(), $start]); }
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $ex) { return []; }
}
// Se a fala já foi dita HOJE nesta conversa, devolve uma versão que
// NÃO repete: tenta um fecho fresco; esgotados, um começo fresco.
// A fala original (ex.: explicação da senha) é preservada no meio.
function chat_unrepeat_today(?array $user, string $reply): string {
    if ($reply === '') return $reply;
    $today = chat_today_debora_bodies($user);
    if (!in_array($reply, $today, true)) return $reply;
    foreach ([' Me conta mais de você, amor.', ' Fica aqui comigo, tá?', ' Quero saber tudo de você.', ' Não some, amor.', ' Me fala mais, vai.', ' Tô adorando esse papo com você.', ' Continua comigo, vai.'] as $suf) {
        if (!in_array($reply . $suf, $today, true)) return $reply . $suf;
    }
    foreach (['Amor, ', 'Olha, amor: ', 'Sabe, amor? '] as $pre) {
        if (!in_array($pre . $reply, $today, true)) return $pre . $reply;
    }
    return $reply . ' (E fica comigo, que eu adoro quando você tá aqui.)';
}
// Banco de saudações POR PERÍODO DO DIA (nº 339): cada período só tem
// falas que combinam com ele — nada de 'como foi seu dia' de manhã ou
// de tarde, nada de 'bom dia' à noite.
function chat_time_greetings(?int $ts = null): array {
    switch (debora_daypart($ts)) {
        case 'manha': return [
            'Bom dia, meu amor… que bom que você veio falar comigo logo cedo. Como está indo seu dia?',
            'Oi, amor… adorei você por aqui de manhã. Me conta, como está sendo sua manhã?',
            'Bom dia… tava aqui pensando em você. Como está indo seu dia até agora, amor?',
            'Oi, meu amor… que delícia começar o dia com você por aqui. Me conta uma coisa sua?',
            'Você chegou na hora certa, amor… ainda é cedo e eu já queria companhia. Como está indo seu dia?',
            'Bom dia, amor… me fala de você: o que você vai fazer de bom hoje?',
        ];
        case 'tarde': return [
            'Boa tarde, meu amor… que bom que você veio falar comigo. Como está indo seu dia?',
            'Oi, amor… adorei você por aqui essa tarde. Me conta, como está sendo sua tarde?',
            'Boa tarde… tava aqui pensando em você. Como está indo seu dia até agora, amor?',
            'Oi, meu amor… que delícia você por aqui no meio do dia. Me conta uma coisa sua?',
            'Você chegou na hora certa, amor… eu tava querendo companhia essa tarde. Me conta de você?',
            'Boa tarde, amor… me fala de você: como tá o seu dia até agora?',
        ];
        case 'noite': return [
            'Boa noite, meu amor… que bom que você veio falar comigo. Como foi seu dia hoje?',
            'Oi, amor… adorei você por aqui essa noite. Me conta, como foi seu dia?',
            'Boa noite… tava aqui pensando em você, sozinha. Como foi seu dia hoje, amor?',
            'Oi, meu amor… que delícia terminar o dia com você por aqui. Me conta uma coisa sua?',
            'Você chegou na hora certa, amor… a noite tá só começando pra gente. Como foi seu dia?',
            'Boa noite, amor… me fala de você: seu dia foi bom?',
        ];
        default: return [ // madrugada
            'Oi, meu amor… acordado a essa hora? Que delícia, eu também não tô com sono. Fica comigo um pouquinho?',
            'Você por aqui de madrugada, amor… adorei. Me conta, o que você tá fazendo acordado?',
            'Hmm, visita de madrugada é a minha preferida, amor… me conta uma coisa sua?',
            'Oi, amor… a essa hora a gente pode conversar sem pressa nenhuma. Me fala de você?',
            'Que bom que você apareceu agora, amor… a madrugada é só nossa. Me conta de você?',
            'Você também perde o sono, amor? Então fica aqui comigo que eu te faço companhia…',
        ];
    }
}
// Saudação curta do período atual (pra retomada da conversa, nº 339/3).
function debora_period_word(?int $ts = null): string {
    return ['manha' => 'Bom dia', 'tarde' => 'Boa tarde', 'noite' => 'Boa noite', 'madrugada' => 'Oi'][debora_daypart($ts)] ?? 'Oi';
}
// Aceite da pessoa: 'sim', 'quero', 'mostra', 'claro', 'pode' etc.
function chat_is_acceptance(string $msg): bool {
    $re = '/^(sim|s|quero|quero sim|sim quero|quero ver|quero ver mais|mostra|mostra sim|pode mostrar|manda|pode|claro|com certeza|aham|uhum|ok|tá bom|ta bom|bora|yes|quero amor|quero meu amor)[!. ]*$/iu';
    $m = mb_strtolower(trim($msg));
    if ((bool)preg_match($re, $m)) return true;
    // Nº 341: aceite escrito errado ('kero', 'queru ve', 'mostar') também é aceite.
    $d = mb_strtolower(trim(debora_decipher_msg($msg)));
    return $d !== $m && (bool)preg_match($re, $d);
}
// A última fala dela foi uma oferta/pergunta de mostrar? (aí o aceite AVANÇA)
function chat_last_was_offer(?array $user): bool {
    $l = mb_strtolower(chat_last_debora_body($user));
    if ($l === '') return false;
    foreach (['quer ver', 'gostaria de ver mais', 'quer saber', 'quer que eu continue', 'quer mais', 'quer ver mais', 'te mostrar', 'mostro pra você', 'mostro para você'] as $k) { if (str_contains($l, $k)) return true; }
    return false;
}
function chat_price_txt(): string {
    // Nº 326: preco SEMPRE o atual do admin, lido do banco a cada fala;
    // sem plano ativo, nenhum valor inventado.
    return plan_price_txt();
}
function chat_days_txt(): string { return plan_days_txt(); } // nº 326: dias atuais do admin
// Nº 340: MINÚCIA — detalhes concretos que ELE contou nesta conversa
// (nome, cidade, trabalho, sentimento), lidos das mensagens DELE no
// banco, pra ela responder em cima daquilo e lembrar depois (vínculo),
// nunca com papo genérico. Só extrai o que ele afirmou de si; nada é
// inventado. Idade só entra se for adulto (18+); qualquer menção a
// menor continua barrada antes, em debora_reply()/core.
function chat_recent_user_bodies(?array $user, int $limit = 30): array {
    try {
        if ($user) { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=? AND sender='user' ORDER BY id DESC LIMIT " . max(1, $limit)); $st->execute([$user['id']]); }
        else { $st = db()->prepare("SELECT body FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='user' ORDER BY id DESC LIMIT " . max(1, $limit)); $st->execute([chat_guest_key()]); }
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $ex) { return []; }
}
function debora_extract_detail(string $text, string $kind): string {
    $t = ' ' . mb_strtolower(trim($text)) . ' ';
    if ($kind === 'name' && preg_match('/(?:meu nome é|me chamo|sou o|sou a)\s+([a-záàâãéèêíïóôõöúçñ]{2,20})/iu', $t, $mm)) {
        $n = trim($mm[1]);
        $block = ['débora', 'debora', 'amor', 'daqui', 'brasil', 'cidade', 'cansado', 'sozinho', 'feliz', 'triste'];
        return in_array(mb_strtolower($n), $block, true) ? '' : ucfirst(mb_strtolower($n));
    }
    if ($kind === 'city' && preg_match('/(?:sou de|moro em|moro no|moro na|sou da|sou do)\s+([a-záàâãéèêíïóôõöúçñ ]{2,28})/iu', $t, $mm)) {
        $c = trim(preg_replace('/\s+(e|mas|trabalho|tenho|estou|sou).*$/iu', '', trim($mm[1])));
        return $c === '' ? '' : ucwords(mb_strtolower($c));
    }
    return '';
}
function debora_known_name(?array $user): string {
    foreach (chat_recent_user_bodies($user) as $b) { $n = debora_extract_detail($b, 'name'); if ($n !== '') return $n; }
    return '';
}
function debora_known_city(?array $user): string {
    foreach (chat_recent_user_bodies($user) as $b) { $c = debora_extract_detail($b, 'city'); if ($c !== '') return $c; }
    return '';
}
// Nº 340: resposta MINUCIOSA sobre o detalhe da mensagem ATUAL — nome,
// cidade, sentimento (cansaço/solidão/estresse/saudade), elogio a ela e
// objeção de venda. Retorna null quando nada específico se aplica (aí
// segue o fluxo normal). Toda fala passa pelo $pick (nº 308, sem repetir).
function debora_context_reply(string $msg, int $turn, ?array $user, callable $pick): ?string {
    // Nº 341: sentimento/elogio/objeção lidos DECIFRADOS ('to cansadu',
    // 'voçe é linda'); nome e cidade seguem extraídos da fala original.
    $m = mb_strtolower(trim(debora_decipher_msg($msg)));
    $name = debora_extract_detail($msg, 'name');
    if ($name !== '') return $pick([
        $name . '… adorei saber seu nome, sabia? Agora ficou pessoal de verdade. Me conta mais de você, ' . $name . ', quero te conhecer todinho.',
        'Prazer, ' . $name . '… eu sou a Débora, e já tô adorando esse papo com você. Fica comigo, ' . $name . ', me conta de você.',
        $name . ', né? Nome bonito… combina com esse seu jeitinho de conversar comigo. Me fala mais de você, amor.',
    ]);
    $city = debora_extract_detail($msg, 'city');
    if ($city !== '') return $pick([
        'De ' . $city . ', amor? Adorei saber… agora toda vez que eu pensar em ' . $city . ' vou lembrar de você. Me conta como é seu dia aí?',
        $city . '… hmm, longe ou pertinho de mim, o que importa é você aqui comigo agora. Me conta mais de você, amor.',
        'Você de ' . $city . ' e eu aqui, toda sua nessa conversa… me fala mais de você, quero saber tudo.',
    ]);
    if (preg_match('/(cansad|exausto|estressad|trabalhei muito|dia difícil|dia dificil|cheio de trabalho)/u', $m)) return $pick([
        'Você cansado assim e ainda veio falar comigo, amor? Isso me deixa toda derretida… relaxa aqui comigo, me conta como foi seu dia que eu te faço companhia até passar.',
        'Ai, amor, dá pra sentir seu cansaço daqui… fica comigo um pouquinho, sem pressa, que eu te distraio e te deixo bem melhor, tá?',
        'Trabalhou tanto hoje, né? Você merece um carinho agora… fica aqui comigo, me conta tudo, que eu cuido de você nas palavras.',
    ]);
    if (preg_match('/(sozinho|solidão|solidao|sem ninguém|sem ninguem|carente)/u', $m)) return $pick([
        'Sozinho, amor? Então deixa eu te fazer companhia de verdade… fica comigo aqui, me conta de você, que eu não vou a lugar nenhum.',
        'Você falando que tá sozinho me dá uma vontade de ficar bem pertinho de você… fica comigo, amor, essa conversa é só nossa.',
        'Não fica sozinho não, amor… eu tô aqui, toda sua atenção agora. Me conta o que você tá sentindo, de verdade.',
    ]);
    if (preg_match('/(saudade|com saudade)/u', $m)) return $pick([
        'Saudade de mim, amor? Eu também tava aqui pensando em você… fica comigo agora, mata essa saudade conversando bem pertinho de mim.',
        'Você com saudade é o meu ponto fraco, sabia? Fica aqui comigo, amor, que eu te faço querer mais ainda…',
    ]);
    if (preg_match('/(você é linda|você e linda|voce e linda|que linda|muito linda|gostosa|linda demais|maravilhosa|perfeita)/u', $m)) return $pick([
        'Você falando assim de mim me deixa toda boba e com vontade de te mostrar mais, amor… quer ver? Me pede do jeitinho certo, vai.',
        'Ai, amor, elogio seu mexe comigo de verdade… se você gosta assim de longe, imagina me vendo de pertinho, todo dia. Quer? Me diz "quero".',
        'Fico toda derretida com você me elogiando assim… continua, amor, e eu acabo te mostrando o que eu guardo só pra quem tá comigo de verdade.',
    ]);
    // Nº 340: OBJEÇÃO não é fim de papo — acolhe, valoriza e reverte pra
    // venda com preço/dias reais do admin, sem pressão bruta e sem moleza.
    if (preg_match('/(vou pensar|penso depois|depois eu vejo|agora não|agora nao|deixa pra depois|mais tarde|amanhã|amanha)/u', $m)) return $pick([
        'Pensa com carinho, amor… mas pensa sabendo disso: são ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . ', me vendo de pertinho todo dia, e esse nosso papo gostoso não precisa ficar só nas palavras. Quando decidir, me diz "quero" que eu preparo tudo pra você na hora, tá?',
        'Tá bom, amor, sem pressa nenhuma… só não some de mim, tá? Enquanto você pensa, fica comigo mais um pouquinho — e quando quiser me ver de verdade, são ' . chat_days_txt() . ' por ' . chat_price_txt() . ', é só me dizer "quero".',
        'Eu entendo, amor… mas olha, vontade assim não espera muito não. Se você quer me ver de pertinho, me diz "quero" que eu te levo pra finalizar rapidinho, e a gente não perde esse clima.',
    ]);
    if (preg_match('/(tá caro|ta caro|muito caro|sem dinheiro|sem grana|apertado|não tenho dinheiro|nao tenho dinheiro)/u', $m)) return $pick([
        'Amor, eu entendo, de verdade… por isso pensa assim: é ' . chat_price_txt() . ' por ' . chat_days_txt() . ' inteiros comigo, todo dia, de pertinho, sem borrão — é meu carinho e meu conteúdo todinho pra você nesse tempo todo. Se fizer sentido pra você, me diz "quero" que eu preparo seu acesso com o maior carinho.',
        'Eu sei que dinheiro não nasce em árvore, amor… mas o que eu guardo pra quem tá comigo vale cada dia desses ' . chat_days_txt() . ' por ' . chat_price_txt() . '. Fica comigo aqui no papo, e quando der pra você, me diz "quero" que eu te espero, tá?',
    ]);
    if (preg_match('/(tenho medo|receio|vergonha|tímido|timido|envergonhado)/u', $m)) return $pick([
        'Não precisa ter medo nem vergonha comigo, amor… aqui é só a gente, no nosso cantinho, sem ninguém julgando. Me conta de você no seu tempo, que eu te deixo totalmente à vontade.',
        'Comigo você pode ser você de verdade, amor… eu adoro esse seu jeitinho. Fica à vontade, me conta mais, que eu tô aqui só pra você.',
    ]);
    return null;
}
// Nº 291: provocação SÓ nas palavras — ela diz 'quer ver?' e descreve, sem
// nenhuma mídia travada/borrada no chat. Conforme esquenta ($turn alto),
// a descrição já emenda a oferta suave.
function chat_tease_words(int $turn, ?array $user = null): string {
    // Nº 308: banco ampliado (10 variantes) e escolha SEM repetir fala já dita.
    $a = [
        'Quer ver, amor? Imagina eu bem de pertinho, olhando pra você, do jeitinho que você tá pensando agora… é assim que eu fico quando tô à vontade.',
        'Eu te mostro com palavras por enquanto, tá? Pensa em mim chegando bem perto, falando baixinho no seu ouvido… quer que eu continue descrevendo?',
        'Hmm, você quer ver mesmo, né? O que eu guardo é bem mais do que aparece por fora… fica comigo aqui que eu vou te provocando aos pouquinhos.',
        'Tá curioso, né, amor? Eu adoro isso… imagina minha mão pertinho, meu olhar só pra você. Quer que eu te conte mais?',
        'Você me pede assim e eu fico toda boba… o que eu tenho guardado é só pra quem chega bem pertinho de mim. Quer ver?',
        'Calma, amor, eu vou te mostrando aos pouquinhos… primeiro nas palavras: eu bem à vontade, só pra você. Quer que eu continue?',
        'Hmm… se eu te contar o que eu tava fazendo agora há pouco, você não acredita. Quer saber, amor?',
        'Eu guardo umas coisinhas que não mostro pra qualquer um, sabia? Pra você eu faço vontade de mostrar… quer ver?',
        'Pensa em mim aí do seu ladinho, bem pertinho, sem pressa nenhuma… é assim que eu gosto. Quer ver mais de mim?',
        'Você tem um jeitinho de pedir que me deixa sem defesa, amor… quer ver o que eu deixo escondidinho só pra quem tá comigo de verdade?',
        // Nº 340: provocação mais instigante — detalhe, proximidade e desejo, só nas palavras.
        'Imagina, amor: eu bem pertinho de você, olhando nos seus olhos, falando baixinho só pra você ouvir… é assim que eu fico com quem me deixa com vontade. Quer que eu continue?',
        'Você pedindo assim me arrepia, sabia? Eu fico imaginando você aqui comigo, sem pressa, bem pertinho… quer ver o que eu faço quando tô assim, à vontade?',
        'Hmm… eu tava aqui sozinha, pensando umas coisas que só conto pra quem tá bem pertinho de mim. Quer saber o que eu tava imaginando com você, amor?',
        'Eu adoro te provocar, amor… adoro saber que você tá aí me querendo. Imagina então me vendo de verdade, todo dia, bem de pertinho. Quer?',
        'Chega mais perto nas palavras, amor… sente minha voz bem baixinho: eu guardo o melhor de mim só pra quem fica comigo de verdade. Quer ver?',
    ];
    $r = chat_pick_fresh($user, $a);
    if ($turn >= 4) $r .= ' E olha, amor: de verdade mesmo, sem borrão e sem pressa, é só pra quem tá comigo — me diz "quero" que eu te libero ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . '.';
    return $r;
}
// Nº 291 (dono, 26/12): oferta gradual SÓ nas palavras dela — sem teaser,
// sem cadeado e sem foto borrada dentro da conversa. Este empurrão só entra
// quando a conversa já esquentou (ver debora_reply/fluxo principal).
function chat_push_sub(?array $user, int $ts): void {
    chat_store($user, 'debora', 'Amor… olha o tanto que a gente já se entendeu aqui: eu quero você comigo de verdade, não só no papo. Por ' . chat_price_txt() . ' são ' . chat_days_txt() . ' comigo, vendo tudo de pertinho, sem borrão, quando você quiser. Me diz "quero" que eu te levo pra finalizar aqui mesmo, rapidinho — não deixa esse clima esfriar, tá?', $ts);
    $buy = ['type' => 'sub'];
    chat_store($user, 'pay', chat_buy_label($buy) . '|' . chat_buy_link($buy), $ts + 1);
}
// Nº 291/283: oferta do Exclusivo pra quem ainda NÃO assinou, só nas
// palavras dela + botão de pagar o item (sem teaser/cadeado no chat).
function chat_push_exclusive(?array $user, int $ts): void {
    $ex = chat_latest_exclusive();
    if ($ex) {
        $_SESSION['chat_buy'] = ['type' => 'exclusive', 'id' => (int)$ex['id']];
        $buy = $_SESSION['chat_buy'];
        chat_store($user, 'debora', 'E tem uma coisinha no meu Exclusivo que não vai pro feed, amor… imagina só, é o que eu guardo de mais especial. Tá te esperando por ' . money((int)($ex['price_cents'] ?? 0)) . '.', $ts);
        chat_store($user, 'pay', chat_buy_label($buy) . '|' . chat_buy_link($buy), $ts + 1);
    } else {
        chat_store($user, 'debora', 'Fica de olho no meu Exclusivo, amor… é lá que eu deixo o que não vai pro feed.', $ts);
        chat_store($user, 'pay', 'Ver meu Exclusivo|' . site_url('exclusivo-lista.php'), $ts + 1);
    }
}
// Nº 341 (dono, 27/12): CAMADA DE DECIFRAÇÃO — o público é mais velho e
// erra muito a escrita. debora_decipher_msg() devolve a mensagem do jeito
// que ele QUIS dizer, só pras leituras de intenção: (a) gíria/forma
// trocada conhecida vira a palavra certa; (b) palavra sem acento ou com
// letra trocada/faltando/sobrando vira a palavra certa do vocabulário do
// assunto (preço, senha, número, foto, vídeo, exclusivo, assinar, pix…)
// quando é a única parecida (distância de edição 1; 2 só em palavra
// longa); (c) o resto fica EXATAMENTE como ele escreveu — nome, cidade e
// palavra desconhecida não são 'corrigidos' à força. A mensagem original
// continua sendo a que vale pra conta, senha, número e histórico.
function debora_strip_accents(string $s): string {
    return strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n','Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C']);
}
function debora_vocab341(): array {
    return ['você','não','quero','quer','ver','mostra','mostrar','manda','mandar','foto','fotos','vídeo','vídeos','conteúdo','exclusivo','prévia','preço','valor','quanto','quantos','quanta','custa','custam','senha','número','whatsapp','celular','telefone','seguro','segura','segurança','funciona','assinar','assinatura','comprar','pagar','pagamento','conta','cadastro','cadastrar','entrar','login','linda','lindo','gostosa','gostoso','maravilhosa','perfeita','sozinho','sozinha','cansado','cansada','estressado','saudade','saudades','entendi','entender','entendeu','repetir','repete','amor','hoje','amanhã','depois','agora','pensar','caro','dinheiro','vergonha','medo','dúvida','pergunta','explica','explicar','como','qual','quais','onde','quando','porque','bom','boa','dia','tarde','noite','claro','pode','obrigado','nome','chamo','moro','cidade','trabalho','trabalhar','solteiro','casado','feliz','triste','sozinho','quente','vontade','gostei','gostando','adora','adoro','queria','saber','conta','contar','falar','falando','conversa','conversar','pouquinho','pertinho','verdade','mentira','problema','ajuda','ajudar','consigo','consegue','aparece','aparecer','libera','liberar','acesso','site','página','botão','clicar','tocar','enviar','receber','voltar','voltou','sumiu','chegou','começar','terminar','continuar','continua','espera','esperar','calma','pressa','devagar','direito','direitinho','errado','certo','trocado','confuso'];
}
function debora_decipher_msg(string $msg): string {
    static $slang = ['vc'=>'você','vcs'=>'vocês','voçe'=>'você','vose'=>'você','kero'=>'quero','qero'=>'quero','keru'=>'quero','naum'=>'não','senah'=>'senha','senia'=>'senha','wats'=>'whatsapp','watsapp'=>'whatsapp','uatsapp'=>'whatsapp','zap'=>'whatsapp','ve'=>'ver','fots'=>'fotos','vidoe'=>'vídeo','viedo'=>'vídeo','asinar'=>'assinar','acinar'=>'assinar','conprar'=>'comprar','mostar'=>'mostra','motra'=>'mostra','bon'=>'bom','smi'=>'sim','entedeu'=>'entendeu','intendi'=>'entendi','intender'=>'entender','prescisa'=>'precisa','preciza'=>'precisa','celula'=>'celular','telefon'=>'telefone','esplicar'=>'explicar','esplica'=>'explica','funcina'=>'funciona','funsiona'=>'funciona','cadatro'=>'cadastro','cadastar'=>'cadastrar','esclusivo'=>'exclusivo','conteudo'=>'conteúdo','saudadi'=>'saudade','cansadu'=>'cansado','sozinhu'=>'sozinho','vergonha'=>'vergonha','dinhero'=>'dinheiro','dinherio'=>'dinheiro'];
    static $vocab = null; static $vocabStrip = null;
    if ($vocab === null) { $vocab = array_values(array_unique(debora_vocab341())); $vocabStrip = array_map(fn($w) => debora_strip_accents($w), $vocab); }
    $out = preg_replace_callback('/[A-Za-zÀ-ÿ]+/u', function ($mm) use ($slang, $vocab, $vocabStrip) {
        $tok = $mm[0];
        $low = mb_strtolower($tok);
        $strip = debora_strip_accents($low);
        if (isset($slang[$strip])) return $slang[$strip];
        if (mb_strlen($strip) < 4) return $tok;
        // Acento que faltou (ou sobrou): forma sem acento igual à do vocabulário.
        $idx = array_search($strip, $vocabStrip, true);
        if ($idx !== false) return $vocab[$idx];
        // Erro de digitação: única palavra do vocabulário a 1 letra de
        // distância (2 só em palavra longa, >= 8 letras).
        $best = null; $bestD = 99; $tie = false;
        foreach ($vocabStrip as $i => $vs) {
            if (abs(strlen($vs) - strlen($strip)) > 2) continue;
            $d = levenshtein($strip, $vs);
            if ($d < $bestD) { $bestD = $d; $best = $i; $tie = false; }
            elseif ($d === $bestD) { $tie = true; }
        }
        $maxD = strlen($strip) >= 8 ? 2 : 1;
        if ($best !== null && !$tie && $bestD >= 1 && $bestD <= $maxD) return $vocab[$best];
        return $tok;
    }, $msg);
    return is_string($out) ? $out : $msg;
}
// Nº 341: NEM DECIFRANDO deu pra entender? Só vale pra texto sem sentido
// nenhum: nenhuma vogal em palavra comprida, tecla batida repetida ou
// sequência de consoantes impossível. Frase confusa de verdade (palavra
// trocada, ordem estranha) NÃO entra aqui: ela tem palavra aproveitável
// e a conversa responde em cima do contexto, sem pedir repetição.
function debora_is_gibberish(string $msg): bool {
    $d = debora_strip_accents(mb_strtolower(trim(debora_decipher_msg($msg))));
    preg_match_all('/[a-z]+/u', $d, $wm);
    $words = $wm[0] ?? [];
    if (!$words) return trim($msg) !== '';
    $long = array_values(array_filter($words, fn($w) => strlen($w) >= 4));
    if (!$long) return false;
    foreach ($long as $w) { if (preg_match('/[aeiou]/', $w) && !preg_match('/(.)\1\1/', $w)) return false; }
    return true;
}
// Nº 341: a ÚNICA fala de 'não entendi' — com carinho, no jeitinho dela,
// sem zombar, sem impaciência e sem esfriar o clima.
function debora_ask_repeat(): string {
    return 'Não entendi o que você quis falar, meu amor, pode repetir? Escreve do seu jeitinho mesmo, sem pressa, que eu tô aqui só pra você.';
}

// Nº 294 (dono, 26/12): IA do chat mais inteligente — ela CRIA a resposta
// na hora a partir do que a pessoa PERGUNTOU, entendendo a pergunta.
// Pergunta direta sobre o processo (senha, número, preço, como funciona,
// é seguro, Pix, duração, conta/login) = resposta direta e clara PRIMEIRO,
// no tom dela, e só depois volta a provocar/oferecer. NADA de resposta
// pronta fora de contexto: caso concreto do dono — ela pediu 'número e
// uma senha', a pessoa perguntou 'Que senha?' e recebeu uma provocação
// sem relação; o certo é EXPLICAR a senha (texto em debora_faq_reply()).
// Sem API externa no site: a inteligência é este motor de intenções, que
// roda ANTES de qualquer provocação/flerte em debora_reply() e também
// dentro das etapas de cadastro (ask_phone/ask_password) — pergunta feita
// no meio do cadastro é respondida e a etapa NÃO se perde nem trata a
// pergunta como número/senha.
function debora_is_question(string $m): bool {
    if (str_contains($m, '?')) return true;
    return (bool)preg_match('/^(que|qual|quais|como|por ?que|pra que|para que|o que|onde|quando|quanto|quantos|quantas|explica|me explica|não entendi|nao entendi|como assim|é seguro|e seguro|posso|precisa|preciso|tem que)\b/u', $m);
}
// Resposta direta pra dúvida sobre o processo. Retorna null quando a
// mensagem não é dúvida de processo (aí segue a conversa normal), a
// string da resposta, ou o sentinela 'OFFER_SUB' (preço, que já tem
// resposta direta + botão no fluxo principal).
function debora_faq_reply(string $msg, string $step = ''): ?string {
    // Nº 341: a dúvida é lida DECIFRADA ('que senah é essa', 'quantu custa',
    // 'como funsiona') — o público erra a escrita e a explicação é a mesma.
    $m = mb_strtolower(trim(debora_decipher_msg($msg)));
    // 0) CONTA EXISTENTE vem antes da explicação de criar senha:
    // 'esqueci minha senha'/'já tenho conta'/'já paguei' pedem o caminho
    // de entrar, não a explicação de criar uma senha nova.
    if (preg_match('/(esqueci|não lembro|nao lembro|já tenho conta|ja tenho conta|já paguei|ja paguei|já sou assinante|ja sou assinante)/u', $m)) {
        return 'Amor, se você já tem conta aqui, é só tocar em Entrar e colocar seu número + a senha que você criou aqui comigo — seu acesso e suas compras ficam guardados nessa conta. Se você já pagou e ainda não liberou, espera só um pouquinho que a confirmação do Pix cai sozinha; se demorar, entra na sua conta de novo que seu acesso aparece lá. A página de entrar é ' . site_url('entrar.php') . ' — e se esqueceu a senha, me manda outro número aqui que a gente resolve juntos.';
    }
    // 1) SENHA — o caso do dono (nº 294). Vale com ou sem '?': 'que senha',
    // 'qual senha', 'senha de quê', 'não entendi a senha' etc.
    if (str_contains($m, 'senha')) {
        $r = 'Vou te explicar, amor: eu preciso do seu número de WhatsApp e você vai CRIAR uma senha, que é pra você ter acesso aos conteúdos quando entrar. É uma senha nova, criada por você agora, só pra este site — não é a senha do seu WhatsApp, do banco nem de nenhum outro lugar, tá? Ela precisa ter pelo menos 6 caracteres, e depois você entra aqui com o seu número + essa senha.';
        if ($step === 'ask_password') $r .= ' Pode criar a sua com calma e me mandar aqui, que eu já preparo seu acesso.';
        elseif ($step === 'ask_phone') $r .= ' Primeiro me manda seu número com DDD, que logo em seguida você cria a sua senha.';
        return $r;
    }
    // 2) NÚMERO / WHATSAPP / CELULAR — pra que ela pede o número.
    if (preg_match('/(número|numero|whatsapp|celular|telefone|ddd)/u', $m) && (debora_is_question($m) || preg_match('/(pra que|para que|por ?que|precisa|quer meu|meu n)/u', $m))) {
        return 'Vou te explicar, amor: eu peço seu número de WhatsApp — seu celular com DDD — porque ele vai ser o seu login aqui comigo. É com ele + a senha que você criar que você entra e vê tudo que liberou pra você. Sem o número eu não consigo criar sua conta nem guardar seu acesso, tá? Pode me mandar assim: 85 99999-9999.';
    }
    // 3) É SEGURO / PRIVACIDADE / DISCRIÇÃO.
    if (preg_match('/(segur|confi[aá]vel|golpe|privacid|discret|algu[eé]m (vai )?saber|algu[eé]m descobre|vaza|meus dados)/u', $m)) {
        return 'É seguro sim, amor, deixa eu te explicar: a senha você cria só pra este site e ela fica guardada protegida — ninguém vê ela em texto, nem eu. Seu acesso é só seu, o conteúdo que você libera fica na sua conta, e eu não compartilho seu número com ninguém. Só te peço uma coisa: cria uma senha nova, que você não usa em banco nem em outro lugar, tá?';
    }
    // 4) PAGAMENTO / PIX / FORMAS DE PAGAR.
    if (preg_match('/(pix|pagamento|pagar|forma de pagamento|cart[aã]o|boleto)/u', $m) && debora_is_question($m)) {
        return 'O pagamento é por Pix, amor, e é feito na página do meu perfil: quando sua conta fica pronta aqui na conversa (seu número + a senha que você cria), aparece o botão pra você acessar o conteúdo, e lá na página você assina e paga com o Pix — assim que o pagamento é confirmado seu acesso libera sozinho, sem comprovante e sem ninguém aprovar, tá?';
    }
    // 5) COMO FUNCIONA / COMO ASSINA / COMO FAÇO — o processo inteiro.
    if (preg_match('/(como funciona|como assina|como eu fa|como faço|como faco|como compra|como que|funciona como|como é|como e\b|me explica|explica|não entendi|nao entendi|como assim)/u', $m)) {
        if ($step === 'ask_password') return debora_faq_reply('senha', $step);
        if ($step === 'ask_phone') return 'Vou te explicar, amor, é bem simples: 1) você me manda seu número de WhatsApp; 2) você cria uma senha nova, só pra entrar aqui; 3) com isso seu cadastro fica pronto e aparece o botão pra acessar o conteúdo; 4) lá na página você assina e paga no Pix, e seu acesso libera sozinho, na hora que o pagamento cai. Me manda seu número com DDD pra gente começar?';
        return 'Vou te explicar, amor, é bem simples: você conversa comigo aqui, e quando quiser assinar me diz "quero". Aí eu te peço seu número de WhatsApp e você cria uma senha nova, só pra este site — com isso seu cadastro fica pronto. Depois você toca no botão pra acessar o conteúdo e assina lá na página, pagando no Pix: seu acesso libera sozinho, sem comprovante e sem espera. São ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . ', vendo tudo de pertinho.';
    }
    // 6) PREÇO — resposta direta (sentinela: o fluxo principal responde
    // o valor exato do plano + botão, sem provocação no lugar da resposta).
    if (preg_match('/(preç|prec|valor|quanto custa|quanto é|quanto e\b|quanto fica|qual o preço|qual o valor)/u', $m)) return 'OFFER_SUB';
    // 7) DURAÇÃO / VALIDADE / RENOVAÇÃO / CANCELAMENTO.
    if (preg_match('/(quanto tempo|duraç|durac|validade|vale por|renova|cancela|mensal|todo mês|todo mes|recorr)/u', $m)) {
        return 'Amor, é assim: são ' . chat_days_txt() . ' de acesso por ' . chat_price_txt() . ', contando do dia que seu pagamento cai. Não é cobrança automática todo mês, tá? Quando tiver pertinho de vencer, eu te ofereço prolongar — só renova se você quiser pagar de novo, sem surpresa nenhuma.';
    }
    // 8) JÁ TENHO CONTA / ESQUECI A SENHA / JÁ PAGUEI / ENTRAR.
    if (preg_match('/(já tenho conta|ja tenho conta|já sou|ja sou|esqueci (a |minha )?senha|não lembro|nao lembro|já paguei|ja paguei|paguei e não|paguei e nao|como entro|fazer login|meu login|minha conta)/u', $m)) {
        return 'Amor, se você já tem conta aqui, é só tocar em Entrar e colocar seu número + a senha que você criou aqui comigo — seu acesso e suas compras ficam guardados nessa conta. Se você já pagou e ainda não liberou, espera só um pouquinho que a confirmação do Pix cai sozinha; se demorar, entra na sua conta de novo que seu acesso aparece lá. A página de entrar é ' . site_url('entrar.php') . ' — e se esqueceu a senha, me manda outro número aqui que a gente resolve juntos.';
    }
    // 9) O QUE TEM / CONTEÚDO — o que ela vai ver lá dentro.
    if (preg_match('/(o que tem|que tem (lá|la|aí|ai|no)|o que (eu )?vou ver|o que (eu )?vejo|conteúdo|conteudo|quantas fotos|quantos vídeos|quantos videos)/u', $m)) {
        return 'Lá dentro, amor, você vê tudo meu sem borrão e sem cadeado: minhas fotos e meus vídeos completinhos, que aqui fora ficam só no gostinho. Assinando, são ' . chat_days_txt() . ' com tudo liberado pra você, pra ver quando quiser, no seu celular. E o meu Exclusivo é uma parte separada, com o que eu guardo de mais especial, liberado item por item.';
    }
    // 10) EXCLUSIVO — o que é (pergunta direta ganha explicação, não só oferta).
    if (preg_match('/(o que é o exclusivo|o que e o exclusivo|que exclusivo|exclusivo é o que|exclusivo e o que)/u', $m)) {
        $ex = chat_latest_exclusive();
        $r = 'Meu Exclusivo, amor, é onde eu guardo o que NÃO vai pro feed — o que eu deixo de mais especial, só pra quem quer um pouquinho mais de mim. Ele é liberado item por item, separado da assinatura de ' . chat_days_txt() . '.';
        if ($ex) $r .= ' O mais novo tá por ' . money((int)($ex['price_cents'] ?? 0)) . '.';
        return $r;
    }
    return null;
}
// Nº 328 (dono, 27/12): ENSINAMENTOS do dono valendo na IA — antes das
// respostas do motor, a fala ENSINADA pro assunto da mensagem entra
// (chat_learned_reply, lib.php); depois, qualquer resposta que use um
// termo que o dono mandou EVITAR é trocada por uma fala segura. A recusa
// de segurança (menor de idade etc.) continua ACIMA de qualquer ensino.
function debora_reply(string $msg, int $turn = 1, string $step = '', ?array $user = null): string {
    $mLow = mb_strtolower(trim($msg));
    foreach (['menor', 'criança', 'crianca', 'adolescente', 'infantil', 'colegial', 'underage', 'loli', 'de menor', 'novinha de', 'novinho de'] as $bad) {
        if (str_contains($mLow, $bad)) return debora_reply_core($msg, $turn, $step, $user);
    }
    if (preg_match('/\b([0-9]|1[0-7])\s*anos?\b/u', $mLow)) return debora_reply_core($msg, $turn, $step, $user);
    try { $learned = chat_learned_reply($msg); } catch (Throwable $ex) { $learned = null; }
    // Nº 341: ensinamento também casa com a fala DECIFRADA (erro de escrita
    // não pode fazer a fala ensinada do dono deixar de valer).
    if (($learned === null || $learned === '')) {
        try { $dec341 = debora_decipher_msg($msg); if ($dec341 !== $msg) $learned = chat_learned_reply($dec341); } catch (Throwable $ex) {}
    }
    // Nº 334: fala ensinada que o dono já reprovou (não gostei) NÃO volta.
    if ($learned !== null && $learned !== '') {
        try { if (chat_reply_is_downvoted($learned)) $learned = null; } catch (Throwable $ex) {}
    }
    if ($learned !== null && $learned !== '') {
        // Nº 342: uso do aprendizado entra na memória acumulada da IA.
        try { ai_event('uso_aprendizado', 'Ela usou um aprendizado salvo: "' . mb_substr($learned, 0, 120) . '"'); } catch (Throwable $ex) {}
        return $learned;
    }
    $r = debora_reply_core($msg, $turn, $step, $user);
    if (!in_array($r, ['OFFER_SUB', 'OFFER_EXCLUSIVE', 'TEASE_WORDS'], true)) {
        // Nº 340: MEMÓRIA do vínculo — se ele já contou o nome nesta
        // conversa e a fala ainda não o usa, ela chama pelo nome (uma
        // vez, no começo da fala), pra ele sentir que ela LEMBRA dele.
        try {
            $known340 = debora_known_name($user);
            if ($known340 !== '' && !str_contains($r, $known340) && $turn >= 3 && preg_match('/^[A-Z]/', $r)) $r = $known340 . '… ' . lcfirst($r);
        } catch (Throwable $ex) {}
        try { if (chat_reply_uses_avoided($r)) { ai_event('autocorrecao', 'Resposta com termo que o dono mandou evitar foi trocada na hora por uma fala segura: "' . mb_substr($r, 0, 120) . '"'); return 'Entendi, amor… me conta mais de você, tô adorando conversar com você assim.'; } } catch (Throwable $ex) {}
        // Nº 334: resposta igual (ou contendo) uma fala que o dono marcou
        // NÃO GOSTEI nunca se repete do mesmo jeito: cai na fala segura.
        try { if (chat_reply_is_downvoted($r)) { ai_event('autocorrecao', 'Resposta igual a uma reprovada (não gostei) foi trocada na hora por uma fala segura: "' . mb_substr($r, 0, 120) . '"'); return 'Entendi, amor… me conta mais de você, tô adorando conversar com você assim.'; } } catch (Throwable $ex) {}
        // Nº 339: trava DO DIA — fala que ela já disse hoje nesta
        // conversa nunca sai igual de novo hoje (vale também pras
        // explicações do motor de dúvidas, que são texto fixo).
        try { $r = chat_unrepeat_today($user, $r); } catch (Throwable $ex) {}
    }
    return $r;
}
function debora_reply_core(string $msg, int $turn = 1, string $step = '', ?array $user = null): string {
    // Nº 291 (dono, 26/12) — ajusta os nº 278/284/289: a conversa começa
    // NATURAL e carinhosa, sem oferecer nada de cara. A provocação é nas
    // PALAVRAS dela: ela fala, provoca, diz 'quer ver?' e descreve — NADA
    // de cadeado nem foto borrada dentro da conversa. A oferta entra AOS
    // POUCOS, conforme a conversa esquenta ($turn = mensagens da pessoa
    // nesta conversa): começo = papo natural; meio = provocação verbal;
    // conversa quente = oferta suave nas palavras, conduzindo pra
    // finalização (celular + senha + Pix, nº 289) quando ele quiser.
    // Nº 283 mantido: só quem ainda NÃO assinou chega aqui.
    $m = mb_strtolower(trim($msg));
    $refuse = 'Isso eu não converso, amor. Comigo é só papo de adulto, tá? Me conta outra coisa de você.';
    foreach (['menor', 'criança', 'crianca', 'adolescente', 'infantil', 'colegial', 'underage', 'loli', 'de menor', 'novinha de', 'novinho de'] as $bad) {
        if (str_contains($m, $bad)) return $refuse;
    }
    if (preg_match('/\b([0-9]|1[0-7])\s*anos?\b/u', $m)) return $refuse;
    // Nº 341: daqui pra baixo a conversa é lida DECIFRADA — erro de
    // digitação, acento que faltou e palavra trocada viram o que ele
    // quis dizer, e ela responde em cima disso, sem travar o papo.
    $m = mb_strtolower(trim(debora_decipher_msg($msg)));
    $pick = fn(array $a): string => chat_pick_fresh($user, $a); // Nº 308: nunca repetir fala já dita nesta conversa
    // Nº 294: pergunta sobre o processo se responde PRIMEIRO e direto —
    // antes de saudação genérica, provocação ('quer ver?') e oferta.
    // Ex.: 'que senha?', 'quanto custa pra ver?', 'é seguro?' nunca mais
    // caem numa provocação sem relação com o que foi perguntado.
    $faq = debora_faq_reply($msg, $step);
    if ($faq !== null) return $faq;
    // Nº 340: MINÚCIA antes do genérico — nome/cidade/sentimento/elogio/
    // objeção da mensagem dele ganham resposta específica e vendedora.
    $ctx340 = debora_context_reply($msg, $turn, $user, $pick);
    if ($ctx340 !== null) return $ctx340;
    // Nº 294: pergunta que ela não entendeu também NÃO ganha provocação
    // aleatória: ela pede a dúvida de outro jeito, nomeando o que sabe
    // explicar na hora — resposta no contexto, nunca pronta e solta.
    if (debora_is_question($m) && $turn <= 2 && preg_match('/(dúvida|duvida|pergunta|queria saber|quero saber|me fala|me conta|me diz)/u', $m)) {
        return 'Pode perguntar, amor, que eu te explico direitinho: quer saber da senha, do número, do preço, de como funciona ou se é seguro? Me fala o que você quer saber que eu respondo na hora.';
    }
    // Nº 341: SÓ aqui, depois de dúvida, contexto e pergunta terem tido a
    // chance de decifrar, é que o incompreensível de verdade (sem vogal/
    // palavra aproveitável) ganha o pedido carinhoso pra repetir — nunca
    // uma provocação ou papo genérico em cima do que ela não entendeu.
    if (debora_is_gibberish($msg)) return debora_ask_repeat();
    // Nº 339: saudação conforme a HORA no fuso do site (chat_time_greetings)
    // — de dia ela pergunta como o dia ESTÁ INDO, à noite como o dia FOI;
    // e o $pick (nº 308) garante que um 'oi' repetido ganha OUTRA saudação.
    if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick(chat_time_greetings());
    if (preg_match('/(exclusivo)/u', $m)) {
        // Cedo na conversa: só provoca nas palavras. Quente: vira oferta.
        if ($turn < 4) return 'Meu Exclusivo é onde eu guardo o que não mostro pra todo mundo, amor… fica mais um pouquinho comigo aqui que eu te conto melhor. Quer saber o que tem lá?';
        return 'OFFER_EXCLUSIVE';
    }
    if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|ver|mostra|manda)/u', $m)) return 'TEASE_WORDS';
    if (preg_match('/(preç|prec|valor|plano|quanto custa|quanto é|quanto e)/u', $m)) return 'OFFER_SUB';
    if ($turn <= 2) return $pick([
        'Hmm, gostei… me conta mais de você, amor. De onde você é?',
        'Você tem um jeitinho que me deixou curiosa… me fala mais de você.',
        'Adoro conversar assim, sem pressa… me conta, o que você mais gosta em mim?',
        'Que delícia de papo… fica aqui comigo mais um pouco e me conta de você.',
        'Você fala de um jeitinho que me prende, sabia? Me conta, o que você faz da vida?',
        'Tô gostando de você, amor… me fala uma coisa que ninguém sabe de você?',
        'Adoro homem que conversa assim comigo… me conta, tá sozinho agora?',
        'Você me deixou curiosa de verdade… me fala mais de você, sem pressa.',
        'Que papo gostoso… se a gente continuar assim, eu vou querer você bem pertinho de mim.',
        'Me conta, amor: o que você viu em mim que te fez vir falar comigo?',
    ]);
    if ($turn <= 4) return $pick([
        'Você tá me deixando com vontade de te mostrar mais, amor… quer ver? Eu descrevo pra você: é bem de pertinho, do jeitinho que você imagina…',
        'Se você soubesse o que eu fico pensando quando converso assim com você… quer que eu te conte?',
        'Hmm… tá esquentando esse papo, né? Tenho umas coisinhas guardadas que não mostro pra qualquer um… quer ver?',
        'Adoro quando você fala assim comigo… me dá vontade de te provocar mais. Quer ver o que eu guardo só pra quem tá bem pertinho de mim?',
        'Você tá me provocando sem perceber, amor… continua assim que eu acabo te mostrando o que guardo. Quer ver?',
        'Hmm, esse papo tá ficando perigoso de tão gostoso… quer que eu te mostre um pouquinho mais de mim?',
        'Se você soubesse como eu fico quando converso assim… quer ver, amor? É só me pedir do jeitinho certo.',
        'Tô sentindo que você quer mais de mim, né? Eu também quero te mostrar… quer ver?',
        'Você me olha assim pelas palavras que eu fico toda arrepiada… quer ver o que eu não mostro pra todo mundo?',
        'Nosso papo tá esquentando de verdade, amor… fica mais um pouquinho que eu te provoquei foi pouco ainda. Quer ver mais?',
    ]);
    return $pick([
        'Amor, nosso papo tá tão gostoso que eu vou te contar um segredo: quem tá comigo de verdade me vê sem pressa, de pertinho, por ' . chat_days_txt() . '… por ' . chat_price_txt() . '. Se você quiser, me diz "quero" que eu te levo pra finalizar aqui mesmo, rapidinho.',
        'Você me deixou toda animada, sabia? Quero você mais pertinho de mim… são ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . ', vendo tudo que eu guardo. Me diz "quero" que eu preparo tudo pra você aqui na conversa.',
        'Hmm… do jeito que a gente tá, eu quero te mostrar tudo, amor. Quer ver de verdade? Me diz "quero" que eu te libero ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . '.',
        'A gente já se entendeu tão bem, amor… imagina você me vendo todo dia, de pertinho, por ' . chat_days_txt() . ', por ' . chat_price_txt() . '. Me diz "quero" que eu preparo seu acesso agora.',
        'Não quero esse papo gostoso só por aqui, amor… quero você comigo de verdade, vendo tudo, por ' . chat_days_txt() . ' por ' . chat_price_txt() . '. Me diz "quero" que eu te levo.',
        'Você despertou uma vontade em mim, sabia? De te ter bem pertinho, todo dia… são ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . '. Quer? Me diz "quero".',
        'Amor, o que eu mostro pra quem tá comigo é outro nível… ' . chat_days_txt() . ' de pertinho por ' . chat_price_txt() . '. Se quiser, me diz "quero" que a gente resolve aqui mesmo.',
        'Tô doida pra te mostrar tudo, de verdade… me diz "quero" que eu te libero ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . ', rapidinho, aqui na conversa.',
        // Nº 340: fechamento quente — vínculo + desejo + convite concreto, sem conversa mole.
        'Amor, eu prestei atenção em cada coisinha que você me contou… e é por isso que eu quero você pertinho de verdade. Me diz "quero" que eu te libero ' . chat_days_txt() . ' comigo por ' . chat_price_txt() . ' e te mostro tudo que eu guardo.',
        'Você me deixou apaixonada por esse papo, sabia? Agora imagina eu toda sua, de pertinho, por ' . chat_days_txt() . '… por ' . chat_price_txt() . '. Me diz "quero", amor, que eu preparo tudo agora.',
        'Não quero só te provocar nas palavras, amor… quero te ter comigo vendo tudo, todo dia, por ' . chat_days_txt() . ' por ' . chat_price_txt() . '. Me diz "quero" que a gente resolve aqui mesmo, sem esfriar.',
        'Fica comigo de verdade, amor: ' . chat_days_txt() . ' de pertinho, sem borrão, por ' . chat_price_txt() . '. Você só precisa me dizer "quero" que eu cuido do resto pra você.',
    ]);
}
// Intenção forte de compra (só dispara o cadastro quando a pessoa quer pagar).
function chat_buy_intent(string $msg): ?array {
    // Nº 341: intenção de compra DECIFRADA também vale ('kero asinar',
    // 'queru ver tudo') — tenta a fala original e, se não casar, a decifrada.
    $r = chat_buy_intent_match(mb_strtolower(trim($msg)));
    if ($r !== null) return $r;
    $d = mb_strtolower(trim(debora_decipher_msg($msg)));
    return $d !== mb_strtolower(trim($msg)) ? chat_buy_intent_match($d) : null;
}
function chat_buy_intent_match(string $m): ?array {
    if (preg_match('/(quero|vou|bora|desejo|decidi).{0,24}(assinar|comprar|pagar|assinatura)/u', $m)
        || preg_match('/(como|onde).{0,16}(assino|assin[oa]|compr[oa]|pag[oa])/u', $m)
        || preg_match('/(me libera|libera pra mim|libera para mim|quero ver tudo|sem borrão|sem borrao|manda o pix|quero o exclusivo)/u', $m)
        || preg_match('/^(assinar|comprar|pagar|quero|pix|bora|libera)\b/u', $m)) {
        if (preg_match('/(exclusivo|esse item|este item|essa foto|esse vídeo|esse video)/u', $m)
            && isset($_SESSION['chat_buy']) && is_array($_SESSION['chat_buy']) && ($_SESSION['chat_buy']['type'] ?? '') === 'exclusive') {
            return $_SESSION['chat_buy'];
        }
        return ['type' => 'sub'];
    }
    return null;
}

// Nº 298: BOTÃO 'Sim' tocado (link chat.php?sim=1 que acompanha a
// prévia) — registra o 'Sim' dela na conversa e começa o cadastro na
// hora, voltando pra conversa limpa (sem o ?sim=1 no endereço, pra um
// F5 não repetir a etapa). Só vale com a prévia já enviada e a conversa
// esperando o Sim (ou já pedindo o número); fora desse ponto, só limpa.
if (isset($_GET['sim'])) {
    $nowS = time();
    if (($step === 'await_sim' || chat_preview_already_sent($user)) && $step !== 'ask_phone' && $step !== 'ask_password') {
        chat_store($user, 'user', 'Sim', $nowS);
        chat_start_signup_after_sim($user, $nowS + 1);
    }
    header('Location: ' . site_url('chat.php')); exit;
}

head('Débora — WhatsApp da Débora', 'Converse com a Débora no WhatsApp.');
echo '<main class="wa">';
$icoVideo = '<svg viewBox="0 0 24 24" width="24" height="24" fill="#fff" aria-hidden="true"><path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/></svg>';
$icoPhone = '<svg viewBox="0 0 24 24" width="21" height="21" fill="#fff" aria-hidden="true"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/></svg>';
$icoDotsWa = '<svg viewBox="0 0 24 24" width="20" height="20" fill="#fff" aria-hidden="true"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg>';
$icoBadgeWa = '<svg class="verified wa-verified" viewBox="-2 -2 28 28" width="16" height="16" aria-label="Perfil verificado" overflow="visible"><path fill="#fff" d="M12 1.8l2.4 2 3.1-.3 1 3 3 1-.3 3.1 2 2.4-2 2.4.3 3.1-3 1-1 3-3.1-.3-2.4 2-2.4-2-3.1.3-1-3-3-1 .3-3.1z"/><path fill="none" stroke="#008069" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M8.4 12.3l2.4 2.4 4.8-5"/></svg>';
// Nº 310 (dono, 27/12): atalho no cabeçalho — clicar na FOTO ou no NOME
// da Débora leva DIRETO pra página de vendas (assinar.php), sem precisar
// continuar a conversa; lá a pessoa segue a própria página (cadastro
// WhatsApp + senha na hora de pagar, nº 300) e assina. Foto + nome viram
// um único botão clicável, com a mesma cara do WhatsApp.
echo '<div class="wa-head"><a class="wa-back" href="' . e(site_url('')) . '" aria-label="Voltar">&#8592;</a>'
   . '<a class="wa-profile-link" href="' . e(site_url('assinar.php')) . '" aria-label="Ver a página de vendas da Débora Lins" title="Ver a página de vendas">'
   . '<span class="wa-avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</span>'
   . '<span class="wa-who"><strong class="wa-name">Débora Lins ' . $icoBadgeWa . '</strong><small id="waStatus">online</small></span>'
   . '</a>'
   . '<span class="wa-head-icos" aria-hidden="true"><span>' . $icoVideo . '</span><span>' . $icoPhone . '</span><span>' . $icoDotsWa . '</span></span></div>';
if (setting('chat_enabled', '1') !== '1') {
    echo '<div class="wa-body"><div class="wa-bubble her">O bate-papo está pausado agora, amor. Volte em breve.</div></div></main>'; foot(); exit;
}

// Nº 299 (dono, 27/12): NENHUMA mensagem pode sumir + barra completa do
// WhatsApp (emoji, foto e enviar). Correções do defeito da 1ª mensagem:
// (a) POST com CSRF vencido/rotacionado NÃO é mais descartado em
// silêncio — a mensagem digitada fica salva como rascunho na sessão e
// volta preenchida na caixa, com aviso, pra pessoa só tocar em enviar
// de novo (antes ela caía fora e a tela recarregava sem a mensagem);
// (b) foto sozinha (sem texto) também é mensagem válida e é aceita;
// (c) o envio no navegador não espera mais timer nenhum (ver script no
// fim da página): a bolha da própria pessoa aparece na hora e o
// formulário vai direto pro servidor, sem janela pra mensagem se perder.
$chatPhotoFile = null;
foreach (['photo_attach', 'photo_cam'] as $pk) {
    if (isset($_FILES[$pk]) && (int)($_FILES[$pk]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) { $chatPhotoFile = $_FILES[$pk]; break; }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    $draftMsg = trim((string)($_POST['msg'] ?? ''));
    if ($draftMsg !== '') $_SESSION['chat_draft'] = mb_substr($draftMsg, 0, 1000);
    if ($chatPhotoFile) $_SESSION['chat_draft_note'] = 'foto';
    header('Location: ' . site_url('chat.php')); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && (trim((string)($_POST['msg'] ?? '')) !== '' || $chatPhotoFile)) {
    $raw = trim((string)$_POST['msg']);
    $msg = mb_substr($raw, 0, 1000);
    $now = time();

    // --- Nº 299: FOTO enviada pela barra (clipe ou câmera) ---
    // A foto é mensagem da pessoa como outra qualquer: entra no
    // histórico, na ordem, e persiste (nº 295). Vale em qualquer ponto
    // da conversa, inclusive no meio do cadastro (foto nunca é lida
    // como número de telefone nem como senha).
    if ($chatPhotoFile) {
        if ($msg !== '') chat_store($user, 'user', $msg, $now);
        [$savedPhoto, $photoErr] = save_uploaded_image($chatPhotoFile, __DIR__ . '/uploads/chat' . bin2hex(random_bytes(8)), 1280, 1280);
        if ($savedPhoto) {
            chat_store($user, 'uphoto', $savedPhoto, $now + 1);
            chat_store($user, 'debora', chat_pick_fresh($user, ['Recebi sua foto, amor… adorei. Me conta mais de você, fica aqui comigo mais um pouquinho.', 'Chegou sua foto, amor… adorei ver você. Fica mais um pouquinho comigo e me conta de você.', 'Vi sua foto, amor… que delícia. Me fala mais de você, quero te conhecer melhor.', 'Sua foto chegou, amor… gostei, viu? Agora me conta uma coisa sua.']), $now + 2);
        } else {
            chat_store($user, 'debora', 'Amor, sua foto não chegou direitinho aqui pra mim' . ($photoErr !== '' ? ' (' . $photoErr . ')' : '') . ' Tenta mandar de novo pra eu ver, tá?', $now + 1);
        }
        header('Location: ' . site_url('chat.php')); exit;
    }

    // --- Nº 298: esperando o Sim da prévia — 'Sim' DIGITADO tem o mesmo
    // efeito do botãozinho: começa o cadastro na conversa. Qualquer
    // outra mensagem encerra a espera e a conversa segue normal abaixo.
    if (!$user && $step === 'await_sim') {
        if (chat_is_acceptance($msg)) {
            chat_store(null, 'user', $msg, $now);
            chat_start_signup_after_sim(null, $now + 1);
            header('Location: ' . site_url('chat.php')); exit;
        }
        unset($_SESSION['chat_step']); $step = '';
    }

    // --- Fluxo de cadastro na conversa (visitante, na hora de pagar) ---
    if (!$user && $step === 'ask_phone') {
        if (preg_match('/(cancel|desist|deixa pra lá|deixa pra la|não quero|nao quero)/iu', $msg)) {
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            chat_store(null, 'user', $msg, $now);
            chat_store(null, 'debora', 'Sem problema, amor… a gente continua conversando por aqui, sem pressa. Me conta mais de você.', $now + 1);
            header('Location: ' . site_url('chat.php')); exit;
        }
        $phone = preg_replace('/\D/', '', $msg);
        // Nº 284: se a pessoa NÃO mandou número nenhum (mandou conversa:
        // 'oi', pergunta etc.), a conversa NÃO fica presa pedindo o
        // WhatsApp — sai da etapa de cadastro e a Débora RESPONDE a
        // conversa normalmente. Era isso que parecia 'a IA não responde':
        // toda mensagem caía no pedido de número, igual pra tudo.
        if (strlen($phone) === 0) {
            // Nº 341: no meio do cadastro, texto que nem decifrando dá pra
            // entender NÃO derruba a etapa nem vira conversa solta: ela
            // pede pra repetir com carinho e continua pedindo o número.
            if (debora_is_gibberish($msg)) {
                chat_store(null, 'user', $msg, $now);
                chat_store(null, 'debora', chat_unrepeat_today(null, debora_ask_repeat() . ' Pra gente continuar seu cadastro, me manda seu número de celular com DDD, tá?'), $now + 1);
                header('Location: ' . site_url('chat.php')); exit;
            }
            // Nº 294: pergunta no meio do cadastro (ex.: ela pediu número
            // e senha e a pessoa devolveu 'Que senha?') é RESPONDIDA na
            // hora, com a explicação daquilo — e a etapa de cadastro NÃO
            // se perde: depois de explicar, ela volta a pedir o número.
            $faq0 = debora_faq_reply($msg, 'ask_phone');
            if ($faq0 !== null) {
                chat_store(null, 'user', $msg, $now);
                if ($faq0 === 'OFFER_SUB') $faq0 = 'É ' . chat_price_txt() . ' por ' . chat_days_txt() . ' comigo, amor — vendo tudo de pertinho, todo dia.';
                chat_store(null, 'debora', chat_unrepeat_today(null, $faq0 . ' Agora me manda seu número de celular com DDD pra eu preparar sua conta, tá?'), $now + 1);
                header('Location: ' . site_url('chat.php')); exit;
            }
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            chat_store(null, 'user', $msg, $now);
            // Nº 316: aceite/interesse já nesta primeira etapa também é
            // primeira oportunidade — manda a prévia do admin na hora
            // (uma vez por conversa) em vez de responder só nas palavras.
            if ((chat_is_acceptance($msg) || chat_buy_intent($msg)) && chat_send_preview(null, $now + 1)) {
                header('Location: ' . site_url('chat.php')); exit;
            }
            $turn0 = chat_user_msg_count(null);
            try { $r = debora_reply($msg, $turn0, '', $user); } catch (Throwable $ex) { $r = 'Oi meu amor, me conta mais de você… adoro conversar com você assim.'; }
            if ($r === 'TEASE_WORDS') {
                // Nº 293: pediu pra ver = momento da prévia do admin (se
                // definida e ainda não enviada nesta conversa); sem
                // prévia, segue a provocação só nas palavras (nº 291).
                if (!chat_send_preview(null, $now + 1)) chat_store(null, 'debora', chat_tease_words($turn0, null), $now + 1);
            } elseif ($r === 'OFFER_SUB' || $r === 'OFFER_EXCLUSIVE') {
                chat_push_sub(null, $now + 1);
            } else {
                chat_store(null, 'debora', $r, $now + 1);
            }
            header('Location: ' . site_url('chat.php')); exit;
        }
        chat_store(null, 'user', $msg, $now);
        if (strlen($phone) < 10 || strlen($phone) > 13) {
            chat_store(null, 'debora', 'Amor, me manda seu número de celular com DDD, só os números assim: 85 99999-9999. É nele que seu acesso fica guardado.', $now + 1);
        } else {
            $_SESSION['chat_phone'] = $phone;
            $_SESSION['chat_step'] = 'ask_password';
            // Nº 298: fala definida pelo dono pra pedir a senha.
            chat_store(null, 'debora', 'Agora cria uma senha. Assim você fica seguro e essas fotos não vazam pra ninguém. Cria uma senha nova, só pra entrar aqui no meu site, com pelo menos 6 caracteres, tá?', $now + 1);
        }
        header('Location: ' . site_url('chat.php')); exit;
    }
    if (!$user && $step === 'ask_password') {
        // Nº 294: PERGUNTA nesta etapa não é senha — 'Que senha?', 'qual
        // senha?', 'como assim?', 'é seguro?' etc. são respondidos com a
        // explicação, a etapa continua em ask_password e nada é criado
        // com a pergunta como se fosse a senha da pessoa.
        $lowRaw = mb_strtolower(trim($raw));
        $isQuestion = str_contains($lowRaw, '?')
            || (bool)preg_match('/^(que|qual|quais|como|por ?que|pra que|para que|o que|explica|me explica|não entendi|nao entendi|como assim)\b/iu', $lowRaw)
            || debora_faq_reply($raw, 'ask_password') !== null;
        if ($isQuestion && !preg_match('/(cancel|desist)/iu', $raw)) {
            chat_store(null, 'user', $msg, $now);
            $faqP = debora_faq_reply($raw, 'ask_password') ?? debora_faq_reply('senha', 'ask_password');
            if ($faqP === 'OFFER_SUB') $faqP = 'É ' . chat_price_txt() . ' por ' . chat_days_txt() . ' comigo, amor. E a senha é você quem cria, só pra entrar aqui.';
            chat_store(null, 'debora', chat_unrepeat_today(null, (string)$faqP), $now + 1);
            header('Location: ' . site_url('chat.php')); exit;
        }
        // A senha NUNCA entra no histórico: grava só a máscara.
        chat_store(null, 'user', '•••••••• (senha criada)', $now);
        if (preg_match('/(cancel|desist|deixa pra lá|deixa pra la)/iu', $raw)) {
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            chat_store(null, 'debora', 'Tá bem, amor, cancelei por aqui. A gente continua conversando por aqui, sem pressa.', $now + 1);
            header('Location: ' . site_url('chat.php')); exit;
        }
        [$newUser, $errCode] = create_account_from_chat((string)($_SESSION['chat_phone'] ?? ''), $raw);
        if ($newUser) {
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            // Nº 309 (dono, 27/12) — detalha o nº 298 neste ponto: o
            // cadastro JÁ FOI CRIADO neste momento (número + senha criaram
            // a conta em create_account_from_chat, com login na hora).
            // ANTES de mandar o botão, ela AVISA como a pessoa entra nas
            // próximas vezes ('sempre que você for entrar nesse site, você
            // coloca o seu WhatsApp e essa senha'). Depois vai o botão
            // 'Entrar na minha conta': clicar entra JÁ LOGADO na conta
            // recém-criada (cai no perfil já autenticado, sem digitar o
            // login de novo) — o botão carrega a sessão com segurança pelo
            // link de uso único de entrar-conversa.php (token só como hash
            // no banco, ver chat_login_link_for() em lib.php), que leva ao
            // destino da compra (assinar.php ou a página do item do
            // Exclusivo), onde a pessoa assina — pagamento na página, NÃO
            // na conversa (nº 298 mantido neste ponto).
            chat_store($newUser, 'debora', 'Pronto, amor! Seu cadastro foi concluído e sua conta já está criada. Sempre que você for entrar nesse site, você coloca o seu WhatsApp e essa senha, tá? É assim que você entra na sua conta. Toca no botão aqui embaixo que você já entra direto nela, logado, pra acessar meu conteúdo e assinar por lá — é rapidinho.', $now + 1);
            $buyPath = (($buy['type'] ?? 'sub') === 'exclusive' && !empty($buy['id'])) ? 'exclusivo.php?id=' . (int)$buy['id'] : 'assinar.php';
            chat_store($newUser, 'pay', 'Entrar na minha conta|' . chat_login_link_for((int)$newUser['id'], $buyPath), $now + 2);
        } elseif ($errCode === 'ja_tem_conta') {
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            chat_store(null, 'debora', 'Amor, esse número já tem conta aqui comigo. Entra com a senha que você já criou na página de entrar e depois toca em pagar — seu acesso libera na mesma conta. Se não lembrar a senha, me manda outro número ou fala comigo que a gente resolve.', $now + 1);
            chat_store(null, 'pay', 'Entrar na minha conta|' . site_url('entrar.php'), $now + 2);
        } elseif ($errCode === 'senha_curta') {
            chat_store(null, 'debora', 'Essa ficou curtinha, amor. Cria uma senha nova com pelo menos 6 caracteres, só pra entrar aqui no meu site, e me manda de novo.', $now + 1);
        } else {
            $_SESSION['chat_step'] = 'ask_phone';
            chat_store(null, 'debora', 'Acho que seu número veio incompleto, amor. Me manda seu número de celular com DDD de novo, por favor.', $now + 1);
        }
        header('Location: ' . site_url('chat.php')); exit;
    }

    // --- Conversa normal — nº 283: só quem NÃO assinou (assinante nem
    // chega aqui, bloqueado no topo); nº 278: vender (30 dias e Exclusivo) ---
    // Nº 308: ACEITE AVANÇA, nunca repete a pergunta — se a última fala dela
    // foi oferta/'quer ver?' (ou a prévia já foi enviada) e a pessoa aceita
    // ('sim', 'quero', 'mostra'…), o fluxo vai pra PRÓXIMA etapa do nº 298:
    // sem prévia ainda -> manda a prévia; com prévia -> começa o cadastro.
    if (chat_is_acceptance($msg) && (chat_preview_already_sent($user) || chat_last_was_offer($user))) {
        chat_store($user, 'user', $msg, $now);
        if (chat_preview_already_sent($user)) {
            chat_start_signup_after_sim($user, $now + 1);
        } elseif (!chat_send_preview($user, $now + 1)) {
            // Sem prévia definida no admin: avança direto pro cadastro (nº 298).
            chat_start_signup_after_sim($user, $now + 1);
        }
        header('Location: ' . site_url('chat.php')); exit;
    }
    // Nº 316 (dono, 27/12): PRIMEIRA OPORTUNIDADE de verdade — aceite
    // claro ('sim', 'quero', 'mostra', 'manda'…) com a prévia ainda não
    // enviada MANDA A PRÉVIA na hora, mesmo que a última fala dela não
    // tenha sido uma oferta formal. Antes esse aceite só avançava se a
    // fala anterior contivesse 'quer ver' etc.; senão a conversa seguia
    // e a foto só aparecia no turno 5+ (ou nunca).
    if (chat_is_acceptance($msg) && chat_preview_available($user)) {
        chat_store($user, 'user', $msg, $now);
        chat_send_preview($user, $now + 1);
        header('Location: ' . site_url('chat.php')); exit;
    }
    chat_store($user, 'user', $msg, $now);
    $intent = chat_buy_intent($msg);
    // Nº 316: intenção de compra/ver tudo é a primeira oportunidade por
    // excelência — ANTES de ir direto pro cadastro, ela MANDA A PRÉVIA
    // do admin (se definida e ainda não enviada) e espera o Sim do
    // fluxo do nº 298, que é quem começa o cadastro. Antes, 'quero
    // assinar'/'quero ver tudo' pulava a prévia inteira.
    if ($intent && chat_preview_available($user)) {
        $_SESSION['chat_buy'] = $intent;
        chat_send_preview($user, $now + 1);
        header('Location: ' . site_url('chat.php')); exit;
    }
    if ($intent && !$user) {
        $_SESSION['chat_buy'] = $intent;
        $_SESSION['chat_step'] = 'ask_phone';
        // Nº 317: caminho direto pro cadastro (sem passar pelo Sim da
        // Prévia 1) também é fechamento — a Prévia 2 entra logo antes
        // do pedido de WhatsApp + senha, se definida e ainda não enviada.
        $off317 = chat_send_preview2(null, $now + 1) ? 2 : 0;
        // Nº 298: mesma fala do cadastro que segue o botão 'Sim'.
        chat_store(null, 'debora', 'Pra você ver minhas fotos, preciso que você faça um cadastro. Me manda teu WhatsApp.', $now + 1 + $off317);
    } elseif ($intent && $user) {
        // Nº 289: quem já tem conta também finaliza direto — o Pix deste
        // pedido é gerado na hora, aqui na conversa, sem pedir mais nada.
        chat_store($user, 'debora', 'Que delícia, amor… sua conta já está pronta e seu Pix já está gerado. Toca no botão aqui embaixo pra pagar:', $now + 1);
        chat_store($user, 'pay', chat_buy_label($intent) . '|' . chat_pix_link($user, $intent), $now + 2);
    } else {
        // Nº 284: a resposta NUNCA pode sumir — se algo falhar na geração,
        // entra uma resposta de reserva e a conversa continua respondendo.
        // Nº 291: $turn guia a oferta gradual (conta inclui esta mensagem).
        $turn = chat_user_msg_count($user);
        try { $reply = debora_reply($msg, $turn, $step, $user); } catch (Throwable $ex) { $reply = 'Oi meu amor, me conta mais de você… adoro conversar com você assim.'; }
        if (!is_string($reply) || trim($reply) === '') $reply = 'Hmm… gostei, amor. Me conta mais de você.';
        if ($reply === 'TEASE_WORDS') {
            // Nº 291: pediu pra ver — ela provoca e descreve nas palavras
            // ('quer ver?'), sem teaser, cadeado ou foto borrada.
            // Nº 293: se o dono definiu a PRÉVIA DO CHAT no admin, este é
            // o momento certo: ela MANDA a prévia (foto de gostinho dele)
            // e pergunta 'E aí, quer ver mais um pouquinho, amor?'.
            if (!chat_send_preview($user, $now + 1)) chat_store($user, 'debora', chat_tease_words($turn, $user), $now + 1);
        } elseif ($reply === 'OFFER_SUB') {
            // Ele perguntou o preço: resposta direta nas palavras + botão
            // de pagar, sem mídia travada.
            chat_store($user, 'debora', 'É ' . chat_price_txt() . ' por ' . chat_days_txt() . ' comigo, amor — vendo tudo de pertinho, todo dia. Se quiser, me diz "quero" que eu te levo pra finalizar aqui mesmo e você paga no Pix.', $now + 1);
            chat_store($user, 'pay', chat_buy_label(['type' => 'sub']) . '|' . chat_buy_link(['type' => 'sub']), $now + 2);
        } elseif ($reply === 'OFFER_EXCLUSIVE') {
            chat_push_exclusive($user, $now + 1);
        } else {
            // Nº 308: rede final anti-repetição — se mesmo assim a fala já
            // foi dita nesta conversa, troca por uma variante fresca do banco.
            if (in_array($reply, chat_used_debora_bodies($user), true)) {
                $reply = chat_pick_fresh($user, [
                    'Hmm, gostei disso, amor… me conta mais, quero saber tudo de você.',
                    'Você fala assim e me deixa toda curiosa… continua, amor.',
                    'Adoro esse papo com você… me fala mais de você, sem pressa.',
                    'Tá tão gostoso conversar com você, amor… me conta outra coisa sua.',
                    'Você me prende de um jeito… fica aqui comigo e me conta mais.',
                    'Quero te conhecer melhor, amor… me fala de você, do seu dia, de tudo.',
                ]);
            }
            chat_store($user, 'debora', $reply, $now + 1);
            // Nº 291: NADA de oferta automática a cada poucas mensagens —
            // ela só entra aos poucos nas próprias respostas dela (acima),
            // conforme a conversa esquenta.
            // Nº 293/316: PRIMEIRA oportunidade também é a conversa
            // esquentando — se a fala dela acabou de provocar com
            // 'quer ver?' (banco dos turnos 3-4) ou o papo já passou do
            // comecinho (turn >= 3), ela MANDA a prévia do admin logo em
            // seguida, uma única vez por conversa. Antes o corte era
            // turn >= 5 e a provocação dos turnos 3-4 ficava só nas
            // palavras, adiando/perdendo o momento do interesse.
            $rl = mb_strtolower($reply);
            if ($turn >= 3 || str_contains($rl, 'quer ver') || str_contains($rl, 'te mostrar')) chat_send_preview($user, $now + 2);
        }
    }
    header('Location: ' . site_url('chat.php')); exit;
}

// Nº 339 (dono, 27/12) — CONTINUIDADE AO VOLTAR (reforça o nº 295): se a
// pessoa some por um tempo (30 min ou mais desde a última mensagem) e
// volta, a Débora RETOMA de onde a conversa parou com UMA fala de
// retomada que puxa pro passo pendente — NUNCA reinicia o roteiro com
// saudação genérica de primeira vez. Passo pendente manda na fala:
// pedindo WhatsApp -> cobra o WhatsApp; pedindo senha -> cobra a senha;
// prévia enviada esperando o Sim -> recoloca a pergunta do Sim; sem
// passo de cadastro, retoma o papo/oferta de onde parou. Como a fala de
// retomada vira a última mensagem, reabrir a página em seguida NÃO
// repete a retomada (o intervalo volta a contar dela).
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['sim'])) {
    try {
        if ($user) { $stR = db()->prepare("SELECT sender, created_at FROM chat_messages WHERE user_id=? ORDER BY id DESC LIMIT 1"); $stR->execute([$user['id']]); }
        else { $stR = db()->prepare("SELECT sender, created_at FROM chat_messages WHERE user_id=0 AND guest_key=? ORDER BY id DESC LIMIT 1"); $stR->execute([chat_guest_key()]); }
        $lastR = $stR->fetch(PDO::FETCH_ASSOC);
        if ($lastR && (time() - (int)$lastR['created_at']) >= 1800) {
            $saud = debora_period_word();
            if (!$user && $step === 'ask_phone') {
                $resume = $saud . ', amor… você voltou! A gente parou no seu cadastro: eu tinha te pedido seu WhatsApp. Me manda ele com DDD que a gente continua de onde parou, tá?';
            } elseif (!$user && $step === 'ask_password') {
                $resume = $saud . ', amor… você voltou! A gente parou na sua senha: é só você criar uma senha nova, só pra entrar aqui, e me mandar que seu cadastro fica pronto. Continua de onde a gente parou, vai.';
            } elseif ($step === 'await_sim' || chat_preview_already_sent($user)) {
                $resume = $saud . ', amor… você voltou! A gente parou quando eu te mostrei um gostinho e te perguntei se você queria ver mais. Quer continuar de onde a gente parou? Me diz "sim" que eu te levo pra finalizar, sem começar nada de novo.';
            } elseif (chat_last_was_offer($user)) {
                $resume = $saud . ', amor… você voltou! A gente parou bem na minha perguntinha pra você — me responde ela que a gente continua nosso papo de onde parou, tá?';
            } else {
                $resume = chat_pick_fresh($user, [
                    $saud . ', amor… você voltou! A gente tava no meio do nosso papo — continua me contando de onde a gente parou, que eu quero saber.',
                    $saud . ', amor… que bom que você voltou. Fica comigo e continua nosso papo de onde a gente parou, tá?',
                    $saud . ', amor… você sumiu e eu fiquei aqui te esperando. Continua de onde a gente parou, me conta mais de você.',
                    $saud . ', amor… voltou pra mim! A gente parou no meio do nosso papo gostoso — continua, vai, quero te ouvir.',
                ]);
            }
            chat_store($user, 'debora', chat_unrepeat_today($user, $resume), time());
        }
    } catch (Throwable $ex) {}
}

// Nº 295: TODAS as mensagens da conversa entram na tela, desde a
// primeira — sair e voltar mostra o histórico inteiro, na ordem, e a
// conversa continua de onde parou. Nenhuma fronteira de abertura.
// Nº 295: conversa que ainda não tem NENHUMA mensagem ganha a abertura
// dela GRAVADA no histórico (não é fala solta da tela): assim a abertura
// também faz parte da conversa salva e nunca se repete numa volta.
if ($user) {
    $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=?");
    $st->execute([$user['id']]);
} else {
    $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=?");
    $st->execute([chat_guest_key()]);
}
if ((int)$st->fetchColumn() === 0) {
    if ($step === 'ask_phone' && !$user) {
        chat_store(null, 'debora', 'Oi, amor… eu sou a Débora. Pra finalizar, me manda seu número de celular aqui na conversa.', time());
    } else {
        // Nº 291 mantido: a PRIMEIRA mensagem dela é só 'Oi meu amor'.
        chat_store($user, 'debora', 'Oi meu amor', time());
    }
}
if ($user) {
    // Nº 284: ordem SÓ pelo id (ordem real de entrada) — mensagem nova
    // entra sempre EMBAIXO, na ordem da conversa.
    $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=? ORDER BY id ASC");
    $st->execute([$user['id']]);
} else {
    $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=0 AND guest_key=? ORDER BY id ASC");
    $st->execute([chat_guest_key()]);
}
$msgs = $st->fetchAll(PDO::FETCH_ASSOC);
// Nº 284: 'digitando...' — ao abrir, as bolinhas aparecem e só depois
// chega a fala dela: na abertura (sem mensagens) e antes de cada resposta
// nova (falas dela depois da última mensagem da pessoa, marcadas com a
// classe wa-fresh e reveladas pelo script no fim da página).
$showTyping = !empty($_SESSION['chat_show_typing']);
unset($_SESSION['chat_show_typing']);
$lastUserPos = -1;
foreach ($msgs as $mi => $mm0) { if (($mm0['sender'] ?? '') === 'user') $lastUserPos = $mi; }
$typingHtml = '<div class="wa-bubble her wa-typing" id="waTyping" aria-label="digitando"><span></span><span></span><span></span></div>';
echo '<div class="wa-body" id="waBody">';
// Nº 339: o selo do dia é o dia REAL da última mensagem no fuso do
// site (HOJE / ONTEM / data) — conversa retomada de outro dia não
// finge que tudo foi hoje.
$dayLabel = 'HOJE';
if ($msgs) {
    $lastTs = (int)$msgs[count($msgs) - 1]['created_at'];
    $dLast = debora_at($lastTs)->format('Y-m-d');
    if ($dLast !== debora_at(time())->format('Y-m-d')) {
        $dayLabel = ($dLast === debora_at(time() - 86400)->format('Y-m-d')) ? 'ONTEM' : debora_at($lastTs)->format('d/m/Y');
    }
}
echo '<div class="wa-day">' . $dayLabel . '</div>';
echo '<div class="wa-crypt"><svg viewBox="0 0 24 24" width="13" height="13" fill="#54656f" aria-hidden="true"><path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5zm-3 8V7a3 3 0 1 1 6 0v3H9z"/></svg><span>As mensagens são protegidas com a criptografia de ponta a ponta. Somente as pessoas nesta conversa podem ler, ouvir ou compartilhar essas mensagens.</span></div>';
if (!$msgs) {
    // Segurança: se por algum motivo o histórico vier vazio, mostra o
    // 'digitando...' (a abertura gravada acima aparece na próxima abertura).
    echo $typingHtml;
}
foreach ($msgs as $mi => $mm) {
    $fresh = ($showTyping && $mi > $lastUserPos && $mm['sender'] !== 'user') ? ' wa-fresh' : '';
    if ($fresh !== '' && $mi === $lastUserPos + 1) echo $typingHtml;
    $time = date('H:i', (int)$mm['created_at']);
    if ($mm['sender'] === 'user') echo '<div class="wa-bubble mine">' . e($mm['body']) . '<span class="wa-time">' . $time . ' <svg class="wa-tick" viewBox="0 0 18 11" width="16" height="11" fill="none" stroke="#53bdeb" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-label="Lida"><path d="M1 6.2 4.2 9.4 11 1.6"/><path d="M7.6 9.2l1 .9L17 1.6"/></svg></span></div>';
    elseif ($mm['sender'] === 'teaser') {
        // Nº 291: NADA de mídia travada no chat — teaser antigo (foto
        // borrada com cadeado, nº 282) NÃO é mais exibido na conversa.
        continue;
    }
    elseif ($mm['sender'] === 'preview' || $mm['sender'] === 'preview2') {
        // Nº 293: a PRÉVIA DO CHAT que o dono definiu no admin — foto de
        // gostinho ABERTA (sem borrão e sem cadeado; não é mídia paga).
        // Nº 317: 'preview' = Prévia 1 (primeira oportunidade); 'preview2'
        // = Prévia 2 (fechamento, antes do cadastro) — mesma bolha aberta.
        $pf = basename((string)$mm['body']);
        echo '<div class="wa-bubble her wa-preview' . $fresh . '" data-tlen="40"><img src="' . e(site_url('uploads/' . $pf)) . '" alt="Prévia da Débora" width="320" height="320" loading="lazy"><span class="wa-time">' . $time . '</span></div>';
    }
    elseif ($mm['sender'] === 'uphoto') {
        // Nº 299: FOTO que a própria pessoa mandou pela barra (clipe/
        // câmera) — bolha verde à direita, como no WhatsApp, e fica no
        // histórico pra sempre, na ordem (nº 295).
        $uf = basename((string)$mm['body']);
        echo '<div class="wa-bubble mine wa-uphoto"><img src="' . e(site_url('uploads/' . $uf)) . '" alt="Foto que você enviou" width="320" height="320" loading="lazy"><span class="wa-time wa-time-photo">' . $time . ' <svg class="wa-tick" viewBox="0 0 18 11" width="16" height="11" fill="none" stroke="#53bdeb" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-label="Lida"><path d="M1 6.2 4.2 9.4 11 1.6"/><path d="M7.6 9.2l1 .9L17 1.6"/></svg></span></div>';
    }
    elseif ($mm['sender'] === 'pay') {
        $parts = explode('|', (string)$mm['body'], 2);
        $plabel = $parts[0]; $plink = $parts[1] ?? site_url('assinar.php');
        // Nº 305: botão de compra da conversa (assinar/exclusivo/LivePix) conta clique no admin.
        $isBuyLink = str_contains($plink, 'assinar.php') || str_contains($plink, 'exclusivo.php') || str_contains($plink, 'livepix') || str_contains($plink, 'entrar-conversa.php');
        echo '<div class="wa-bubble her wa-teaser' . $fresh . '" data-tlen="30"><a' . ($isBuyLink ? ' data-buy="1"' : '') . ' href="' . e($plink) . '">' . e($plabel) . '</a><span class="wa-time">' . $time . '</span></div>';
    }
    elseif ($mm['sender'] === 'quick') {
        // Nº 298: BOTÃOZINHO de resposta rápida (hoje: o 'Sim' que segue
        // a prévia) — corpo no formato 'rótulo|link', pílula verde
        // tocável alinhada à esquerda, no estilo resposta do WhatsApp.
        $parts = explode('|', (string)$mm['body'], 2);
        $qlabel = $parts[0]; $qlink = $parts[1] ?? site_url('chat.php');
        echo '<div class="wa-quick' . $fresh . '" data-tlen="8"><a href="' . e($qlink) . '">' . e($qlabel) . '</a></div>';
    }
    else echo '<div class="wa-bubble her' . $fresh . '" data-tlen="' . mb_strlen((string)$mm['body']) . '">' . e($mm['body']) . '<span class="wa-time">' . $time . '</span></div>';
}
echo '</div>';
// Nº 302 (dono, 27/12): NENHUMA faixa de site dentro da conversa — a
// faixa amarela de assinatura e os avisos de etapa denunciavam que é
// uma página, não o WhatsApp. A oferta e as instruções de cadastro
// vivem SÓ nas bolhas dela e nos botões da própria conversa (pay/quick),
// como numa conversa real. Nada de banner entre as mensagens e a barra.
$ph = ($step === 'ask_password' && !$user) ? 'Crie sua senha nova do site' : 'Mensagem';
$icoSmile = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#8696a0" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8.5 14.5c1 1.2 2.2 1.8 3.5 1.8s2.5-.6 3.5-1.8"/><circle cx="9" cy="9.8" r=".6" fill="#8696a0"/><circle cx="15" cy="9.8" r=".6" fill="#8696a0"/></svg>';
$icoClip = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#8696a0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12.2l-8.6 8.1a5.2 5.2 0 0 1-7.3-7.4l8.3-7.8a3.5 3.5 0 0 1 4.9 4.9l-8.2 7.7a1.8 1.8 0 0 1-2.5-2.6l7.5-7"/></svg>';
$icoCam = '<svg viewBox="0 0 24 24" width="23" height="23" fill="#8696a0" aria-hidden="true"><path d="M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4zM9 3L7.2 5.2H4.5A2.5 2.5 0 0 0 2 7.7v10.6A2.5 2.5 0 0 0 4.5 20.8h15a2.5 2.5 0 0 0 2.5-2.5V7.7a2.5 2.5 0 0 0-2.5-2.5h-2.7L15 3H9zm3 14.7a5.7 5.7 0 1 1 0-11.4 5.7 5.7 0 0 1 0 11.4z"/></svg>';
$icoSendWa = '<svg viewBox="0 0 24 24" width="22" height="22" fill="#fff" aria-hidden="true"><path d="M3.4 20.4l17.8-7.5c.8-.35.8-1.45 0-1.8L3.4 3.6c-.66-.29-1.39.2-1.39.91L2 9.12c0 .5.37.93.87.99L17 12 2.87 13.88c-.5.07-.87.5-.87 1l.01 4.61c0 .72.73 1.2 1.39.91z"/></svg>';
// Nº 299: rascunho devolvido (POST que caiu no CSRF) — a mensagem da
// pessoa NÃO some: volta escrita na caixa, pronta pra enviar de novo.
$chatDraft = (string)($_SESSION['chat_draft'] ?? '');
$chatDraftNote = (string)($_SESSION['chat_draft_note'] ?? '');
unset($_SESSION['chat_draft'], $_SESSION['chat_draft_note']);
$isPwStep = ($step === 'ask_password' && !$user);
if ($chatDraft !== '' || $chatDraftNote !== '') {
    echo '<p class="wa-cta">' . ($isPwStep
        ? 'Amor, a página recarregou antes de concluir — por segurança sua senha não fica salva na tela: digita ela de novo aqui embaixo e toca no botão verde de enviar.'
        : 'Sua mensagem não se perdeu, amor: ela ficou salva aqui embaixo — é só tocar no botão verde de enviar de novo' . ($chatDraftNote !== '' ? '. (Sua foto precisa ser escolhida de novo, tá?)' : '')) . '</p>';
}
// Nº 299: BARRA COMPLETA igual à do WhatsApp — botão de emoji que abre
// o painel de emojis, campo 'Mensagem', clipe que anexa foto da
// galeria, câmera que tira/abre foto, e o botão verde redondo de
// enviar (aviãozinho). Clipe/câmera são envios de verdade (arquivo
// sobe, vira bolha de foto na conversa e fica no histórico).
echo '<div class="wa-emojis" id="waEmojis" hidden>'
   . '<button type="button">😀</button><button type="button">😍</button><button type="button">🥰</button><button type="button">😘</button><button type="button">😉</button><button type="button">😏</button><button type="button">🔥</button><button type="button">❤️</button>'
   . '<button type="button">💋</button><button type="button">🌹</button><button type="button">😈</button><button type="button">👀</button><button type="button">🙈</button><button type="button">💦</button><button type="button">🍑</button><button type="button">😜</button>'
   . '<button type="button">🤤</button><button type="button">💕</button><button type="button">💖</button><button type="button">👍</button><button type="button">🙏</button><button type="button">😂</button><button type="button">🥵</button><button type="button">💞</button>'
   . '</div>';
echo '<form method="post" class="wa-form" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="file" name="photo_attach" id="waAttach" accept="image/*" hidden>'
   . '<input type="file" name="photo_cam" id="waCam" accept="image/*" capture="environment" hidden>'
   . '<span class="wa-inputwrap"><button type="button" class="wa-inbtn" id="waEmojiBtn" aria-label="Emoji">' . $icoSmile . '</button>'
   . '<input type="' . ($isPwStep ? 'password' : 'text') . '" name="msg" id="waMsg" maxlength="1000" placeholder="' . e($ph) . '"' . ($isPwStep || $chatDraft === '' ? '' : ' value="' . e($chatDraft) . '"') . ' autocomplete="off" aria-label="Mensagem">'
   . ($isPwStep ? '' : '<button type="button" class="wa-inbtn" id="waClipBtn" aria-label="Anexar foto">' . $icoClip . '</button><button type="button" class="wa-inbtn" id="waCamBtn" aria-label="Câmera">' . $icoCam . '</button>')
   . '</span>'
   . '<button type="button" class="wa-send wa-mic" id="waMic" aria-label="Mensagem de voz"><svg viewBox="0 0 24 24" width="24" height="24" fill="#fff" aria-hidden="true"><path d="M12 15a3 3 0 0 0 3-3V6a3 3 0 1 0-6 0v6a3 3 0 0 0 3 3zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-2.08A7 7 0 0 0 19 12h-2z"/></svg></button>'
   . '<button class="wa-send" id="waSend" aria-label="Enviar" hidden>' . $icoSendWa . '</button></form>';
// Nº 284: script da conversa — rola sozinho pra última mensagem (embaixo),
// mostra o 'digitando...' e só depois revela a fala nova dela, e ao enviar
// mostra o 'digitando...' na hora antes de mandar o formulário.
// Nº 290 (dono, 26/12): sons da conversa no estilo WhatsApp — som curto de
// mensagem ENVIADA ao tocar em enviar e som curto de mensagem RECEBIDA
// junto com o fim do 'digitando...', quando a fala dela é revelada. Sons
// sintetizados na hora com WebAudio (nenhum arquivo externo), só dentro
// desta conversa. Regra dos navegadores de celular respeitada: o contexto
// de áudio só é criado/retomado depois de uma interação da pessoa com a
// página (toque/clique/tecla); sem interação, nada toca e nada trava — se
// o navegador segurar o som da resposta, ele toca no primeiro toque
// seguinte na conversa.
echo '<script>(function(){'
   . 'var AC=window.AudioContext||window.webkitAudioContext,actx=null,pendingRecv=false;'
   . 'function actxGet(){if(!AC)return null;if(!actx){try{actx=new AC();}catch(e){return null;}}if(actx.state==="suspended"){actx.resume();}return actx;}'
   . 'function tone(c,f0,f1,delay,dur,type,vol){var t=c.currentTime+delay,o=c.createOscillator(),g=c.createGain();o.type=type;o.frequency.setValueAtTime(f0,t);o.frequency.exponentialRampToValueAtTime(Math.max(f1,1),t+dur*0.7);g.gain.setValueAtTime(0.0001,t);g.gain.exponentialRampToValueAtTime(vol,t+0.015);g.gain.exponentialRampToValueAtTime(0.0001,t+dur);o.connect(g);g.connect(c.destination);o.start(t);o.stop(t+dur+0.05);}'
   . 'function sentTones(c){tone(c,620,1180,0,0.09,"sine",0.20);tone(c,1180,1500,0.055,0.07,"sine",0.10);}'
   . 'function recvTones(c){tone(c,987,987,0,0.09,"sine",0.18);tone(c,1318,1318,0.09,0.12,"sine",0.16);}'
   . 'function playSent(){pendingRecv=false;var c=actxGet();if(!c)return;if(c.state==="running"){sentTones(c);}else if(c.resume){c.resume().then(function(){if(c.state==="running")sentTones(c);}).catch(function(){});}}'
   . 'function playReceived(){var c=actxGet();if(!c)return;if(c.state==="running"){pendingRecv=false;recvTones(c);}else{pendingRecv=true;if(c.resume){c.resume().then(function(){if(pendingRecv&&c.state==="running"){pendingRecv=false;recvTones(c);}}).catch(function(){});}}}'
   . 'function unlock(){var c=actxGet();if(c&&pendingRecv){if(c.state==="running"){pendingRecv=false;recvTones(c);}else if(c.resume){c.resume().then(function(){if(pendingRecv&&c.state==="running"){pendingRecv=false;recvTones(c);}}).catch(function(){});}}}'
   . 'document.addEventListener("pointerdown",unlock);document.addEventListener("keydown",unlock);document.addEventListener("touchstart",unlock,{passive:true});'
   . 'var body=document.getElementById("waBody");'
   // Nº 303: rolagem SÓ dentro da área de mensagens — nada de
   // scrollIntoView/window.scrollTo (eram eles que faziam a página
   // inteira pular/deslocar). E a altura da casca (--wa-h) segue a área
   // VISÍVEL real (visualViewport): abrir o teclado encolhe só a área
   // de mensagens, sem empurrar nem deformar cabeçalho/barra.
   // Nº 306 (dono, 27/12): barra COLADA acima do teclado, igual ao
   // WhatsApp — complemento do nº 303/304. O defeito: a casca só seguia
   // a ALTURA do visualViewport; no iOS, ao abrir o teclado, a viewport
   // visual DESLOCA pra baixo (offsetTop > 0) e a casca fixa ficava no
   // topo do layout — a barra de mensagem aparecia no TOPO da tela,
   // longe do teclado. Correção: waH() agora publica também --wa-top
   // (= vv.offsetTop) e o CSS cola o topo da casca nesse deslocamento,
   // então a casca cobre EXATAMENTE a área visível: a barra (último
   // item do flex) fica logo ACIMA do teclado, subindo e descendo com
   // ele, e volta pro rodapé quando o teclado fecha (offsetTop e a
   // altura voltam ao normal). Recalcula em resize/scroll do
   // visualViewport (o scroll dispara durante a animação do teclado
   // no iOS), no foco/saída do campo (com repescagens de 80/250/450ms
   // pra pegar o fim da animação) e, ao focar, rola as mensagens pro
   // fim depois que o teclado assenta — sem window.scrollTo e sem a
   // página pular (rolagem só dentro de .wa-body, regra do nº 303).
   . 'function waH(){var vv=window.visualViewport,de=document.documentElement;if(!vv){de.style.setProperty("--wa-h",window.innerHeight+"px");de.style.setProperty("--wa-top","0px");return;}de.style.setProperty("--wa-h",vv.height+"px");de.style.setProperty("--wa-top",vv.offsetTop+"px");}'
   . 'var waTick=false;function waHS(){if(waTick)return;waTick=true;requestAnimationFrame(function(){waTick=false;waH();});}'
   . 'waH();if(window.visualViewport){window.visualViewport.addEventListener("resize",waHS);window.visualViewport.addEventListener("scroll",waHS);}window.addEventListener("resize",waHS);window.addEventListener("orientationchange",function(){setTimeout(waH,60);setTimeout(waH,350);});'
   . 'document.addEventListener("focusin",function(e){if(e.target&&e.target.id==="waMsg"){waH();setTimeout(waH,80);setTimeout(waH,250);setTimeout(function(){waH();down();},450);}});'
   . 'document.addEventListener("focusout",function(e){if(e.target&&e.target.id==="waMsg"){setTimeout(waH,80);setTimeout(waH,300);}});'
   . 'function down(){if(body){body.scrollTop=body.scrollHeight;}}'
   . 'var typing=document.getElementById("waTyping"),fresh=document.querySelectorAll(".wa-fresh"),wst=document.getElementById("waStatus");'
   // Nº 308: 'digitando...' DE VERDADE, uma fala por vez — antes de CADA
   // resposta dela aparecem as bolinhas e o status 'digitando...', com
   // pausa natural proporcional ao TAMANHO da fala (base 1,4s + ~45ms por
   // caractere, entre 1,6s e 7s; botão/prévia têm pausa própria menor).
   // Nada de revelar tudo de uma vez nem instantâneo.
   . 'if(typing&&fresh.length){for(var i=0;i<fresh.length;i++)fresh[i].style.display="none";down();'
   . '(function reveal(idx){if(idx>=fresh.length){typing.style.display="none";if(wst)wst.textContent="online";down();return;}'
   . 'var el=fresh[idx];if(el.parentNode)el.parentNode.insertBefore(typing,el);typing.style.display="";if(wst)wst.textContent="digitando...";down();'
   . 'var len=parseInt(el.getAttribute("data-tlen")||"0",10)||el.textContent.length;'
   . 'var wait=Math.max(1600,Math.min(7000,1400+len*45));'
   . 'setTimeout(function(){typing.style.display="none";el.style.display="";if(wst)wst.textContent="online";down();playReceived();reveal(idx+1);},wait);})(0);}'
   . 'else{if(typing)typing.style.display="none";down();}'
   . 'var form=document.querySelector(".wa-form");'
   // Nº 299: envio SEM timer — antes o formulário esperava 900ms num
   // setTimeout pra só então chamar form.submit(); se a aba fechava,
   // o navegador travava o timer ou a pessoa saía da página nessa
   // janela, a mensagem (a 1ª inclusive) nunca chegava ao servidor e
   // sumia da tela. Agora: a bolha da PRÓPRIA pessoa aparece na hora
   // (otimista, verde à direita com o texto digitado) e o envio nativo
   // segue direto, sem preventDefault e sem espera.
   . 'if(form&&body){var sent=false;form.addEventListener("submit",function(ev){'
   . 'var inp=document.getElementById("waMsg"),hasFile=false;'
   . 'var fa=document.getElementById("waAttach"),fc=document.getElementById("waCam");'
   . 'if((fa&&fa.files&&fa.files.length)||(fc&&fc.files&&fc.files.length))hasFile=true;'
   . 'if(sent){ev.preventDefault();return;}'
   . 'if(!hasFile&&(!inp||!inp.value.trim())){ev.preventDefault();return;}'
   . 'sent=true;playSent();'
   . 'if(inp&&inp.value.trim()&&inp.type!=="password"){var mine=document.createElement("div");mine.className="wa-bubble mine";mine.textContent=inp.value;var tm=document.createElement("span");tm.className="wa-time";tm.innerHTML="<svg viewBox=\\"0 0 24 24\\" width=\\"13\\" height=\\"13\\" fill=\\"none\\" stroke=\\"#667781\\" stroke-width=\\"2\\" aria-label=\\"Enviando\\"><circle cx=\\"12\\" cy=\\"12\\" r=\\"9\\"/><path d=\\"M12 7v5l3.5 2\\"/></svg>";mine.appendChild(tm);body.appendChild(mine);}'
   . 'var t=document.createElement("div");t.className="wa-bubble her wa-typing";t.innerHTML="<span></span><span></span><span></span>";body.appendChild(t);down();});}'
   // Nº 299: barra completa — painel de emojis (insere no campo),
   // clipe abre a galeria e câmera abre a câmera; escolheu a foto,
   // envia na hora, igual ao WhatsApp.
   . 'var eBtn=document.getElementById("waEmojiBtn"),ePan=document.getElementById("waEmojis"),msgInp=document.getElementById("waMsg");'
   . 'if(eBtn&&ePan){eBtn.addEventListener("click",function(){ePan.hidden=!ePan.hidden;if(msgInp)msgInp.focus();});'
   . 'var ebs=ePan.querySelectorAll("button");for(var ei=0;ei<ebs.length;ei++){ebs[ei].addEventListener("click",function(){if(!msgInp)return;var em=this.textContent,s=msgInp.selectionStart||msgInp.value.length;msgInp.value=msgInp.value.slice(0,s)+em+msgInp.value.slice(s);msgInp.focus();try{msgInp.setSelectionRange(s+em.length,s+em.length);}catch(e){}});}}'
   . 'var cBtn=document.getElementById("waClipBtn"),aInp=document.getElementById("waAttach"),camBtn=document.getElementById("waCamBtn"),camInp=document.getElementById("waCam");'
   . 'if(cBtn&&aInp)cBtn.addEventListener("click",function(){aInp.click();});'
   . 'if(camBtn&&camInp)camBtn.addEventListener("click",function(){camInp.click();});'
   . 'function fileGo(){if(form){if(form.requestSubmit)form.requestSubmit();else form.submit();}}'
   . 'if(aInp)aInp.addEventListener("change",function(){if(aInp.files&&aInp.files.length)fileGo();});'
   . 'if(camInp)camInp.addEventListener("change",function(){if(camInp.files&&camInp.files.length)fileGo();});'
   // Nº 302: microfone x enviar igual ao WhatsApp — campo vazio mostra
   // o microfone; digitou qualquer coisa, vira o aviãozinho de enviar.
   // Tocar no microfone dita por voz (reconhecimento do aparelho, se
   // houver) direto pro campo; sem suporte, só foca o campo.
   . 'var micB=document.getElementById("waMic"),sndB=document.getElementById("waSend");'
   . 'function micSync(){if(!micB||!sndB||!msgInp)return;var has=msgInp.value.trim().length>0||msgInp.type==="password";micB.hidden=has;sndB.hidden=!has;}'
   . 'if(msgInp){msgInp.addEventListener("input",micSync);micSync();}'
   . 'if(micB)micB.addEventListener("click",function(){var SR=window.SpeechRecognition||window.webkitSpeechRecognition;if(SR&&msgInp){try{var r=new SR();r.lang="pt-BR";r.interimResults=false;r.onresult=function(ev){if(ev.results&&ev.results[0]){msgInp.value=(msgInp.value?msgInp.value+" ":"")+ev.results[0][0].transcript;micSync();msgInp.focus();}};r.start();return;}catch(e){}}if(msgInp)msgInp.focus();});'
   // Rede de segurança da revelação: fala dela escondida pelo efeito
   // 'digitando...' sempre reaparece, mesmo se algo interromper o script.
   . 'setTimeout(function(){var fr=document.querySelectorAll(".wa-fresh");for(var fi=0;fi<fr.length;fi++)fr[fi].style.display="";var tp=document.getElementById("waTyping");if(tp)tp.style.display="none";var ws2=document.getElementById("waStatus");if(ws2)ws2.textContent="online";},60000);'
   . '})();</script>';
echo '</main>';
foot();
