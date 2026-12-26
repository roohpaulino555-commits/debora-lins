<?php
// Conversa estilo WhatsApp com a Débora (IA da persona) — nº 258/274 + nº 277.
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
function debora_reply(string $msg, bool $sub): string {
    $m = mb_strtolower(trim($msg));
    $refuse = 'Isso eu não converso, amor. Comigo é só papo de adulto, tá? Me conta outra coisa de você.';
    foreach (['menor', 'criança', 'crianca', 'adolescente', 'infantil', 'colegial', 'underage', 'loli', 'de menor', 'novinha de', 'novinho de'] as $bad) {
        if (str_contains($m, $bad)) return $refuse;
    }
    if (preg_match('/\b([0-9]|1[0-7])\s*anos?\b/u', $m)) return $refuse;
    $pick = fn(array $a): string => $a[array_rand($a)];
    if (!$sub) {
        // MODO VISITANTE (sem cadastro): convencer a assinar
        if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
            'Oi, amor… que bom você aqui. Pode conversar comigo à vontade, sem pressa. E pros meus assinantes eu me solto bem mais, sabia?',
            'Oie! Fica à vontade pra conversar comigo. Pros meus assinantes eu me solto bem mais na conversa…',
        ]);
        if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|ver|mostra|manda)/u', $m)) return 'TEASER_LOCK';
        if (preg_match('/(preç|prec|valor|plano|quanto custa|quanto é|quanto e)/u', $m)) return 'É só R$ 29,90 por 30 dias de conteúdos diários, amor — fotos e vídeos sem borrão e essa nossa conversa liberada. Quando quiser, é só me dizer "quero assinar" que eu te libero aqui mesmo, na nossa conversa, sem formulário chato.';
        return $pick([
            'Adoro conversar com você… e com a assinatura eu fico bem mais soltinha com você, amor. Quando quiser assinar, me diz que eu te libero aqui mesmo.',
            'Você me deixa curiosa, sabia? Assinando, lá dentro a conversa é outra… sem borrão, sem cadeado e sem pressa.',
            'Hmm… isso eu só conto pros meus assinantes, bem de pertinho. Vem ficar comigo por 30 dias?',
        ]);
    }
    // MODO ASSINANTE: conversa +18 informal, no tom do admin (nº 258)
    $tone = setting('chat_tone', 'provocante');
    if (!in_array($tone, ['provocante', 'carinhosa', 'direta'], true)) $tone = 'provocante';
    if (preg_match('/\b(tchau|vou dormir|até logo|até mais|até amanhã|ate amanha)\b/u', $m)) return $pick([
        'Já vai, amor? Tá bem… sonha comigo, tá? Amanhã eu tô aqui te esperando.',
        'Vai, mas volta, hein? Vou ficar aqui pensando em você…',
    ]);
    if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
        'Oi, amor… que bom te ver por aqui. Tava com saudade dessa nossa conversa.',
        'Oie! Chegou na hora certa… eu tava aqui pensando em você.',
        'Oi, meu bem. Entra, fica à vontade… esse cantinho aqui é só nosso.',
    ]);
    if (preg_match('/(preç|prec|valor|plano|assin|renov|pag)/u', $m)) return 'Os planos e a renovação ficam na página de assinar, amor — tudo certinho por lá. E quem tá comigo tem tudo desbloqueado: meu feed todinho e esse nosso cantinho aqui.';
    if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|novidade|post)/u', $m)) return $pick([
        'Tem novidade minha no feed te esperando, amor… vai lá ver e volta pra me contar qual você mais gostou.',
        'Você e essa curiosidade… confere o feed, que eu preparei umas coisas especiais pros meus assinantes.',
    ]);
    if (preg_match('/(linda|gostosa|maravilhosa|perfeita|bonita|sexy|delícia|delicia|gata)/u', $m)) return $pick([
        'Assim você me deixa toda boba, amor… obrigada. Adoro saber que você repara em mim.',
        'Falando assim você me ganha fácil, sabia? Continua me mimando que eu gosto…',
    ]);
    if (str_contains($m, 'saudade')) return $pick([
        'Eu também tava com saudade, meu bem… agora que você voltou, fica comigo um pouquinho.',
        'Saudade boa é essa que passa quando você aparece. Não some mais, tá?',
    ]);
    $defaults = [
        'provocante' => ['Adoro quando você vem falar comigo assim, sem pressa… me conta mais, que eu tô toda ouvidos.','Você tem um jeito de escrever que me deixa curiosa, sabia? Continua…','Hmm… gostei disso. E me diz: o que você mais gosta de ver quando entra no meu perfil?','Fica mais um pouquinho comigo, amor. A melhor parte do meu dia é quando você aparece.','Gosto dessa nossa conversa, sabia? Com você eu fico à vontade de um jeito que não fico com qualquer um.'],
        'carinhosa' => ['Que bom ter você aqui comigo, meu bem. Me conta como foi seu dia, quero saber de tudo.','Sua companhia me faz tão bem… fica mais um pouquinho, tá?','Tô aqui pra você, sempre. Me conta o que tá no seu coração hoje.','Adoro nossas conversas… com você eu me sinto em casa.'],
        'direta' => ['Gostei. Me conta mais, sem enrolação, do jeitinho que eu gosto.','Direto ao ponto: você é meu assinante favorito hoje. Continua…','Fala comigo, amor. O que você quer saber de mim?','Tô aqui, toda sua. Manda a próxima.'],
    ];
    return $pick($defaults[$tone]);
}
// Intenção forte de compra (só dispara o cadastro quando a pessoa quer pagar).
function chat_buy_intent(string $msg): ?array {
    $m = mb_strtolower(trim($msg));
    if (preg_match('/(quero|vou|bora|desejo|decidi).{0,24}(assinar|comprar|pagar|assinatura)/u', $m)
        || preg_match('/(como|onde).{0,16}(assino|assin[oa]|compr[oa]|pag[oa])/u', $m)
        || preg_match('/^(assinar|comprar|pagar|quero|pix)\b/u', $m)) {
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
            chat_store(null, 'debora', 'Sem problema, amor… a gente continua conversando à vontade. Quando quiser assinar, é só me dizer.', $now + 1);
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
            chat_store(null, 'debora', 'Tá bem, amor, cancelei por aqui. Quando quiser, a gente recomeça — e nossa conversa continua livre.', $now + 1);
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

    // --- Conversa normal (visitante livre ou conta logada) ---
    chat_store($user, 'user', $msg, $now);
    $intent = (!$user || !$sub) ? chat_buy_intent($msg) : null;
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
            chat_store($user, 'debora', 'Posso te mandar um gostinho… mas o conteúdo de verdade, sem borrão, é só pra quem assina, amor.', $now + 1);
            chat_store($user, 'teaser', 'Teaser exclusivo — libera com a assinatura', $now + 2);
        } else {
            chat_store($user, 'debora', $reply, $now + 1);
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
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Que bom que você assinou. Me conta: como foi seu dia?<span class="wa-time">agora</span></div>';
    } elseif ($user) {
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Aqui eu te dou um gostinho — assinando, nossa conversa fica liberada de verdade. Se quiser assinar, me diz "quero assinar" que eu te libero aqui mesmo.<span class="wa-time">agora</span></div>';
    } else {
        echo '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Pode conversar comigo à vontade, sem precisar de cadastro. E se quiser assinar, me diz "quero assinar" que eu te libero aqui mesmo, na nossa conversa.<span class="wa-time">agora</span></div>';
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
    echo '<p class="wa-cta"><a href="' . e($ctaLink) . '">Assinar · R$ 29,90</a> para liberar a conversa completa e todo o conteúdo.</p>';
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
