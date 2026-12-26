<?php
// Conversa estilo WhatsApp com a Débora (IA da persona) — nº 258/274 + nº 277 + nº 278.
// Nº 278 (dono, 26/12): IA VENDEDORA antes de tudo — tom bem ousado, safado
// e direto, falando como a Débora. Ela OFERECE o tempo todo: a cada poucas
// mensagens empurra a oferta (30 dias ou um item do Exclusivo), manda teaser
// com cadeado e conduz pro cadastro e pro pagamento. Com quem NÃO pagou,
// respostas CURTAS, sem enrolação nem papo longo grátis: a conversa serve
// pra esquentar e fechar a venda, não pra entreter de graça. Com assinante,
// mantém o clima +18, mas continua oferecendo os itens do Exclusivo.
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
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$user = current_user();
$sub = has_active_sub($user);
$avatar = setting('avatar_file');
start_session();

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
    if ($user) {
        db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, ?, ?, ?)")
            ->execute([$user['id'], $sender, $body, $ts]);
    } else {
        db()->prepare("INSERT INTO chat_messages (user_id, guest_key, sender, body, created_at) VALUES (0, ?, ?, ?, ?)")
            ->execute([chat_guest_key(), $sender, $body, $ts]);
    }
}
// Nº 278: item do Exclusivo mais recente à venda (pra IA oferecer ao assinante).
function chat_latest_exclusive(): ?array {
    $st = db()->prepare("SELECT * FROM posts WHERE COALESCE(exclusive,0)=1 ORDER BY created_at DESC, id DESC LIMIT 1");
    $st->execute(); $p = $st->fetch(PDO::FETCH_ASSOC);
    return $p ?: null;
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
// Nº 278: empurrão de venda do Exclusivo — vale também (e principalmente)
// pra quem JÁ é assinante: teaser com cadeado + botão de pagar o item.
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
function debora_reply(string $msg, bool $sub): string {
    $m = mb_strtolower(trim($msg));
    $refuse = 'Isso eu não converso, amor. Comigo é só papo de adulto, tá? Me conta outra coisa de você.';
    foreach (['menor', 'criança', 'crianca', 'adolescente', 'infantil', 'colegial', 'underage', 'loli', 'de menor', 'novinha de', 'novinho de'] as $bad) {
        if (str_contains($m, $bad)) return $refuse;
    }
    if (preg_match('/\b([0-9]|1[0-7])\s*anos?\b/u', $m)) return $refuse;
    $pick = fn(array $a): string => $a[array_rand($a)];
    if (!$sub) {
        // MODO VISITANTE/NÃO ASSINANTE (nº 278): VENDEDORA — curta, ousada e
        // direta. Nada de papo longo grátis: esquenta e empurra a assinatura.
        if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
            'Oi, amor… chegou no lugar certo. Aqui fora é só o gostinho — lá dentro eu me solto de verdade. São 30 dias comigo por ' . chat_price_txt() . '. Me diz "quero" que eu te libero agora.',
            'Oie… já tava te esperando. Quer me ver sem borrão e sem cadeado? São 30 dias por ' . chat_price_txt() . '. Diz "quero" que eu libero na hora.',
        ]);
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
    // MODO ASSINANTE (nº 278): clima +18 mantido, respostas curtas e
    // VENDEDORA do Exclusivo — o feed já é dele, o Exclusivo é a próxima venda.
    $tone = setting('chat_tone', 'provocante');
    if (!in_array($tone, ['provocante', 'carinhosa', 'direta'], true)) $tone = 'provocante';
    if (preg_match('/\b(tchau|vou dormir|até logo|até mais|até amanhã|ate amanha)\b/u', $m)) return $pick([
        'Já vai, amor? Tá bem… sonha comigo. E amanhã passa no meu Exclusivo, deixei uma coisinha lá pra você.',
        'Vai, mas volta, hein? Vou ficar aqui, toda sua…',
    ]);
    if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
        'Oi, amor… que bom que você é meu. Tava aqui pensando em você — e no que eu deixei no meu Exclusivo…',
        'Oie! Chegou na hora certa, meu bem. Esse cantinho é só nosso…',
    ]);
    if (preg_match('/(preç|prec|valor|plano|assin|renov|pag)/u', $m)) return 'OFFER_EXCLUSIVE';
    if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|novidade|post|exclusivo)/u', $m)) return 'OFFER_EXCLUSIVE';
    if (preg_match('/(linda|gostosa|maravilhosa|perfeita|bonita|sexy|delícia|delicia|gata)/u', $m)) return $pick([
        'Assim você me deixa toda boba, amor… quer me ver ainda mais de pertinho? É lá no meu Exclusivo.',
        'Falando assim você me ganha fácil… e eu me solto ainda mais no Exclusivo, sabia?',
    ]);
    if (str_contains($m, 'saudade')) return $pick([
        'Eu também tava com saudade, meu bem… fica comigo. E mata a saudade de verdade no meu Exclusivo.',
        'Saudade boa é essa que passa quando você aparece. Não some mais, tá?',
    ]);
    $defaults = [
        'provocante' => ['Adoro você aqui, sem pressa… mas o que eu guardo no Exclusivo é bem mais quente, amor.','Você me deixa curiosa, sabia? No Exclusivo eu mostro o porquê…','Hmm… gostei. Agora me diz: já viu o que eu deixei no meu Exclusivo pra você?','Fica comigo, amor. E quando quiser subir o nível, meu Exclusivo tá te esperando.'],
        'carinhosa' => ['Que bom ter você comigo, meu bem… preparei uma coisinha especial no Exclusivo, só pra quem tá pertinho assim.','Sua companhia me faz tão bem… fica mais, tá? No Exclusivo tem um mimo meu te esperando.','Tô aqui pra você, sempre. E no meu Exclusivo, ainda mais…'],
        'direta' => ['Gostei, direto ao ponto. Quer mais? Meu Exclusivo, agora.','Você é meu favorito hoje, amor. Libera meu Exclusivo que eu te mostro o resto.','Tô aqui, toda sua. E no Exclusivo eu sou ainda mais sua.'],
    ];
    return $pick($defaults[$tone]);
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
echo '<div class="wa-head"><a class="wa-back" href="' . e(site_url('')) . '" aria-label="Voltar">&#8592;</a>'
   . '<span class="wa-avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</span>'
   . '<span class="wa-who"><strong>Débora Lins</strong><small>online</small></span></div>';
if (setting('chat_enabled', '1') !== '1') {
    echo '<div class="wa-body"><div class="wa-bubble her">O bate-papo está pausado agora, amor. Volte em breve.</div></div></main>'; foot(); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && trim((string)($_POST['msg'] ?? '')) !== '') {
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
        chat_store(null, 'user', $msg, $now);
        if (strlen($phone) < 10 || strlen($phone) > 13) {
            chat_store(null, 'debora', 'Amor, me manda seu número de WhatsApp com DDD, só os números assim: 85 99999-9999. É nele que seu acesso fica guardado.', $now + 1);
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
            $link = chat_buy_link($buy); $label = chat_buy_label($buy);
            chat_store($newUser, 'debora', 'Pronto, amor! Sua conta já está criada e você já entrou nela. Agora é só pagar pra liberar: toca no botão aqui embaixo, paga no Pix e seu acesso libera sozinho assim que o pagamento cair — os 30 dias ficam nessa sua conta.', $now + 1);
            chat_store($newUser, 'pay', $label . '|' . $link, $now + 2);
        } elseif ($errCode === 'ja_tem_conta') {
            unset($_SESSION['chat_step'], $_SESSION['chat_phone']);
            chat_store(null, 'debora', 'Amor, esse número já tem conta aqui comigo. Entra com a senha que você já criou na página de entrar e depois toca em pagar — seu acesso libera na mesma conta. Se não lembrar a senha, me manda outro número ou fala comigo que a gente resolve.', $now + 1);
            chat_store(null, 'pay', 'Entrar na minha conta|' . site_url('entrar.php'), $now + 2);
        } elseif ($errCode === 'senha_curta') {
            chat_store(null, 'debora', 'Essa ficou curtinha, amor. Cria uma senha nova com pelo menos 6 caracteres, só pra entrar aqui no meu site, e me manda de novo.', $now + 1);
        } else {
            $_SESSION['chat_step'] = 'ask_phone';
            chat_store(null, 'debora', 'Acho que seu número veio incompleto, amor. Me manda seu número de WhatsApp com DDD de novo, por favor.', $now + 1);
        }
        header('Location: ' . site_url('chat.php')); exit;
    }

    // --- Conversa normal (visitante ou conta logada) — nº 278: vender ---
    chat_store($user, 'user', $msg, $now);
    $intent = chat_buy_intent($msg);
    // Assinante já tem os 30 dias: intenção de compra dele só vale pro Exclusivo.
    if ($sub && $intent && ($intent['type'] ?? '') !== 'exclusive') $intent = null;
    if ($intent && !$user) {
        $_SESSION['chat_buy'] = $intent;
        $_SESSION['chat_step'] = 'ask_phone';
        chat_store(null, 'debora', 'Que delícia, amor… eu te libero agora mesmo. Pra deixar tudo pronto na sua conta, me manda seu número de WhatsApp? É rapidinho e é aqui na nossa conversa mesmo, sem formulário chato.', $now + 1);
    } elseif ($intent && $user) {
        chat_store($user, 'debora', 'Que delícia, amor… sua conta já está pronta, é só pagar pra liberar. Toca no botão aqui embaixo:', $now + 1);
        chat_store($user, 'pay', chat_buy_label($intent) . '|' . chat_buy_link($intent), $now + 2);
    } else {
        $reply = debora_reply($msg, $sub);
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
            // Nº 278: a cada 3 mensagens da pessoa, a oferta volta sozinha —
            // teaser com cadeado + pagamento (assinatura ou Exclusivo).
            $cnt = chat_user_msg_count($user);
            if ($cnt > 0 && $cnt % 3 === 0) {
                if ($sub) chat_push_exclusive($user, $now + 2);
                else chat_push_sub($user, $now + 2);
            }
        }
    }
    header('Location: ' . site_url('chat.php')); exit;
}

if ($user) {
    $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=? ORDER BY created_at, id");
    $st->execute([$user['id']]);
} else {
    $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=0 AND guest_key=? ORDER BY created_at, id");
    $st->execute([chat_guest_key()]);
}
$msgs = $st->fetchAll(PDO::FETCH_ASSOC);
echo '<div class="wa-body">';
if (!$msgs) {
    if ($step === 'ask_phone' && !$user) {
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Pra liberar seu acesso, me manda seu número de WhatsApp aqui na conversa que eu preparo sua conta — sem formulário, tá?<span class="wa-time">agora</span></div>';
    } elseif ($sub) {
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Que bom que você é meu. Fica bem pertinho… e fica de olho no meu Exclusivo, que lá eu deixo o que não vai pro feed.<span class="wa-time">agora</span></div>';
    } elseif ($user) {
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Aqui fora é só o gostinho, bem rapidinho. Por R$ 29,90 você fica 30 dias comigo, sem borrão e sem cadeado. Me diz "quero" que eu te libero aqui mesmo.<span class="wa-time">agora</span></div>';
    } else {
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Sem enrolação: aqui fora é só um gostinho. São 30 dias comigo por R$ 29,90, sem borrão e sem cadeado. Me diz "quero" que eu te libero aqui mesmo, na nossa conversa.<span class="wa-time">agora</span></div>';
    }
}
foreach ($msgs as $mm) {
    $time = date('H:i', (int)$mm['created_at']);
    if ($mm['sender'] === 'user') echo '<div class="wa-bubble mine">' . e($mm['body']) . '<span class="wa-time">' . $time . ' <span class="wa-tick">&#10003;&#10003;</span></span></div>';
    elseif ($mm['sender'] === 'teaser') {
        $tlink = $user ? site_url('assinar.php') : site_url('chat.php?buy=sub');
        echo '<div class="wa-bubble her wa-teaser">&#128274; ' . e($mm['body']) . ' — <a href="' . e($tlink) . '">Assinar · R$ 29,90</a><span class="wa-time">' . $time . '</span></div>';
    }
    elseif ($mm['sender'] === 'pay') {
        $parts = explode('|', (string)$mm['body'], 2);
        $plabel = $parts[0]; $plink = $parts[1] ?? site_url('assinar.php');
        echo '<div class="wa-bubble her wa-teaser"><a href="' . e($plink) . '">' . e($plabel) . '</a><span class="wa-time">' . $time . '</span></div>';
    }
    else echo '<div class="wa-bubble her">' . e($mm['body']) . '<span class="wa-time">' . $time . '</span></div>';
}
echo '</div>';
if (!$sub && $step !== 'ask_phone' && $step !== 'ask_password') {
    $ctaLink = $user ? site_url('assinar.php') : site_url('chat.php?buy=sub');
    echo '<p class="wa-cta"><a href="' . e($ctaLink) . '">Assinar · R$ 29,90</a> — 30 dias comigo, sem borrão e sem cadeado. Aqui fora é só o gostinho.</p>';
}
if (!$user && ($step === 'ask_phone' || $step === 'ask_password')) {
    echo '<p class="wa-cta">' . ($step === 'ask_phone'
        ? 'Me manda seu número de WhatsApp aqui embaixo pra eu preparar sua conta.'
        : 'Agora cria sua senha nova, só pra entrar aqui no meu site, e me manda aqui embaixo.') . '</p>';
}
$ph = ($step === 'ask_password' && !$user) ? 'Crie sua senha nova do site' : 'Mensagem';
echo '<form method="post" class="wa-form"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="' . (($step === 'ask_password' && !$user) ? 'password' : 'text') . '" name="msg" maxlength="1000" placeholder="' . e($ph) . '" required autocomplete="off" aria-label="Mensagem">'
   . '<button class="wa-send" aria-label="Enviar">&#10148;</button></form>';
echo '</main>';
foot();
