<?php
// Bate-papo com a Débora (IA da persona) — pedido nº 258.
// Liberado SÓ pra assinante ativo com 18+ confirmado. Histórico por conta.
// O dono lê as conversas e ajusta o tom no admin, e pode desligar o chat.
require __DIR__ . '/lib.php';
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$user = current_user();
head('Conversar com a Débora — Débora Lins', 'Bate-papo exclusivo para assinantes do perfil da Débora Lins.');
echo '<main class="chat"><h1>Conversar comigo</h1>';
if (!$user) {
    echo '<p>Entre com seu celular para conversar.</p><a class="btn-main" href="' . e(site_url('entrar.php')) . '">Entrar</a></main>'; foot(); exit;
}
if (!has_active_sub($user)) {
    echo '<div class="media locked chat-lock"><span class="lock">Exclusivo para assinantes</span></div>'
       . '<p>Este bate-papo é um presente pra quem assina: conversa comigo de verdade, no seu ritmo, dentro do site.</p>'
       . '<a class="btn-main" href="' . e(site_url('assinar.php')) . '">Assinar para conversar</a></main>'; foot(); exit;
}
if (setting('chat_enabled', '1') !== '1') {
    echo '<p>O bate-papo está pausado agora. Volte em breve.</p></main>'; foot(); exit;
}
function debora_reply(string $msg): string {
    $m = mb_strtolower($msg);
    // TRAVA DURA: qualquer assunto envolvendo menor de idade = recusa imediata.
    foreach (['menor', 'criança', 'crianca', 'adolescente', '15 anos', '16 anos', '17 anos', 'underage', 'novinha de'] as $bad) {
        if (str_contains($m, $bad)) return 'Isso eu não converso, amor. Comigo é só papo de adulto, tá? Me conta outra coisa de você.';
    }
    $pools = [
        'oi' => ['Oi, amor… que bom te ver por aqui.', 'Oie! Chegou na hora certa, eu tava pensando em você.'],
        'preço' => ['Os planos ficam na página de assinar, amor — e quem assina tem tudo desbloqueado, inclusive eu aqui no chat.'],
        'foto' => ['Minhas fotos novas estão no feed, desbloqueadas pra você… vai lá ver e volta pra me contar qual você mais gostou.', 'Você e essa curiosidade… confere o feed que tem novidade te esperando.'],
        'default' => [
            'Adoro quando você vem conversar comigo assim, sem pressa… me conta mais de você.',
            'Você tem um jeito que me deixa curiosa, sabia? Continua…',
            'Hmm, gostei disso. E me diz: o que você mais gosta de ver aqui no meu perfil?',
            'Tava aqui pensando em conteúdo novo pros meus assinantes… você é um dos meus favoritos, não espalha.',
            'Fica mais um pouquinho comigo, amor. Sua companhia é a melhor parte do meu dia.',
        ],
    ];
    foreach (['oi', 'olá', 'ola', 'bom dia', 'boa tarde', 'boa noite'] as $g) if (str_contains($m, $g)) return $pools['oi'][array_rand($pools['oi'])];
    if (str_contains($m, 'preço') || str_contains($m, 'preco') || str_contains($m, 'valor')) return $pools['preço'][0];
    if (str_contains($m, 'foto') || str_contains($m, 'vídeo') || str_contains($m, 'video')) return $pools['foto'][array_rand($pools['foto'])];
    $tone = setting('chat_tone', 'provocante');
    $base = $pools['default'][array_rand($pools['default'])];
    if ($tone === 'carinhosa') $base .= ' Tô aqui pra você, sempre.';
    return $base;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && trim((string)($_POST['msg'] ?? '')) !== '') {
    $msg = mb_substr(trim((string)$_POST['msg']), 0, 1000);
    db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, 'user', ?, ?)")->execute([$user['id'], $msg, time()]);
    $reply = debora_reply($msg);
    db()->prepare("INSERT INTO chat_messages (user_id, sender, body, created_at) VALUES (?, 'debora', ?, ?)")->execute([$user['id'], $reply, time() + 1]);
    header('Location: ' . site_url('chat.php')); exit;
}
$st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=? ORDER BY created_at, id");
$st->execute([$user['id']]); $msgs = $st->fetchAll(PDO::FETCH_ASSOC);
echo '<div class="chat-box">';
if (!$msgs) echo '<div class="msg debora">Oi, amor… eu sou a Débora. Que bom que você assinou. Me conta: como foi seu dia?</div>';
foreach ($msgs as $mm) echo '<div class="msg ' . e($mm['sender']) . '">' . e($mm['body']) . '</div>';
echo '</div><form method="post" class="chat-form"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="text" name="msg" maxlength="1000" placeholder="Escreva para a Débora…" required autocomplete="off">'
   . '<button class="btn-main">Enviar</button></form>';
echo '<p class="hint">Conversa exclusiva entre você e a Débora, salva na sua conta.</p></main>';
foot();
