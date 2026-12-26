<?php
// Conversa estilo WhatsApp com a Débora (IA da persona) — nº 258 ajustado pelo nº 274.
// 2 modos: VISITANTE (convencer a assinar, pode mandar teaser com cadeado) e
// ASSINANTE (conversa +18 informal). Histórico por conta logada.
require __DIR__ . '/lib.php';
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$user = current_user();
$sub = has_active_sub($user);
$avatar = setting('avatar_file');
head('Conversar com a Débora — Débora Lins', 'Conversa com a Débora Lins no estilo WhatsApp.');
echo '<main class="wa">';
echo '<div class="wa-head"><a class="wa-back" href="' . e(site_url('')) . '" aria-label="Voltar">&#8592;</a>'
   . '<span class="wa-avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</span>'
   . '<span class="wa-who"><strong>Débora Lins</strong><small>online</small></span></div>';
if (setting('chat_enabled', '1') !== '1') {
    echo '<div class="wa-body"><div class="wa-bubble her">O bate-papo está pausado agora, amor. Volte em breve.</div></div></main>'; foot(); exit;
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
        // MODO VISITANTE: convencer a assinar
        if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
            'Oi, amor… que bom você aqui. Na conversa dos assinantes eu fico bem mais à vontade, sabia? Assina pra gente conversar de verdade…',
            'Oie! Aqui eu só posso te dar um gostinho… pros meus assinantes eu me solto bem mais na conversa.',
        ]);
        if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|ver|mostra|manda)/u', $m)) return 'TEASER_LOCK';
        if (preg_match('/(preç|prec|valor|plano|assin|pag|quanto)/u', $m)) return 'É só R$ 29,90 por 30 dias de conteúdos diários, amor — fotos e vídeos sem borrão e essa nossa conversa liberada. Toca em Assinar no meu perfil que libera na hora.';
        return $pick([
            'Adoro conversar com você… mas aqui, sem assinar, eu tenho que me segurar. Com a assinatura eu fico bem mais soltinha com você, amor.',
            'Você me deixa curiosa, sabia? Assina meu perfil que lá dentro a conversa é outra… sem borrão, sem cadeado e sem pressa.',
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
if (!$user) {
    echo '<div class="wa-body"><div class="wa-bubble her">Oi, amor… eu sou a Débora. Entra com seu celular pra gente conversar — e quem assina conversa comigo sem limites.<span class="wa-time">agora</span></div>'
       . '<div class="wa-bubble her wa-teaser">&#128274; <a href="' . e(site_url('assinar.php')) . '">Assinar · R$ 29,90 — conversa liberada e conteúdos diários por 30 dias</a><span class="wa-time">agora</span></div></div>'
       . '<div class="wa-form"><a class="wa-login" href="' . e(site_url('entrar.php')) . '">Entrar para conversar</a></div></main>'; foot(); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && trim((string)($_POST['msg'] ?? '')) !== '') {
    $msg = mb_substr(trim((string)$_POST['msg']), 0, 1000);
    db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, 'user', ?, ?)")->execute([$user['id'], $msg, time()]);
    $reply = debora_reply($msg, $sub);
    if ($reply === 'TEASER_LOCK') {
        db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, 'debora', ?, ?)")->execute([$user['id'], 'Posso te mandar um gostinho… mas o conteúdo de verdade, sem borrão, é só pra quem assina, amor.', time() + 1]);
        db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, 'teaser', ?, ?)")->execute([$user['id'], 'Teaser exclusivo — libera com a assinatura', time() + 2]);
    } else {
        db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, 'debora', ?, ?)")->execute([$user['id'], $reply, time() + 1]);
    }
    header('Location: ' . site_url('chat.php')); exit;
}
$st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=? ORDER BY created_at, id");
$st->execute([$user['id']]); $msgs = $st->fetchAll(PDO::FETCH_ASSOC);
echo '<div class="wa-body">';
if (!$msgs) {
    echo $sub
        ? '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Que bom que você assinou. Me conta: como foi seu dia?<span class="wa-time">agora</span></div>'
        : '<div class="wa-bubble her">Oi, amor… eu sou a Débora. Aqui eu te dou um gostinho — assinando, nossa conversa fica liberada de verdade.<span class="wa-time">agora</span></div>';
}
foreach ($msgs as $mm) {
    $time = date('H:i', (int)$mm['created_at']);
    if ($mm['sender'] === 'user') echo '<div class="wa-bubble mine">' . e($mm['body']) . '<span class="wa-time">' . $time . ' <span class="wa-tick">&#10003;&#10003;</span></span></div>';
    elseif ($mm['sender'] === 'teaser') echo '<div class="wa-bubble her wa-teaser">&#128274; ' . e($mm['body']) . ' — <a href="' . e(site_url('assinar.php')) . '">Assinar · R$ 29,90</a><span class="wa-time">' . $time . '</span></div>';
    else echo '<div class="wa-bubble her">' . e($mm['body']) . '<span class="wa-time">' . $time . '</span></div>';
}
echo '</div>';
if (!$sub) echo '<p class="wa-cta"><a href="' . e(site_url('assinar.php')) . '">Assinar · R$ 29,90</a> para liberar a conversa completa e todo o conteúdo.</p>';
echo '<form method="post" class="wa-form"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="text" name="msg" maxlength="1000" placeholder="Mensagem" required autocomplete="off" aria-label="Mensagem">'
   . '<button class="wa-send" aria-label="Enviar">&#10148;</button></form>';
echo '</main>';
foot();
