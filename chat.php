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
    $m = mb_strtolower(trim($msg));
    // TRAVA DURA: qualquer assunto envolvendo menor de idade = recusa imediata, sem exceção.
    $refuse = 'Isso eu não converso, amor. Comigo é só papo de adulto, tá? Me conta outra coisa de você.';
    foreach (['menor', 'criança', 'crianca', 'adolescente', 'infantil', 'colegial', 'underage', 'loli', 'de menor', 'novinha de', 'novinho de'] as $bad) {
        if (str_contains($m, $bad)) return $refuse;
    }
    if (preg_match('/\b([0-9]|1[0-7])\s*anos?\b/u', $m)) return $refuse;
    $tone = setting('chat_tone', 'provocante');
    if (!in_array($tone, ['provocante', 'carinhosa', 'direta'], true)) $tone = 'provocante';
    $pick = fn(array $a): string => $a[array_rand($a)];
    // Despedida
    if (preg_match('/\b(tchau|vou dormir|até logo|até mais|até amanhã|ate amanha)\b/u', $m)) return $pick([
        'Já vai, amor? Tá bem… sonha comigo, tá? Amanhã eu tô aqui te esperando.',
        'Vai, mas volta, hein? Vou ficar aqui pensando em você…',
    ]);
    // Saudação (só no começo da frase, pra não confundir com "boa noite" e afins no meio)
    if (preg_match('/^(oi+|olá|ola|eai|e aí|opa|bom dia|boa tarde|boa noite)\b/u', $m)) return $pick([
        'Oi, amor… que bom te ver por aqui. Tava com saudade dessa nossa conversa.',
        'Oie! Chegou na hora certa… eu tava aqui pensando em você.',
        'Oi, meu bem. Entra, fica à vontade… esse cantinho aqui é só nosso.',
    ]);
    // Preço, plano e renovação
    if (preg_match('/(preç|prec|valor|plano|assin|renov|pag)/u', $m)) return 'Os planos e a renovação ficam na página de assinar, amor — tudo certinho por lá. E quem tá comigo tem tudo desbloqueado: meu feed todinho e esse nosso cantinho aqui.';
    // Fotos, vídeos e conteúdo novo
    if (preg_match('/(foto|vídeo|video|conteúdo|conteudo|novidade|post)/u', $m)) return $pick([
        'Tem novidade minha no feed te esperando, amor… vai lá ver e volta pra me contar qual você mais gostou.',
        'Você e essa curiosidade… confere o feed, que eu preparei umas coisas especiais pros meus assinantes.',
        'Postei coisa nova pensando em você, sabia? Passa no feed e depois me conta o que achou.',
    ]);
    // Elogio
    if (preg_match('/(linda|gostosa|maravilhosa|perfeita|bonita|sexy|delícia|delicia|gata)/u', $m)) return $pick([
        'Assim você me deixa toda boba, amor… obrigada. Adoro saber que você repara em mim.',
        'Falando assim você me ganha fácil, sabia? Continua me mimando que eu gosto…',
        'Você sabe falar com uma mulher, hein? Tô aqui sorrindo sozinha com sua mensagem.',
    ]);
    // Saudade
    if (str_contains($m, 'saudade')) return $pick([
        'Eu também tava com saudade, meu bem… agora que você voltou, fica comigo um pouquinho.',
        'Saudade boa é essa que passa quando você aparece. Não some mais, tá?',
    ]);
    // O que ela está fazendo
    if (preg_match('/(fazendo|faz o que|ta fazendo|tá fazendo|faz oq)/u', $m)) return $pick([
        'Tava aqui pensando em você e preparando novidade pros meus assinantes… agora que você chegou, minha atenção é toda sua.',
        'Relaxando um pouquinho, deitada pensando na vida… e conversando com você, que é a parte boa.',
    ]);
    // Respostas livres, no tom escolhido pelo dono no admin.
    $defaults = [
        'provocante' => [
            'Adoro quando você vem falar comigo assim, sem pressa… me conta mais, que eu tô toda ouvidos.',
            'Você tem um jeito de escrever que me deixa curiosa, sabia? Continua…',
            'Hmm… gostei disso. E me diz: o que você mais gosta de ver quando entra no meu perfil?',
            'Tava aqui escolhendo conteúdo novo pros meus assinantes… e você é um dos meus favoritos, não espalha.',
            'Fica mais um pouquinho comigo, amor. A melhor parte do meu dia é quando você aparece.',
            'Você demorou pra aparecer hoje… já tava sentindo sua falta por aqui.',
            'Gosto dessa nossa conversa, sabia? Com você eu fico à vontade de um jeito que não fico com qualquer um.',
        ],
        'carinhosa' => [
            'Que bom ter você aqui comigo, meu bem. Me conta como foi seu dia, quero saber de tudo.',
            'Sua companhia me faz tão bem… fica mais um pouquinho, tá?',
            'Tô aqui pra você, sempre. Me conta o que tá no seu coração hoje.',
            'Você é especial pra mim, de verdade. Obrigada por estar sempre por aqui.',
            'Adoro nossas conversas… com você eu me sinto em casa.',
        ],
        'direta' => [
            'Gostei. Me conta mais, sem enrolação, do jeitinho que eu gosto.',
            'Direto ao ponto: você é meu assinante favorito hoje. Continua…',
            'Fala comigo, amor. O que você quer saber de mim?',
            'Tô aqui, toda sua. Manda a próxima.',
            'Você sabe o que quer, e eu gosto disso. Continua…',
        ],
    ];
    return $pick($defaults[$tone]);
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
