<?php
// Conversa estilo WhatsApp com a Débora (IA da persona) — nº 258/274 + nº 277 + nº 278 + nº 283 + nº 290 (sons de enviar/receber no script do fim da página).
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
// Travas do nº 258 mantidas: só maiores de idade confirmados e nada
// envolvendo menor, em hipótese nenhuma (ver debora_reply()).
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
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$user = current_user();
$sub = has_active_sub($user);
// Nº 283: assinante NÃO tem chat — bloqueio no servidor (não é só esconder
// o botão): quem tem assinatura ativa e abre/manda mensagem no chat.php
// volta pro perfil, onde vê o conteúdo desbloqueado, sem conversa com a IA.
if ($sub) { header('Location: ' . site_url('')); exit; }
$avatar = setting('avatar_file');
start_session();

// Nº 289 (dono, 26/12): LIMPEZA — a conversa abre LIMPA, como o começo de
// verdade de uma conversa: tela vazia, sem a pilha de mensagens antigas.
// Abertura nova (GET que não é a continuação de um envio desta mesma
// conversa) marca a fronteira: só aparece o que vier DEPOIS dela — ela
// começa com o 'digitando...' (nº 284) e manda uma abertura curta. O
// histórico antigo NÃO é apagado do banco (continua guardado na conta);
// ele só não é reexibido na abertura. Etapa de cadastro esquecida de uma
// visita anterior também não prende a conversa nova.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && empty($_SESSION['chat_continue'])) {
    if ($user) {
        $st = db()->prepare("SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE user_id=?");
        $st->execute([$user['id']]);
    } else {
        $st = db()->prepare("SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE user_id=0 AND guest_key=?");
        $st->execute([chat_guest_key()]);
    }
    $_SESSION['chat_from_id'] = (int)$st->fetchColumn();
    unset($_SESSION['chat_step'], $_SESSION['chat_phone'], $_SESSION['chat_buy']);
    $_SESSION['chat_show_typing'] = 1;
}
unset($_SESSION['chat_continue']);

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
    $from = (int)($_SESSION['chat_from_id'] ?? 0);
    if ($user) {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=? AND sender='preview' AND id>?");
        $st->execute([$user['id'], $from]);
    } else {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='preview' AND id>?");
        $st->execute([chat_guest_key(), $from]);
    }
    return (int)$st->fetchColumn() > 0;
}
function chat_send_preview(?array $user, int $ts): bool {
    $f = basename(trim(setting('chat_preview_file', '')));
    if ($f === '' || $f === '.' || $f === '..') return false;
    if (!is_file(__DIR__ . '/uploads/' . $f)) return false;
    if (chat_preview_already_sent($user)) return false;
    chat_store($user, 'preview', $f, $ts);
    chat_store($user, 'debora', 'E aí, quer ver mais um pouquinho, amor?', $ts + 1);
    return true;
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
// Nº 291: quantas mensagens a pessoa mandou NESTA conversa (depois da
// fronteira da abertura limpa do nº 289) — é esse contador que guia a
// oferta gradual: conversa nova recomeça do estágio natural.
function chat_user_msg_count(?array $user): int {
    $from = (int)($_SESSION['chat_from_id'] ?? 0);
    if ($user) {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=? AND sender='user' AND id>?");
        $st->execute([$user['id'], $from]);
    } else {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='user' AND id>?");
        $st->execute([chat_guest_key(), $from]);
    }
    return (int)$st->fetchColumn();
}
function chat_price_txt(): string {
    $plan = avulso_plan();
    return $plan ? money((int)$plan['price_cents']) : 'R$ 29,90';
}
// Nº 291: provocação SÓ nas palavras — ela diz 'quer ver?' e descreve, sem
// nenhuma mídia travada/borrada no chat. Conforme esquenta ($turn alto),
// a descrição já emenda a oferta suave.
function chat_tease_words(int $turn): string {
    $a = [
        'Quer ver, amor? Imagina eu bem de pertinho, olhando pra você, do jeitinho que você tá pensando agora… é assim que eu fico quando tô à vontade.',
        'Eu te mostro com palavras por enquanto, tá? Pensa em mim chegando bem perto, falando baixinho no seu ouvido… quer que eu continue descrevendo?',
        'Hmm, você quer ver mesmo, né? O que eu guardo é bem mais do que aparece por fora… fica comigo aqui que eu vou te provocando aos pouquinhos.',
    ];
    $r = $a[array_rand($a)];
    if ($turn >= 5) $r .= ' E se quiser ver de verdade, me diz "quero" que eu te libero 30 dias comigo por ' . chat_price_txt() . '.';
    return $r;
}
// Nº 291 (dono, 26/12): oferta gradual SÓ nas palavras dela — sem teaser,
// sem cadeado e sem foto borrada dentro da conversa. Este empurrão só entra
// quando a conversa já esquentou (ver debora_reply/fluxo principal).
function chat_push_sub(?array $user, int $ts): void {
    chat_store($user, 'debora', 'Amor… a gente já conversou tanto que eu vou te contar: por ' . chat_price_txt() . ' são 30 dias comigo, vendo tudo de pertinho. Se quiser, me diz "quero" que eu te levo pra finalizar aqui mesmo.', $ts);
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
        chat_store($user, 'pay', 'Ver meu Exclusivo|' . site_url('') . '#exclusivo', $ts + 1);
    }
}
function debora_reply(string $msg, int $turn = 1): string {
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
    $pick = fn(array $a): string => $a[array_rand($a)];
    if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
        'Que bom que você veio falar comigo… me conta, como tá seu dia?',
        'Adorei você por aqui. Me fala de você… o que te trouxe até mim?',
        'Oi… tava aqui pensando em você. Me conta uma coisa sua?',
    ]);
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
    ]);
    if ($turn <= 4) return $pick([
        'Você tá me deixando com vontade de te mostrar mais, amor… quer ver? Eu descrevo pra você: é bem de pertinho, do jeitinho que você imagina…',
        'Se você soubesse o que eu fico pensando quando converso assim com você… quer que eu te conte?',
        'Hmm… tá esquentando esse papo, né? Tenho umas coisinhas guardadas que não mostro pra qualquer um… quer ver?',
        'Adoro quando você fala assim comigo… me dá vontade de te provocar mais. Quer ver o que eu guardo só pra quem tá bem pertinho de mim?',
    ]);
    return $pick([
        'Amor, nosso papo tá tão gostoso que eu vou te contar um segredo: quem tá comigo de verdade me vê sem pressa, de pertinho, por 30 dias… por ' . chat_price_txt() . '. Se você quiser, me diz "quero" que eu te levo pra finalizar aqui mesmo, rapidinho.',
        'Você me deixou toda animada, sabia? Quero você mais pertinho de mim… são 30 dias comigo por ' . chat_price_txt() . ', vendo tudo que eu guardo. Me diz "quero" que eu preparo tudo pra você aqui na conversa.',
        'Hmm… do jeito que a gente tá, eu quero te mostrar tudo, amor. Quer ver de verdade? Me diz "quero" que eu te libero 30 dias comigo por ' . chat_price_txt() . '.',
    ]);
}
// Intenção forte de compra (só dispara o cadastro quando a pessoa quer pagar).
function chat_buy_intent(string $msg): ?array {
    $m = mb_strtolower(trim($msg));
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

head('Conversar com a Débora — Débora Lins', 'Conversa com a Débora Lins no estilo WhatsApp.');
echo '<main class="wa">';
$icoVideo = '<svg viewBox="0 0 24 24" width="24" height="24" fill="#fff" aria-hidden="true"><path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/></svg>';
$icoPhone = '<svg viewBox="0 0 24 24" width="21" height="21" fill="#fff" aria-hidden="true"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/></svg>';
$icoDotsWa = '<svg viewBox="0 0 24 24" width="20" height="20" fill="#fff" aria-hidden="true"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg>';
$icoBadgeWa = '<svg class="verified wa-verified" viewBox="-2 -2 28 28" width="16" height="16" aria-label="Perfil verificado" overflow="visible"><path fill="#fff" d="M12 1.8l2.4 2 3.1-.3 1 3 3 1-.3 3.1 2 2.4-2 2.4.3 3.1-3 1-1 3-3.1-.3-2.4 2-2.4-2-3.1.3-1-3-3-1 .3-3.1z"/><path fill="none" stroke="#008069" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M8.4 12.3l2.4 2.4 4.8-5"/></svg>';
echo '<div class="wa-head"><a class="wa-back" href="' . e(site_url('')) . '" aria-label="Voltar">&#8592;</a>'
   . '<span class="wa-avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</span>'
   . '<span class="wa-who"><strong class="wa-name">Débora Lins ' . $icoBadgeWa . '</strong><small>online</small></span>'
   . '<span class="wa-head-icos" aria-hidden="true"><span>' . $icoVideo . '</span><span>' . $icoPhone . '</span><span>' . $icoDotsWa . '</span></span></div>';
if (setting('chat_enabled', '1') !== '1') {
    echo '<div class="wa-body"><div class="wa-bubble her">O bate-papo está pausado agora, amor. Volte em breve.</div></div></main>'; foot(); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && trim((string)($_POST['msg'] ?? '')) !== '') {
    // Nº 289: o GET seguinte a um envio é CONTINUAÇÃO desta conversa (não
    // é abertura nova) — a limpeza da abertura não corta o fio no meio.
    $_SESSION['chat_continue'] = 1;
    $raw = trim((string)$_POST['msg']);
    $msg = mb_substr($raw, 0, 1000);
    $now = time();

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
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            chat_store(null, 'user', $msg, $now);
            $turn0 = chat_user_msg_count(null);
            try { $r = debora_reply($msg, $turn0); } catch (Throwable $ex) { $r = 'Oi meu amor, me conta mais de você… adoro conversar com você assim.'; }
            if ($r === 'TEASE_WORDS') {
                // Nº 293: pediu pra ver = momento da prévia do admin (se
                // definida e ainda não enviada nesta conversa); sem
                // prévia, segue a provocação só nas palavras (nº 291).
                if (!chat_send_preview(null, $now + 1)) chat_store(null, 'debora', chat_tease_words($turn0), $now + 1);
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
            chat_store(null, 'debora', 'Recebi, amor. Agora cria uma senha pra você: uma senha NOVA, só pra entrar aqui no meu site — não usa senha de outro lugar, tá? Com pelo menos 6 caracteres. É com ela que eu libero seu conteúdo nessa conta.', $now + 1);
        }
        header('Location: ' . site_url('chat.php')); exit;
    }
    if (!$user && $step === 'ask_password') {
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
            // Nº 289: SÓ celular + senha — e em seguida o Pix DESTE pedido
            // já é gerado aqui na conversa (pagamento único LivePix, nº
            // 270), sem pedir mais nada e sem outra página no meio.
            $link = chat_pix_link($newUser, $buy); $label = chat_buy_label($buy);
            chat_store($newUser, 'debora', 'Pronto, amor! Sua conta já está criada e seu Pix já está gerado: toca no botão aqui embaixo, paga e seu acesso libera sozinho assim que o pagamento cair.', $now + 1);
            chat_store($newUser, 'pay', $label . '|' . $link, $now + 2);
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
    chat_store($user, 'user', $msg, $now);
    $intent = chat_buy_intent($msg);
    if ($intent && !$user) {
        $_SESSION['chat_buy'] = $intent;
        $_SESSION['chat_step'] = 'ask_phone';
        chat_store(null, 'debora', 'Que delícia, amor… eu te libero agora mesmo. Me manda seu número de celular? É só ele e uma senha, aqui na nossa conversa mesmo.', $now + 1);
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
        try { $reply = debora_reply($msg, $turn); } catch (Throwable $ex) { $reply = 'Oi meu amor, me conta mais de você… adoro conversar com você assim.'; }
        if (!is_string($reply) || trim($reply) === '') $reply = 'Hmm… gostei, amor. Me conta mais de você.';
        if ($reply === 'TEASE_WORDS') {
            // Nº 291: pediu pra ver — ela provoca e descreve nas palavras
            // ('quer ver?'), sem teaser, cadeado ou foto borrada.
            // Nº 293: se o dono definiu a PRÉVIA DO CHAT no admin, este é
            // o momento certo: ela MANDA a prévia (foto de gostinho dele)
            // e pergunta 'E aí, quer ver mais um pouquinho, amor?'.
            if (!chat_send_preview($user, $now + 1)) chat_store($user, 'debora', chat_tease_words($turn), $now + 1);
        } elseif ($reply === 'OFFER_SUB') {
            // Ele perguntou o preço: resposta direta nas palavras + botão
            // de pagar, sem mídia travada.
            chat_store($user, 'debora', 'É ' . chat_price_txt() . ' por 30 dias comigo, amor — vendo tudo de pertinho, todo dia. Se quiser, me diz "quero" que eu te levo pra finalizar aqui mesmo e você paga no Pix.', $now + 1);
            chat_store($user, 'pay', chat_buy_label(['type' => 'sub']) . '|' . chat_buy_link(['type' => 'sub']), $now + 2);
        } elseif ($reply === 'OFFER_EXCLUSIVE') {
            chat_push_exclusive($user, $now + 1);
        } else {
            chat_store($user, 'debora', $reply, $now + 1);
            // Nº 291: NADA de oferta automática a cada poucas mensagens —
            // ela só entra aos poucos nas próprias respostas dela (acima),
            // conforme a conversa esquenta.
            // Nº 293: conversa quente (turn >= 5) também é momento da
            // prévia: se ainda não foi nesta conversa, ela manda a foto
            // definida no admin + a pergunta, uma única vez.
            if ($turn >= 5) chat_send_preview($user, $now + 2);
        }
    }
    header('Location: ' . site_url('chat.php')); exit;
}

// Nº 289: só as mensagens DESTA conversa (depois da fronteira da abertura
// limpa) entram na tela — abertura nova começa com a tela vazia.
$chatFromId = (int)($_SESSION['chat_from_id'] ?? 0);
if ($user) {
    // Nº 284: ordem SÓ pelo id (ordem real de entrada). Antes era por
    // created_at primeiro: as falas do mesmo envio usam +1/+2/+3s e uma
    // mensagem nova rápida entrava com horário MENOR que a resposta
    // anterior — e subia pra cima dela na tela. Agora mensagem nova
    // entra sempre EMBAIXO, na ordem da conversa.
    $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=? AND id>? ORDER BY id ASC");
    $st->execute([$user['id'], $chatFromId]);
} else {
    $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=0 AND guest_key=? AND id>? ORDER BY id ASC");
    $st->execute([chat_guest_key(), $chatFromId]);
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
echo '<div class="wa-day">Hoje</div>';
if (!$msgs) {
    echo $typingHtml;
    if ($step === 'ask_phone' && !$user) {
        echo '<div class="wa-bubble her wa-fresh">Oi, amor… eu sou a Débora. Pra finalizar, me manda seu número de celular aqui na conversa.<span class="wa-time">agora</span></div>';
    } elseif ($user) {
        // Nº 291: a PRIMEIRA mensagem dela é só 'Oi meu amor', carinhosa,
        // SEM oferecer nada — a conversa começa natural a partir daí.
        echo '<div class="wa-bubble her wa-fresh">Oi meu amor<span class="wa-time">agora</span></div>';
    } else {
        echo '<div class="wa-bubble her wa-fresh">Oi meu amor<span class="wa-time">agora</span></div>';
    }
}
foreach ($msgs as $mi => $mm) {
    $fresh = ($showTyping && $mi > $lastUserPos && $mm['sender'] !== 'user') ? ' wa-fresh' : '';
    if ($fresh !== '' && $mi === $lastUserPos + 1) echo $typingHtml;
    $time = date('H:i', (int)$mm['created_at']);
    if ($mm['sender'] === 'user') echo '<div class="wa-bubble mine">' . e($mm['body']) . '<span class="wa-time">' . $time . ' <span class="wa-tick">&#10003;&#10003;</span></span></div>';
    elseif ($mm['sender'] === 'teaser') {
        // Nº 291: NADA de mídia travada no chat — teaser antigo (foto
        // borrada com cadeado, nº 282) NÃO é mais exibido na conversa.
        continue;
    }
    elseif ($mm['sender'] === 'preview') {
        // Nº 293: a PRÉVIA DO CHAT que o dono definiu no admin — foto de
        // gostinho ABERTA (sem borrão e sem cadeado; não é mídia paga).
        $pf = basename((string)$mm['body']);
        echo '<div class="wa-bubble her wa-preview' . $fresh . '"><img src="' . e(site_url('uploads/' . $pf)) . '" alt="Prévia da Débora" width="320" height="320" loading="lazy"><span class="wa-time">' . $time . '</span></div>';
    }
    elseif ($mm['sender'] === 'pay') {
        $parts = explode('|', (string)$mm['body'], 2);
        $plabel = $parts[0]; $plink = $parts[1] ?? site_url('assinar.php');
        echo '<div class="wa-bubble her wa-teaser' . $fresh . '"><a href="' . e($plink) . '">' . e($plabel) . '</a><span class="wa-time">' . $time . '</span></div>';
    }
    else echo '<div class="wa-bubble her' . $fresh . '">' . e($mm['body']) . '<span class="wa-time">' . $time . '</span></div>';
}
echo '</div>';
// Nº 289: na abertura limpa (nenhuma mensagem ainda) NÃO entra faixa
// nenhuma embaixo — a tela fica só com a abertura curta dela.
if ($msgs && $step !== 'ask_phone' && $step !== 'ask_password') {
    $ctaLink = $user ? site_url('assinar.php') : site_url('chat.php?buy=sub');
    echo '<p class="wa-cta"><a href="' . e($ctaLink) . '">Assinar · R$ 29,90</a> — 30 dias comigo, sem borrão e sem cadeado. Aqui fora é só o gostinho.</p>';
}
if (!$user && ($step === 'ask_phone' || $step === 'ask_password')) {
    echo '<p class="wa-cta">' . ($step === 'ask_phone'
        ? 'Me manda seu número de celular aqui embaixo pra eu preparar sua conta.'
        : 'Agora cria sua senha nova, só pra entrar aqui no meu site, e me manda aqui embaixo.') . '</p>';
}
$ph = ($step === 'ask_password' && !$user) ? 'Crie sua senha nova do site' : 'Mensagem';
$icoSmile = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#8696a0" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8.5 14.5c1 1.2 2.2 1.8 3.5 1.8s2.5-.6 3.5-1.8"/><circle cx="9" cy="9.8" r=".6" fill="#8696a0"/><circle cx="15" cy="9.8" r=".6" fill="#8696a0"/></svg>';
$icoClip = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#8696a0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12.2l-8.6 8.1a5.2 5.2 0 0 1-7.3-7.4l8.3-7.8a3.5 3.5 0 0 1 4.9 4.9l-8.2 7.7a1.8 1.8 0 0 1-2.5-2.6l7.5-7"/></svg>';
$icoCam = '<svg viewBox="0 0 24 24" width="23" height="23" fill="#8696a0" aria-hidden="true"><path d="M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4zM9 3L7.2 5.2H4.5A2.5 2.5 0 0 0 2 7.7v10.6A2.5 2.5 0 0 0 4.5 20.8h15a2.5 2.5 0 0 0 2.5-2.5V7.7a2.5 2.5 0 0 0-2.5-2.5h-2.7L15 3H9zm3 14.7a5.7 5.7 0 1 1 0-11.4 5.7 5.7 0 0 1 0 11.4z"/></svg>';
echo '<form method="post" class="wa-form"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<span class="wa-inputwrap"><span class="wa-inico">' . $icoSmile . '</span>'
   . '<input type="' . (($step === 'ask_password' && !$user) ? 'password' : 'text') . '" name="msg" maxlength="1000" placeholder="' . e($ph) . '" required autocomplete="off" aria-label="Mensagem">'
   . '<span class="wa-inico">' . $icoClip . '</span><span class="wa-inico">' . $icoCam . '</span></span>'
   . '<button class="wa-send" aria-label="Enviar">&#10148;</button></form>';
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
   . 'function sentTones(c){tone(c,540,1040,0,0.16,"sine",0.22);tone(c,1080,1760,0.02,0.11,"triangle",0.07);}'
   . 'function recvTones(c){tone(c,1180,760,0,0.13,"sine",0.20);tone(c,880,1320,0.085,0.14,"sine",0.16);}'
   . 'function playSent(){pendingRecv=false;var c=actxGet();if(!c)return;if(c.state==="running"){sentTones(c);}else if(c.resume){c.resume().then(function(){if(c.state==="running")sentTones(c);}).catch(function(){});}}'
   . 'function playReceived(){var c=actxGet();if(!c)return;if(c.state==="running"){pendingRecv=false;recvTones(c);}else{pendingRecv=true;if(c.resume){c.resume().then(function(){if(pendingRecv&&c.state==="running"){pendingRecv=false;recvTones(c);}}).catch(function(){});}}}'
   . 'function unlock(){var c=actxGet();if(c&&pendingRecv){if(c.state==="running"){pendingRecv=false;recvTones(c);}else if(c.resume){c.resume().then(function(){if(pendingRecv&&c.state==="running"){pendingRecv=false;recvTones(c);}}).catch(function(){});}}}'
   . 'document.addEventListener("pointerdown",unlock);document.addEventListener("keydown",unlock);document.addEventListener("touchstart",unlock,{passive:true});'
   . 'var body=document.getElementById("waBody");'
   . 'function down(){if(body){var last=body.lastElementChild;if(last&&last.scrollIntoView)last.scrollIntoView({block:"end"});}window.scrollTo(0,document.documentElement.scrollHeight);}'
   . 'var typing=document.getElementById("waTyping"),fresh=document.querySelectorAll(".wa-fresh");'
   . 'if(typing&&fresh.length){for(var i=0;i<fresh.length;i++)fresh[i].style.display="none";down();'
   . 'setTimeout(function(){typing.style.display="none";for(var j=0;j<fresh.length;j++)fresh[j].style.display="";down();playReceived();},1400);}'
   . 'else{if(typing)typing.style.display="none";down();}'
   . 'var form=document.querySelector(".wa-form");'
   . 'if(form&&body){var sent=false;form.addEventListener("submit",function(ev){if(sent)return;sent=true;playSent();ev.preventDefault();'
   . 'var t=document.createElement("div");t.className="wa-bubble her wa-typing";t.innerHTML="<span></span><span></span><span></span>";body.appendChild(t);down();'
   . 'setTimeout(function(){form.submit();},900);});}'
   . '})();</script>';
echo '</main>';
foot();
