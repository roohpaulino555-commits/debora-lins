<?php
// Conversa estilo WhatsApp com a Débora (IA da persona) — nº 258/274 + nº 277 + nº 278 + nº 283 + nº 290 (sons de enviar/receber no script do fim da página).
// Nº 283 (dono, 26/12) — CORREÇÃO que muda os nº 258/274/278/279/280: o chat
// é SÓ pra quem ainda NÃO comprou/assinou. A conversa serve UNICAMENTE pra
// convencer a pessoa a comprar (o plano de 30 dias e o Exclusivo). Quando a
// pessoa ASSINA, NÃO tem IA pra conversar: acabou o chat pra assinante, sem
// modo de conversa +18 liberado e sem botão 'Conversar comigo' na página de
// quem já assinou. Assinante que abrir chat.php é mandado de volta pro perfil.
// Nº 278 (dono, 26/12): IA VENDEDORA antes de tudo — tom bem ousado, safado
// e direto, falando como a Débora. Ela OFERECE o tempo todo: a cada poucas
// mensagens empurra a oferta (30 dias ou um item do Exclusivo), manda teaser
// com cadeado e conduz pro cadastro e pro pagamento. Com quem NÃO pagou,
// respostas CURTAS, sem enrolação nem papo longo grátis: a conversa serve
// pra esquentar e fechar a venda, não pra entreter de graça.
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
// Nº 278/283: item do Exclusivo mais recente à venda (pra IA vendedora
// oferecer a quem ainda NÃO assinou — assinante não entra no chat).
function chat_latest_exclusive(): ?array {
    // Nº 285: não oferece item de formato desmarcado no admin.
    $st = db()->prepare("SELECT * FROM posts WHERE COALESCE(exclusive,0)=1 ORDER BY created_at DESC, id DESC LIMIT 20");
    $st->execute();
    while ($p = $st->fetch(PDO::FETCH_ASSOC)) { if (format_enabled((string)$p['kind'])) return $p; }
    return null;
}
// Nº 278: quantas mensagens a pessoa já mandou nesta conversa (pra oferta
// entrar a cada poucas mensagens, sem depender de sessão nova).
function chat_user_msg_count(?array $user): int {
    if ($user) {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=? AND sender='user'");
        $st->execute([$user['id']]);
    } else {
        $st = db()->prepare("SELECT COUNT(*) FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='user'");
        $st->execute([chat_guest_key()]);
    }
    return (int)$st->fetchColumn();
}
function chat_price_txt(): string {
    $plan = avulso_plan();
    return $plan ? money((int)$plan['price_cents']) : 'R$ 29,90';
}
// Nº 278: empurrão de venda da assinatura — teaser com cadeado + botão de pagar.
function chat_push_sub(?array $user, int $ts): void {
    chat_store($user, 'debora', 'Não fica só no gostinho, amor… por ' . chat_price_txt() . ' são 30 dias comigo, sem borrão e sem cadeado. Me diz "quero" que eu te libero aqui mesmo.', $ts);
    chat_store($user, 'teaser', 'Teaser exclusivo — libera com a assinatura', $ts + 1);
    $buy = ['type' => 'sub'];
    chat_store($user, 'pay', chat_buy_label($buy) . '|' . chat_buy_link($buy), $ts + 2);
}
// Nº 278/283: empurrão de venda do Exclusivo pra quem ainda NÃO assinou:
// teaser com cadeado + botão de pagar o item.
function chat_push_exclusive(?array $user, int $ts): void {
    $ex = chat_latest_exclusive();
    if ($ex) {
        $_SESSION['chat_buy'] = ['type' => 'exclusive', 'id' => (int)$ex['id']];
        $buy = $_SESSION['chat_buy'];
        chat_store($user, 'debora', 'E tem uma coisinha no meu Exclusivo que não vai pro feed, amor… é só pra quem liberar. Tá te esperando por ' . money((int)($ex['price_cents'] ?? 0)) . '.', $ts);
        chat_store($user, 'teaser', 'Teaser exclusivo — libera só pra você', $ts + 1);
        chat_store($user, 'pay', chat_buy_label($buy) . '|' . chat_buy_link($buy), $ts + 2);
    } else {
        chat_store($user, 'debora', 'Fica de olho no meu Exclusivo, amor… é lá que eu deixo o que não vai pro feed.', $ts);
        chat_store($user, 'pay', 'Ver meu Exclusivo|' . site_url('') . '#exclusivo', $ts + 1);
    }
}
function debora_reply(string $msg): string {
    // Nº 283: ÚNICO modo que existe — VENDEDORA pra quem ainda NÃO assinou.
    // Assinante nem chega aqui (chat.php bloqueia no topo). Curta, ousada e
    // direta (nº 278): nada de papo longo grátis nem conversa +18 liberada;
    // a conversa esquenta e empurra a compra (30 dias e o Exclusivo).
    $m = mb_strtolower(trim($msg));
    $refuse = 'Isso eu não converso, amor. Comigo é só papo de adulto, tá? Me conta outra coisa de você.';
    foreach (['menor', 'criança', 'crianca', 'adolescente', 'infantil', 'colegial', 'underage', 'loli', 'de menor', 'novinha de', 'novinho de'] as $bad) {
        if (str_contains($m, $bad)) return $refuse;
    }
    if (preg_match('/\b([0-9]|1[0-7])\s*anos?\b/u', $m)) return $refuse;
    $pick = fn(array $a): string => $a[array_rand($a)];
    if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
        'Oi, amor… chegou no lugar certo. Aqui fora é só o gostinho — lá dentro eu me solto de verdade. São 30 dias comigo por ' . chat_price_txt() . '. Me diz "quero" que eu te libero agora.',
        'Oie… já tava te esperando. Quer me ver sem borrão e sem cadeado? São 30 dias por ' . chat_price_txt() . '. Diz "quero" que eu libero na hora.',
    ]);
    if (preg_match('/(exclusivo)/u', $m)) return 'OFFER_EXCLUSIVE';
    if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|ver|mostra|manda)/u', $m)) return 'TEASER_LOCK';
    if (preg_match('/(preç|prec|valor|plano|quanto custa|quanto é|quanto e)/u', $m)) return 'OFFER_SUB';
    return $pick([
        'Hmm… isso eu só mostro lá dentro, amor. ' . chat_price_txt() . ', 30 dias, sem borrão. Bora? Diz "quero".',
        'Você tá me deixando curiosa… mas aqui fora eu não me solto, tá? Assina que eu te mostro tudo, bem de pertinho.',
        'Gostinho dado, amor. O de verdade tá atrás do cadeado: 30 dias comigo por ' . chat_price_txt() . '. Me diz "quero" que eu abro pra você.',
        'Sem enrolação, meu bem: eu quero você lá dentro comigo. ' . chat_price_txt() . ' e é só seu por 30 dias. Bora assinar?',
        'Isso aí é conversa de assinante, amor… vem pro meu lado que eu fico bem mais safadinha com quem tá comigo.',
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
            chat_store(null, 'debora', 'Sem problema, amor… mas aqui fora é só o gostinho, tá? Quando quiser o de verdade, me diz "quero" que eu te libero na hora.', $now + 1);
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
            try { $r = debora_reply($msg); } catch (Throwable $ex) { $r = 'Oi, amor… me conta mais de você. E lembra: lá dentro, sem borrão, são 30 dias comigo por ' . chat_price_txt() . '. Diz "quero" que eu te libero.'; }
            if ($r === 'TEASER_LOCK' || $r === 'OFFER_SUB' || $r === 'OFFER_EXCLUSIVE') {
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
            chat_store(null, 'debora', 'Tá bem, amor, cancelei por aqui. Mas não esquece: aqui fora é só o gostinho. Me diz "quero" que eu te libero na hora.', $now + 1);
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
        try { $reply = debora_reply($msg); } catch (Throwable $ex) { $reply = 'Oi, amor… me conta mais de você. Lá dentro, sem borrão e sem cadeado, são 30 dias comigo por ' . chat_price_txt() . '. Diz "quero" que eu te libero aqui mesmo.'; }
        if (!is_string($reply) || trim($reply) === '') $reply = 'Hmm… gostei, amor. Mas aqui fora é só o gostinho: 30 dias comigo por ' . chat_price_txt() . ', sem borrão. Diz "quero" que eu te libero.';
        if ($reply === 'TEASER_LOCK') {
            // Nº 278: teaser com cadeado + botão de pagar, conduzindo à venda.
            chat_store($user, 'debora', 'Um gostinho pra você ficar com vontade, amor… o de verdade, sem borrão, é só lá dentro.', $now + 1);
            chat_store($user, 'teaser', 'Teaser exclusivo — libera com a assinatura', $now + 2);
            chat_store($user, 'pay', chat_buy_label(['type' => 'sub']) . '|' . chat_buy_link(['type' => 'sub']), $now + 3);
        } elseif ($reply === 'OFFER_SUB') {
            chat_store($user, 'debora', 'É ' . chat_price_txt() . ' por 30 dias comigo, amor — fotos e vídeos sem borrão, todo dia. Sem enrolação: me diz "quero" que eu te libero aqui mesmo e você paga no Pix.', $now + 1);
            chat_store($user, 'teaser', 'Teaser exclusivo — libera com a assinatura', $now + 2);
            chat_store($user, 'pay', chat_buy_label(['type' => 'sub']) . '|' . chat_buy_link(['type' => 'sub']), $now + 3);
        } elseif ($reply === 'OFFER_EXCLUSIVE') {
            chat_push_exclusive($user, $now + 1);
        } else {
            chat_store($user, 'debora', $reply, $now + 1);
            // Nº 278/283: a cada 3 mensagens da pessoa, a oferta da
            // assinatura volta sozinha — teaser com cadeado + pagamento.
            $cnt = chat_user_msg_count($user);
            if ($cnt > 0 && $cnt % 3 === 0) {
                chat_push_sub($user, $now + 2);
            }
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
        echo '<div class="wa-bubble her wa-fresh">Oi, amor… eu sou a Débora. Me diz "quero" que eu te libero aqui mesmo.<span class="wa-time">agora</span></div>';
    } else {
        echo '<div class="wa-bubble her wa-fresh">Oi, amor… eu sou a Débora. Aqui fora é só um gostinho. Me diz "quero" que eu te libero.<span class="wa-time">agora</span></div>';
    }
}
foreach ($msgs as $mi => $mm) {
    $fresh = ($showTyping && $mi > $lastUserPos && $mm['sender'] !== 'user') ? ' wa-fresh' : '';
    if ($fresh !== '' && $mi === $lastUserPos + 1) echo $typingHtml;
    $time = date('H:i', (int)$mm['created_at']);
    if ($mm['sender'] === 'user') echo '<div class="wa-bubble mine">' . e($mm['body']) . '<span class="wa-time">' . $time . ' <span class="wa-tick">&#10003;&#10003;</span></span></div>';
    elseif ($mm['sender'] === 'teaser') {
        // Nº 282 (imagem oficial): teaser como FOTO borrada com cadeado no
        // centro e a frase "Assine pra desbloquear" embaixo, igual ao desenho.
        $tlink = $user ? site_url('assinar.php') : site_url('chat.php?buy=sub');
        $icoLockWa = '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="#fff" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#fff" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg>';
        echo '<div class="wa-bubble her wa-photo' . $fresh . '"><a class="wa-photo-blur" href="' . e($tlink) . '" aria-label="Assine pra desbloquear">' . $icoLockWa . '</a>'
           . '<p class="wa-photo-cap"><a href="' . e($tlink) . '">Assine pra desbloquear</a></p>'
           . '<span class="wa-time">' . $time . '</span></div>';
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
