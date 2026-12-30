<?php
// Biblioteca central — Débora Lins (perfil único estilo Privacy)
// Segurança: senhas com hash forte, consultas preparadas, anti-XSS (e()),
// login persistente com token guardado SÓ como hash SHA-256, CSRF.
declare(strict_types=1);

// Nº 339 (dono, 27/12): FUSO DO SITE — todas as datas/horas do site
// (inclusive a noção de horário da IA do chat) usam America/Fortaleza,
// o fuso do dono e do público do site, nunca o fuso do servidor.
date_default_timezone_set('America/Fortaleza');

function cfg(): array {
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/config.php';
        $c = file_exists($f) ? require $f : require __DIR__ . '/config.example.php';
    }
    return $c;
}
function site_url(string $path = ''): string {
    return rtrim(cfg()['site_url'], '/') . '/' . ltrim($path, '/');
}
// Nº 360 (dono, 28/12): LINK DE DIVULGAÇÃO É SEMPRE O ENDEREÇO DIRETO
// DO SITE, SEM ENCURTADOR — o link que a Débora manda pras pessoas é
// https://voyaging-blueviolet-mink-01.hostingersite.com/ (e, pras
// páginas internas, esse mesmo domínio + o caminho da página, ex.:
// /presentinho). NADA de l1nq nem qualquer outro encurtador
// (bit.ly, tinyurl etc.) em nenhuma peça, botão, texto ou link gerado
// ou sugerido pelo site/admin: encurtador esconde o destino da pessoa.
// Todo link de divulgação SAI daqui (deriva só de site_url).
function divulgacao_link(string $path = ''): string {
    return site_url($path);
}
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $pdo = new PDO('sqlite:' . $dir . '/site.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT, phone TEXT UNIQUE NOT NULL,
        pass_hash TEXT NOT NULL, is_owner INTEGER DEFAULT 0, is_test INTEGER DEFAULT 0,
        sub_until INTEGER DEFAULT 0, plan_label TEXT DEFAULT '',
        created_at INTEGER NOT NULL)");
    // Pedido nº 273 (dono, 26/12): conta do dono/teste pelo celular
    // 85991886568 — coluna is_test em bancos já existentes.
    $cols = $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC);
    if (!in_array('is_test', array_column($cols, 'name'), true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN is_test INTEGER DEFAULT 0");
    }
    // Marca a conta já criada com esse celular como conta do dono/teste.
    // NÃO cria conta e NÃO mexe na senha: se a conta ainda não existir, a
    // marcação também vale pelo número em is_owner_test()/registro.
    $pdo->prepare("UPDATE users SET is_test=1 WHERE phone=? AND COALESCE(is_test,0)<>1")
        ->execute(['85991886568']);
    // Nº 331 (dono, 27/12): BASE DE CONTATOS PERMANENTE — TODO WhatsApp
    // cadastrado no site fica guardado AQUI pra sempre, mesmo se a
    // assinatura vencer: é a base que o dono vai usar no futuro pra
    // marketing. Tabela PRÓPRIA (contacts), separada da conta: nada
    // apaga linha dela (vencimento, logout e troca de senha não tocam
    // nela) e o cadastro é único por número (UNIQUE), sem duplicar.
    // Origem do cadastro: 'login' (página de login/entrar.php); a
    // origem 'conversa' só existe em cadastros antigos, de antes do nº 369.
    $pdo->exec("CREATE TABLE IF NOT EXISTS contacts (
        id INTEGER PRIMARY KEY AUTOINCREMENT, phone TEXT UNIQUE NOT NULL,
        user_id INTEGER DEFAULT 0, origin TEXT DEFAULT '',
        first_at INTEGER NOT NULL, last_at INTEGER NOT NULL)");
    // Preenchimento retroativo idempotente: conta que já existia antes
    // desta base entra nela uma vez (INSERT OR IGNORE pelo UNIQUE do
    // número), com origem genérica 'cadastro' — a origem precisa
    // (conversa/login) só existe pros cadastros novos, gravada na hora
    // por contact_save(). Conta do dono (e-mail) e conta de teste do
    // dono NÃO entram: não são contatos de marketing.
    $pdo->exec("INSERT OR IGNORE INTO contacts (phone, user_id, origin, first_at, last_at)
        SELECT phone, id, 'cadastro', created_at, created_at FROM users
        WHERE COALESCE(is_owner,0)=0 AND COALESCE(is_test,0)=0
          AND phone<>'85991886568' AND phone GLOB '[0-9]*' AND length(phone) BETWEEN 10 AND 13");
    $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
        token_hash TEXT NOT NULL, expires INTEGER NOT NULL)");
    // Nº 369 (dono, 28/12): FIM DO BATE-PAPO do site — a conversa agora
    // é só no WhatsApp do assinante. As tabelas do chat (mensagens
    // guardadas, estado, ensinamentos, avaliações, simulador e links
    // de entrada pela conversa) são APAGADAS na abertura do banco:
    // some a conversa, NUNCA a conta/cadastro nem a assinatura.
    foreach (['chat_messages','chat_state','chat_teachings','chat_feedback','chat_sim_messages','chat_sim_feedback','chat_login_links'] as $drop369) { try { $pdo->exec("DROP TABLE IF EXISTS " . $drop369); } catch (Throwable $ex) {} }
    try { $pdo->exec("DELETE FROM settings WHERE k IN ('chat_enabled','chat_tone','chat_preview_file','chat_preview2_file')"); } catch (Throwable $ex) {}
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        phone TEXT PRIMARY KEY, tries INTEGER DEFAULT 0, locked_until INTEGER DEFAULT 0)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS plans (
        id INTEGER PRIMARY KEY AUTOINCREMENT, label TEXT NOT NULL,
        days INTEGER NOT NULL, price_cents INTEGER NOT NULL, active INTEGER DEFAULT 1)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, -- photo|video
        file TEXT NOT NULL, thumb TEXT DEFAULT '', caption TEXT DEFAULT '',
        locked INTEGER DEFAULT 1, created_at INTEGER NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT, uniq TEXT UNIQUE NOT NULL,
        user_id INTEGER NOT NULL, plan_id INTEGER NOT NULL,
        amount_cents INTEGER NOT NULL, status TEXT DEFAULT 'pending', -- pending|paid
        provider_ref TEXT DEFAULT '', created_at INTEGER NOT NULL, paid_at INTEGER DEFAULT 0)");
    // Nº 319 (dono, 27/12): cobrança LivePix criada pela API, por pedido —
    // provider_id = id da cobrança na API e checkout_url = endereço DESSA
    // cobrança (valor travado). Bancos já existentes ganham as colunas.
    $ocols = $pdo->query("PRAGMA table_info(orders)")->fetchAll(PDO::FETCH_ASSOC);
    $onames = array_column($ocols, 'name');
    if (!in_array('provider_id', $onames, true)) $pdo->exec("ALTER TABLE orders ADD COLUMN provider_id TEXT DEFAULT ''");
    if (!in_array('checkout_url', $onames, true)) $pdo->exec("ALTER TABLE orders ADD COLUMN checkout_url TEXT DEFAULT ''");
    // Nº 369: ai_events segue existindo (registro das autocorreções do
    // site); as tabelas chat_* foram removidas no bloco acima.
    $pdo->exec("CREATE TABLE IF NOT EXISTS ai_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL,
        detail TEXT DEFAULT '', created_at INTEGER NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pay_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT, msg TEXT NOT NULL, created_at INTEGER NOT NULL)");
    // Nº 323 (dono, 27/12): SININHO DO DONO de verdade — tabela DURÁVEL de
    // avisos (owner_notifications). Antes (nº 321) o sino só RESUMIA as
    // últimas vendas na hora de abrir o admin: cadastro novo não gerava
    // aviso nenhum e nada ficava guardado nem alimentava vigia nenhum.
    // Agora cada evento real grava UMA linha aqui (ref única = sem
    // duplicar): 'cadastro' (conta nova), 'assinatura' (pagamento de
    // plano confirmado) e 'exclusivo' (item pago). O sino lê desta tabela
    // (com contador de NÃO LIDOS pela marca owner_notif_seen_id) e o
    // vigia da Central (nº 249) consome a mesma tabela pelo canal
    // protegido vigia-notificacoes.php — uma fonte só, sem divergência.
    $pdo->exec("CREATE TABLE IF NOT EXISTS owner_notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL,
        title TEXT NOT NULL, body TEXT DEFAULT '',
        ref TEXT UNIQUE NOT NULL, created_at INTEGER NOT NULL)");
    // Chave do canal do vigia: gerada UMA vez, guardada SÓ no banco do
    // servidor (nunca no GitHub/chat); sem ela o canal responde 403.
    if (trim((string)$pdo->query("SELECT v FROM settings WHERE k='vigia_feed_key'")->fetchColumn()) === '') {
        $pdo->prepare("INSERT INTO settings (k,v) VALUES ('vigia_feed_key',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")
            ->execute([bin2hex(random_bytes(24))]);
    }
    // Nº 305 (dono, 27/12): MOVIMENTO REAL do site pro admin — visitas e
    // cliques no botão de comprar, contados pelo PRÓPRIO site (nada
    // estimado/inflado): site_stats guarda os totais por dia e
    // site_visit_days deduplica a visita (1 por visitante por dia).
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_stats (
        day TEXT PRIMARY KEY, visits INTEGER DEFAULT 0, buy_clicks INTEGER DEFAULT 0, checkout_views INTEGER DEFAULT 0)");
    // Nº 338 (dono, 27/12): FUNIL — bancos já existentes ganham a coluna
    // checkout_views (idas ao checkout) sem perder o histórico do nº 305.
    $scols338 = $pdo->query("PRAGMA table_info(site_stats)")->fetchAll(PDO::FETCH_ASSOC);
    if (!in_array('checkout_views', array_column($scols338, 'name'), true)) {
        $pdo->exec("ALTER TABLE site_stats ADD COLUMN checkout_views INTEGER DEFAULT 0");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_visit_days (
        day TEXT NOT NULL, visitor TEXT NOT NULL, PRIMARY KEY (day, visitor))");
    // Nº 338: dedup da ida ao checkout — 1 por pessoa (visitante) por dia,
    // mesma chave das visitas (dl_vid), pra etapa 2 contar PESSOAS.
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_checkout_days (
        day TEXT NOT NULL, visitor TEXT NOT NULL, PRIMARY KEY (day, visitor))");
    // Nº 377 (dono, 28/12): ENGAJAMENTO COMPLETO — contadores por dia e
    // por chave (k): 'view:<pagina>' (toda visualização de página, sem
    // dedup), 'entry' (entrada de verdade: primeira página de uma visita,
    // visita nova = 30 min sem atividade), 'imp:<onde>' (impressões de
    // publicação exibida) e 'click:<botao>' (cada clique, sem dedup).
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_engagement (
        day TEXT NOT NULL, k TEXT NOT NULL, n INTEGER DEFAULT 0, PRIMARY KEY (day, k))");
    // Nº 373 (dono, 28/12): PRESENTINHO — 30 segundos POR APARELHO no
    // total, guardados NO SISTEMA (nesta tabela, no banco do servidor),
    // NÃO por abertura da página: reabrir o link NÃO zera. A chave do
    // aparelho é o visitante do site (cookie dl_vid, hash SHA-256 aqui);
    // used_ms = tempo de foto revelada JÁ CONSUMIDO (soma de todas as
    // visitas); open_since = início (ms do servidor) de uma revelação
    // ainda aberta, liquidado no heartbeat/fim. Regra SILENCIOSA: nada
    // desta regra aparece em texto nenhum da página.
    $pdo->exec("CREATE TABLE IF NOT EXISTS gift_time (
        device TEXT PRIMARY KEY, used_ms INTEGER DEFAULT 0,
        open_since INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0)");
    // Pedido nº 274 (dono, 26/12): EXCLUSIVO pago à parte, por item.
    $pcols = $pdo->query("PRAGMA table_info(posts)")->fetchAll(PDO::FETCH_ASSOC);
    $pnames = array_column($pcols, 'name');
    if (!in_array('exclusive', $pnames, true)) $pdo->exec("ALTER TABLE posts ADD COLUMN exclusive INTEGER DEFAULT 0");
    if (!in_array('price_cents', $pnames, true)) $pdo->exec("ALTER TABLE posts ADD COLUMN price_cents INTEGER DEFAULT 0");
    // Nº 296 (dono, 26/12): CARROSSEL — fotos extras da publicação (JSON de nomes de arquivo); a primeira foto continua em file/thumb.
    if (!in_array('extra_files', $pnames, true)) $pdo->exec("ALTER TABLE posts ADD COLUMN extra_files TEXT DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS exclusive_purchases (
        id INTEGER PRIMARY KEY AUTOINCREMENT, uniq TEXT UNIQUE NOT NULL,
        user_id INTEGER NOT NULL, post_id INTEGER NOT NULL,
        amount_cents INTEGER NOT NULL, status TEXT DEFAULT 'pending',
        provider_ref TEXT DEFAULT '', created_at INTEGER NOT NULL, paid_at INTEGER DEFAULT 0)");
    // Nº 319: idem orders — cobrança da API por compra do Exclusivo.
    $xcols = $pdo->query("PRAGMA table_info(exclusive_purchases)")->fetchAll(PDO::FETCH_ASSOC);
    $xnames = array_column($xcols, 'name');
    if (!in_array('provider_id', $xnames, true)) $pdo->exec("ALTER TABLE exclusive_purchases ADD COLUMN provider_id TEXT DEFAULT ''");
    if (!in_array('checkout_url', $xnames, true)) $pdo->exec("ALTER TABLE exclusive_purchases ADD COLUMN checkout_url TEXT DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS reminders (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
        kind TEXT NOT NULL, sub_until INTEGER NOT NULL, status TEXT DEFAULT '',
        created_at INTEGER NOT NULL, UNIQUE(user_id, kind, sub_until))");
    // MODELO NOVO nº 270 (dono, 26/12): Pix AVULSO de 30 dias.
    // Migração única: garante o plano avulso e desativa os pacotes antigos de
    // assinatura. Quem já pagou NÃO perde nada: sub_until de ninguém muda aqui.
    // Nº 320 (dono, 27/12): o PREÇO não é fixo no código — quem manda é o
    // valor salvo pelo dono no ADMIN (plans.price_cents). Estas migrações
    // NUNCA sobrescrevem o preço de um plano que já existe; o valor da
    // semente abaixo é só o inicial de um banco novo, editável no admin.
    if ((string)$pdo->query("SELECT v FROM settings WHERE k='avulso270'")->fetchColumn() !== '1') {
        $st = $pdo->prepare("SELECT id FROM plans WHERE days=30 ORDER BY id LIMIT 1");
        $st->execute(); $pid = $st->fetchColumn();
        if ($pid) {
            $pdo->prepare("UPDATE plans SET label='30 dias', active=1 WHERE id=?")->execute([$pid]);
            $pdo->prepare("UPDATE plans SET active=0 WHERE id<>?")->execute([$pid]);
        } else {
            $pdo->prepare("INSERT INTO plans (label, days, price_cents, active) VALUES ('30 dias', 30, 1990, 1)")->execute();
            $pdo->prepare("UPDATE plans SET active=0 WHERE days<>30")->execute();
        }
        $pdo->prepare("INSERT INTO settings (k,v) VALUES ('avulso270','1') ON CONFLICT(k) DO UPDATE SET v='1'")->execute();
    }
    // MODELO nº 271 (dono, 26/12): PLANO ÚNICO, sem níveis nem pacotes
    // diferentes — 30 dias, fotos e vídeos curtos, preço do ADMIN (nº 320).
    // Migração própria (não depende da do nº 270): garante o plano único e
    // desativa qualquer outro, sem mexer no sub_until de quem já pagou e
    // sem tocar no preço que o dono salvou no admin.
    if ((string)$pdo->query("SELECT v FROM settings WHERE k='plano_unico271'")->fetchColumn() !== '1') {
        $st = $pdo->prepare("SELECT id FROM plans WHERE days=30 ORDER BY id LIMIT 1");
        $st->execute(); $pid = $st->fetchColumn();
        if ($pid) {
            $pdo->prepare("UPDATE plans SET label='30 dias', active=1 WHERE id=?")->execute([$pid]);
            $pdo->prepare("UPDATE plans SET active=0 WHERE id<>?")->execute([$pid]);
        } else {
            $pdo->prepare("INSERT INTO plans (label, days, price_cents, active) VALUES ('30 dias', 30, 1990, 1)")->execute();
            $pdo->prepare("UPDATE plans SET active=0 WHERE days<>30")->execute();
        }
        $pdo->prepare("INSERT INTO settings (k,v) VALUES ('plano_unico271','1') ON CONFLICT(k) DO UPDATE SET v='1'")->execute();
    }
    // Nº 326 (dono, 27/12) — REGRA PERMANENTE de preco: nenhuma migracao
    // muda price_cents de plano existente, nunca. O preco que vale e SEMPRE
    // o que o dono salvou no admin (plans.price_cents), lido na hora por
    // plan_price_txt()/plan_price_cents(). A migracao antiga que forcava um
    // valor foi REMOVIDA. Esta etapa so garante que existe um plano ativo,
    // sem tocar no preco nem nos dias dele.
    if ((string)$pdo->query("SELECT v FROM settings WHERE k='preco_admin_320'")->fetchColumn() !== '1') {
        $st = $pdo->prepare("SELECT id FROM plans ORDER BY id LIMIT 1");
        $st->execute(); $pid = $st->fetchColumn();
        if ($pid) {
            $pdo->prepare("UPDATE plans SET active=1 WHERE id=?")->execute([$pid]);
        } else {
            $pdo->prepare("INSERT INTO plans (label, days, price_cents, active) VALUES ('30 dias', 30, 1990, 1)")->execute();
        }
        $pdo->prepare("INSERT INTO settings (k,v) VALUES ('trava2990_319','1') ON CONFLICT(k) DO UPDATE SET v='1'")->execute();
        $pdo->prepare("INSERT INTO settings (k,v) VALUES ('preco_admin_320','1') ON CONFLICT(k) DO UPDATE SET v='1'")->execute();
    }
    // Plano inicial único (só entra se ainda não existir nenhum plano;
    // preço-semente inicial, editável no admin — nunca sobrescreve plano existente)
    if ((int)$pdo->query("SELECT COUNT(*) FROM plans")->fetchColumn() === 0) {
        $st = $pdo->prepare("INSERT INTO plans (label, days, price_cents, active) VALUES (?,?,?,1)");
        $st->execute(['30 dias', 30, 1990]);
    }
    // Nº 342: AUTOCORREÇÃO automática (limitada a 1x/hora, nunca derruba
    // a página: site_self_heal() captura tudo por dentro).
    try { site_self_heal(); } catch (Throwable $ex) {}
    return $pdo;
}
function setting(string $k, string $def = ''): string {
    $st = db()->prepare("SELECT v FROM settings WHERE k=?"); $st->execute([$k]);
    $v = $st->fetchColumn(); return $v === false ? $def : (string)$v;
}
function set_setting(string $k, string $v): void {
    db()->prepare("INSERT INTO settings (k,v) VALUES (?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$k, $v]);
}
// ---------- Registro de eventos do site (ai_events) ----------
// Usado pela autocorreção do site e pelas sincronizações pra deixar
// trilha do que aconteceu. Nº 369: a parte de aprendizado do chat saiu;
// o registro de eventos do SITE fica.
function ai_event(string $kind, string $detail = ''): void {
    try { db()->prepare("INSERT INTO ai_events (kind, detail, created_at) VALUES (?,?,?)")->execute([$kind, mb_substr($detail, 0, 900), time()]); } catch (Throwable $ex) {}
}
// ---------- Nº 342/369: AUTOCORREÇÃO DO SITE (sem chat) ----------
function site_self_heal(bool $force = false): array {
    static $running = false;
    if ($running) return [];
    $running = true;
    $fixes = [];
    try {
        if (!$force) {
            $last = (int)setting('self_heal_last', '0');
            if ($last > 0 && time() - $last < 3600) { $running = false; return []; }
        }
        $now = time();
        // 1) Pastas vivas existem (dado e uploads nunca somem num deploy).
        foreach ([__DIR__ . '/data', __DIR__ . '/uploads'] as $d) {
            if (!is_dir($d) && @mkdir($d, 0775, true)) $fixes[] = 'Recriei a pasta ' . basename($d) . ', que tinha sumido.';
        }
        // 2) Limpeza segura: tokens e links vencidos/usados não servem mais.
        $n = db()->exec("DELETE FROM remember_tokens WHERE expires<=$now");
        if ($n > 0) $fixes[] = "Limpei $n token(s) de 'manter conectado' vencidos.";
        $n = db()->exec("DELETE FROM login_attempts WHERE locked_until>0 AND locked_until<$now");
        if ($n > 0) $fixes[] = "Limpei $n trava(s) de login já vencidas.";
        // 3) Capa/foto de perfil apontando pra arquivo que não existe
        // mais: limpa a referência pra não quebrar a página.
        foreach (['avatar_file' => 'Foto de perfil', 'cover_file' => 'Capa'] as $k => $label) {
            $f = basename(trim(setting($k, '')));
            if ($f !== '' && $f !== '.' && $f !== '..' && !is_file(__DIR__ . '/uploads/' . $f)) {
                set_setting($k, '');
                $fixes[] = "$label apontava pra um arquivo que não existe mais; limpei a referência pra não quebrar a página.";
            }
        }
        // 4) Sem plano ativo, o site não vende: reativa o primeiro plano
        // (preço/dias DELE, do admin — nunca mexe no valor).
        if ((int)db()->query("SELECT COUNT(*) FROM plans WHERE active=1")->fetchColumn() === 0) {
            $pid = db()->query("SELECT id FROM plans ORDER BY id LIMIT 1")->fetchColumn();
            if ($pid) { db()->prepare("UPDATE plans SET active=1 WHERE id=?")->execute([(int)$pid]); $fixes[] = 'Nenhum plano estava ativo; reativei o plano existente (sem mexer no preço dele).'; }
        }
        // 4b) Nº 344: reconcilia pedidos pendentes recentes — se o Pix foi
        // pago mas o webhook não chegou/falhou, consulta a cobrança na API
        // e ativa a assinatura sozinha: nenhuma assinatura paga some.
        try {
            $pend = db()->query("SELECT * FROM orders WHERE status='pending' AND created_at>" . ($now - 7 * 86400) . " ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($pend as $po) if (reconcile_pending_order($po)) $fixes[] = 'Assinatura do pedido ' . $po['uniq'] . ' estava paga mas não tinha ativado (webhook não chegou); confirmei na API e ativei — já consta nos assinantes do admin.';
            // Nº 345: idem compras do Exclusivo — venda paga sem webhook
            // também reconcilia, pra contar no 'Vendido hoje' na hora.
            $pendX = db()->query("SELECT * FROM exclusive_purchases WHERE status='pending' AND created_at>" . ($now - 7 * 86400) . " ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($pendX as $px) if (reconcile_pending_exclusive($px)) $fixes[] = 'Compra do Exclusivo ' . $px['uniq'] . ' estava paga mas não tinha liberado (webhook não chegou); confirmei na API e liberei — já conta no Vendido hoje do admin.';
        } catch (Throwable $ex) {}
        // 4b2) Nº 365: o que a reconciliação comum NÃO liberou (ambiguidade
        // de pendentes do mesmo valor, nº 362/364) a liberação pelo
        // SERVIDOR resolve aqui, sem login do admin e sem esperar o dono:
        // diagnóstico por pedido + casamento por provider_id/reference/
        // horário + ativação única, com conferência na base.
        try {
            $rel365 = server_release365();
            foreach ($rel365['released'] as $r365) $fixes[] = 'Liberação pelo servidor (nº 365): ' . ($r365['type'] === 'assinatura' ? 'assinatura do pedido ' . $r365['uniq'] . ' liberada pra conta ' . ($r365['phone'] ?? '') . ' até ' . ($r365['sub_until_br'] ?? '') : 'compra do Exclusivo ' . $r365['uniq'] . ' liberada') . ' — pagamento confirmado na API oficial.';
        } catch (Throwable $ex) {}
        // 4c) Nº 366 (substitui o nº 358): Presentinho com as 2 últimas
        // imagens publicadas NO PRÓPRIO SITE (Postagens) — a
        // autocorreção horária também atualiza o par de fotos, pra
        // postagem nova entrar sozinha mesmo sem ninguém abrir a
        // página na hora. O Facebook não é mais a fonte.
        try {
            $before366 = trim(setting('presentinho_site_id1', '')) . '/' . trim(setting('presentinho_site_id2', ''));
            gift_site_sync();
            $after366 = trim(setting('presentinho_site_id1', '')) . '/' . trim(setting('presentinho_site_id2', ''));
            if ($before366 !== $after366 && $after366 !== '/') $fixes[] = 'Presentinho: atualizei as fotos pras duas últimas imagens publicadas no próprio site (Postagens).';
        } catch (Throwable $ex) {}
        // 5) Memória de eventos enxuta.
        $cnt = (int)db()->query("SELECT COUNT(*) FROM ai_events")->fetchColumn();
        if ($cnt > 2000) db()->exec("DELETE FROM ai_events WHERE id NOT IN (SELECT id FROM ai_events ORDER BY id DESC LIMIT 1000)");
        foreach ($fixes as $fx) ai_event('selfheal', $fx);
        set_setting('self_heal_last', (string)$now);
        set_setting('self_heal_last_fixes', $fixes ? implode(' ', $fixes) : '');
    } catch (Throwable $ex) {}
    $running = false;
    return $fixes;
}
// Pedido nº 285 (dono, 26/12): FORMATOS liga/desliga no site inteiro.
// Caixinhas no admin: VÍDEO (format_video_enabled) e IMAGEM/foto
// (format_photo_enabled), as duas começam MARCADAS (sem registro = ligado).
// Desmarcar só ESCONDE o formato de tudo que é público (perfil, abas,
// Exclusivo e media.php) na hora; nada é apagado e o conteúdo continua
// salvo e visível no admin. Marcar de novo traz o formato de volta.
function format_enabled(string $kind): bool {
    if ($kind === 'video') return setting('format_video_enabled', '1') !== '0';
    if ($kind === 'photo') return setting('format_photo_enabled', '1') !== '0';
    return true;
}
// ---------- Nº 358: PRESENTINHO SINCRONIZADO COM O FACEBOOK ----------
// Nº 366 (dono, 28/12): ESTA sincronização NÃO é mais a fonte do
// Presentinho — a fonte agora é o próprio site (gift_site_sync, abaixo).
// As funções fb_* ficam só como histórico/código dormente, sem uso
// pela página nem pelo admin.
// Regra do dono (28/12, ajusta o nº 357): as DUAS fotos da isca do
// Presentinho NÃO são mais fotos fixas escolhidas no admin. Elas são
// SEMPRE as DUAS ÚLTIMAS IMAGENS POSTADAS na Página dela no Facebook
// (Página "Débora Domingos"). Postou imagem nova na Página, o par do
// presentinho atualiza junto, sozinho, sem o dono mexer em nada.
// Como funciona: o site consulta a API oficial do Facebook (Graph API,
// endpoint de fotos enviadas da Página), pega as 2 fotos mais recentes,
// baixa e otimiza as duas pra uploads/ (fora do deploy, como capa/avatar)
// e guarda o par em settings (presentinho_fb_foto1/2 + id e data de cada
// postagem). A sincronização roda sozinha: na abertura da página do
// presentinho e do admin (com trava de 10 min entre consultas) e na
// autocorreção horária do site (site_self_heal). Se a consulta falhar
// (sem internet, token vencido), o par anterior CONTINUA valendo — a
// página nunca fica sem foto por causa de uma falha de sincronização.
// Antes da PRIMEIRA sincronização dar certo, valem as fotos antigas do
// nº 357 (presentinho_foto1/2), se existirem, só como reserva.
// O TOKEN da Página é segredo: vive SÓ no servidor — no config.php
// (fb_page_token) OU no banco do servidor, salvo pelo dono no admin
// (Páginas > Página Presentinho) — nunca no GitHub nem no chat, no
// mesmo padrão das chaves do LivePix (nº 325/327, mascarado em tela).
function fb_page_id(): string {
    $v = trim((string)(cfg()['fb_page_id'] ?? ''));
    if ($v === '') $v = trim(setting('fb_page_id', ''));
    // Página "Débora Domingos" (identificador PÚBLICO da Página).
    return $v !== '' ? $v : '1547709505092778';
}
function fb_page_token(): string {
    $v = trim((string)(cfg()['fb_page_token'] ?? ''));
    return $v !== '' ? $v : trim(setting('fb_page_token', ''));
}
function fb_configured(): bool { return fb_page_token() !== ''; }
function fb_http_get(string $url): array {
    // Devolve [codigoHttp, corpo]. Mesmo transporte do livepix_http.
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; DeboraLinsSite/1.0)']);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return [$code, $res === false ? '' : (string)$res];
    }
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 20, 'ignore_errors' => true,
        'header' => "User-Agent: Mozilla/5.0 (compatible; DeboraLinsSite/1.0)\r\n"]]);
    $res = @file_get_contents($url, false, $ctx); $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) $code = (int)$mm[1];
    return [$code, $res === false ? '' : (string)$res];
}
// Par EFETIVO do presentinho (já sincronizado), sem disparar consulta:
// [['file'=>..., 'date'=>ts, 'id'=>...], [...]] — slot vazio vem com
// file '' e, sem sincronização ainda, cai pra foto antiga do nº 357.
function gift_fb_pair(): array {
    $out = [];
    foreach ([1, 2] as $i) {
        $f = trim(setting('presentinho_fb_foto' . $i, ''));
        if ($f !== '' && !is_file(__DIR__ . '/uploads/' . basename($f))) $f = '';
        if ($f === '') { // reserva pré-primeira-sincronização (nº 357)
            $old = trim(setting('presentinho_foto' . $i, ''));
            if ($old !== '' && is_file(__DIR__ . '/uploads/' . basename($old))) {
                $out[] = ['file' => basename($old), 'date' => (int)@filemtime(__DIR__ . '/uploads/' . basename($old)), 'id' => '', 'fb' => false];
                continue;
            }
        }
        $out[] = ['file' => $f !== '' ? basename($f) : '', 'date' => (int)setting('presentinho_fb_date' . $i, '0'),
                  'id' => trim(setting('presentinho_fb_id' . $i, '')), 'fb' => $f !== ''];
    }
    // Nº 363 (dono, 28/12, URGENTE): BUG — o Presentinho abria SEM foto
    // nenhuma (cartões vazios "Foto chegando", sem imagem e sem botão),
    // então tocar não revelava nada. Causa: a sincronização com o
    // Facebook não gravou par nenhum no servidor (sem token válido /
    // download externo falhando) e NÃO havia reserva local — a página
    // ficava vazia. Correção: slot vazio é preenchido com foto PÚBLICA
    // e LOCAL do próprio site (capa, depois avatar — arquivos reais em
    // uploads/, nunca link externo do Facebook que expira/bloqueia),
    // sem repetir a foto do outro slot. Quando a sincronização do
    // Facebook voltar a gravar o par, ele tem prioridade (slots acima).
    $used363 = [];
    foreach ($out as $o363) if (($o363['file'] ?? '') !== '') $used363[] = $o363['file'];
    foreach ($out as $k363 => $o363) {
        if (($o363['file'] ?? '') !== '') continue;
        foreach (['cover_file', 'avatar_file'] as $key363) {
            $cand363 = trim(setting($key363, ''));
            if ($cand363 === '') continue;
            $base363 = basename($cand363);
            if (in_array($base363, $used363, true)) continue;
            if (!is_file(__DIR__ . '/uploads/' . $base363)) continue;
            $out[$k363] = ['file' => $base363, 'date' => (int)@filemtime(__DIR__ . '/uploads/' . $base363), 'id' => '', 'fb' => false];
            $used363[] = $base363;
            break;
        }
    }
    return $out;
}
// Sincroniza o par com as 2 últimas imagens da Página. $force ignora a
// trava de 10 min (botão "Sincronizar agora" do admin). Nunca lança
// erro: devolve o par efetivo e registra o resultado em settings
// (presentinho_fb_status / _error / _last_sync) pro admin acompanhar.
function gift_fb_sync(bool $force = false): array {
    try {
        $last = (int)setting('presentinho_fb_last_try', '0');
        if (!$force && $last > 0 && time() - $last < 600) return gift_fb_pair();
        if (!fb_configured()) {
            set_setting('presentinho_fb_status', 'sem_token');
            return gift_fb_pair();
        }
        set_setting('presentinho_fb_last_try', (string)time());
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode(fb_page_id())
             . '/photos?type=uploaded&fields=id,created_time,images&limit=10&access_token='
             . rawurlencode(fb_page_token());
        [$code, $body] = fb_http_get($url);
        $j = json_decode($body, true);
        if ($code !== 200 || !is_array($j) || !isset($j['data']) || !is_array($j['data'])) {
            $err = is_array($j) && isset($j['error']['message']) ? (string)$j['error']['message'] : ('HTTP ' . $code);
            set_setting('presentinho_fb_status', 'erro');
            set_setting('presentinho_fb_error', mb_substr($err, 0, 300));
            ai_event('presentinho_fb', 'Sincronização com o Facebook falhou (' . $err . '); o par anterior continua valendo.');
            return gift_fb_pair();
        }
        $photos = $j['data'];
        // Mais recente primeiro, SEMPRE pela data da postagem.
        usort($photos, fn($a, $b) => strcmp((string)($b['created_time'] ?? ''), (string)($a['created_time'] ?? '')));
        $photos = array_slice($photos, 0, 2);
        if (count($photos) < 2) {
            set_setting('presentinho_fb_status', 'poucas_fotos');
            set_setting('presentinho_fb_error', 'A Página tem ' . count($photos) . ' imagem(ns) postada(s) — o presentinho precisa de 2.');
            return gift_fb_pair();
        }
        if (!is_dir(__DIR__ . '/uploads')) @mkdir(__DIR__ . '/uploads', 0775, true);
        foreach ($photos as $idx => $ph) {
            $i = $idx + 1;
            $pid = (string)($ph['id'] ?? '');
            $ts = isset($ph['created_time']) ? (int)strtotime((string)$ph['created_time']) : 0;
            $curFile = trim(setting('presentinho_fb_foto' . $i, ''));
            if ($pid !== '' && $pid === trim(setting('presentinho_fb_id' . $i, '')) && $curFile !== '' && is_file(__DIR__ . '/uploads/' . basename($curFile))) {
                if ($ts > 0) set_setting('presentinho_fb_date' . $i, (string)$ts);
                continue; // já é essa foto: nada pra baixar de novo
            }
            // Maior versão da imagem (a original postada).
            $src = ''; $best = -1;
            foreach ((array)($ph['images'] ?? []) as $im) {
                $w = (int)($im['width'] ?? 0);
                if (!empty($im['source']) && $w >= $best) { $best = $w; $src = (string)$im['source']; }
            }
            if ($src === '') continue;
            [$dcode, $bin] = fb_http_get($src);
            // Nº 363: o link externo do Facebook pode vir bloqueado/expirado
            // ou devolver página de erro em vez da foto — só aceita se o
            // conteúdo baixado for IMAGEM de verdade; senão ignora este
            // slot (vale a reserva local de gift_fb_pair) em vez de gravar
            // arquivo quebrado que a página não consegue revelar.
            if ($dcode !== 200 || $bin === '' || strlen($bin) > 20 * 1024 * 1024) continue;
            if (@getimagesizefromstring($bin) === false) continue;
            $tmp = tempnam(__DIR__ . '/data', 'fbgift');
            if ($tmp === false) continue;
            file_put_contents($tmp, $bin);
            $saved = optimize_image($tmp, __DIR__ . '/uploads/presentinho-fb-' . $i, 900, 1200);
            @unlink($tmp);
            if ($saved && is_file(__DIR__ . '/uploads/' . basename($saved))) {
                set_setting('presentinho_fb_foto' . $i, basename($saved));
                set_setting('presentinho_fb_id' . $i, $pid);
                if ($ts > 0) set_setting('presentinho_fb_date' . $i, (string)$ts);
            }
        }
        set_setting('presentinho_fb_status', 'ok');
        set_setting('presentinho_fb_error', '');
        set_setting('presentinho_fb_last_sync', (string)time());
    } catch (Throwable $ex) {}
    return gift_fb_pair();
}
// ---------- Nº 366: PRESENTINHO COM AS 2 ÚLTIMAS IMAGENS DO PRÓPRIO SITE ----------
// Correção do dono (28/12, SUBSTITUI a fonte do nº 358): as duas fotos
// do Presentinho são as DUAS ÚLTIMAS IMAGENS PUBLICADAS NO PRÓPRIO SITE
// — o conteúdo das Postagens do admin (tabela posts, kind='photo') —
// e NÃO mais as da Página do Facebook. A sincronização com o Facebook
// (gift_fb_sync, nº 358) DEIXA de ser a fonte do Presentinho.
// Ordem: postagem mais recente primeiro (created_at DESC, id DESC);
// dentro de um carrossel, vale a ordem de publicação (foto principal,
// depois as extras de extra_files). Os arquivos originais das postagens
// ficam protegidos em data/media/ (só media.php serve, com assinatura);
// por isso a sincronização COPIA as 2 imagens do par pra uploads/
// (presentinho-site-1/2.webp, otimizadas — arquivos locais públicos do
// site, como capa/avatar), que é de onde a página do Presentinho lê.
// Postou foto nova no site, o par atualiza sozinho: a sincronização
// roda na abertura do Presentinho e do admin e na autocorreção
// horária, e só recopia quando a imagem de origem muda. Se o site
// ainda não tiver 2 fotos publicadas, vale a reserva local do nº 363
// (foto antiga do nº 357, capa e avatar, sem repetir) pra página
// nunca abrir vazia.
function gift_site_candidates(): array {
    $out = [];
    try {
        if (!format_enabled('photo')) return $out;
        // Itens do EXCLUSIVO (pagos à parte, nº 274) NÃO entram: são
        // vendidos separadamente e nunca viram isca gratuita — o par é
        // das fotos do feed das Postagens (livres ou bloqueadas).
        $rows = db()->query("SELECT * FROM posts WHERE kind='photo' AND COALESCE(exclusive,0)=0 ORDER BY created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $files = [(string)($r['file'] ?? '')];
            $extra = json_decode((string)($r['extra_files'] ?? ''), true);
            if (is_array($extra)) foreach ($extra as $xf) $files[] = (string)$xf;
            foreach ($files as $fi => $f) {
                $b = basename(trim($f));
                if ($b === '' || !is_file(__DIR__ . '/data/media/' . $b)) continue;
                $out[] = ['src' => $b, 'date' => (int)($r['created_at'] ?? 0),
                          'id' => (int)$r['id'] . ':' . $fi, 'post_id' => (int)$r['id']];
                if (count($out) >= 2) return $out;
            }
        }
    } catch (Throwable $ex) {}
    return $out;
}
// Par EFETIVO (em uploads/) a partir das cópias já sincronizadas,
// com a reserva local do nº 363 pros lugares ainda vazios.
function gift_site_pair(): array {
    $out = [];
    foreach ([1, 2] as $i) {
        $f = trim(setting('presentinho_site_foto' . $i, ''));
        if ($f !== '' && !is_file(__DIR__ . '/uploads/' . basename($f))) $f = '';
        $out[] = ['file' => $f !== '' ? basename($f) : '', 'date' => (int)setting('presentinho_site_date' . $i, '0'),
                  'id' => trim(setting('presentinho_site_id' . $i, '')), 'site' => $f !== '',
                  'v' => $f !== '' ? (int)@filemtime(__DIR__ . '/uploads/' . basename($f)) : 0];
    }
    $used = [];
    foreach ($out as $o) if (($o['file'] ?? '') !== '') $used[] = $o['file'];
    foreach ($out as $k => $o) {
        if (($o['file'] ?? '') !== '') continue;
        $cands = [];
        $old = trim(setting('presentinho_foto' . ($k + 1), ''));
        if ($old !== '') $cands[] = $old;
        foreach (['cover_file', 'avatar_file'] as $key) $cands[] = trim(setting($key, ''));
        foreach ($cands as $cand) {
            if ($cand === '') continue;
            $base = basename($cand);
            if (in_array($base, $used, true) || !is_file(__DIR__ . '/uploads/' . $base)) continue;
            $out[$k] = ['file' => $base, 'date' => (int)@filemtime(__DIR__ . '/uploads/' . $base), 'id' => '', 'site' => false,
                        'v' => (int)@filemtime(__DIR__ . '/uploads/' . $base)];
            $used[] = $base;
            break;
        }
    }
    return $out;
}
// Sincroniza o par com as 2 últimas imagens publicadas NO SITE:
// copia pra uploads/ só o que mudou e registra o estado em settings
// (presentinho_site_status / _error / _last_sync) pro admin acompanhar.
function gift_site_sync(): array {
    try {
        $cands = gift_site_candidates();
        if (!is_dir(__DIR__ . '/uploads')) @mkdir(__DIR__ . '/uploads', 0775, true);
        foreach ([1, 2] as $i) {
            $c = $cands[$i - 1] ?? null;
            if (!$c) { // postagem apagada/sem foto suficiente: limpa o lugar
                set_setting('presentinho_site_foto' . $i, '');
                set_setting('presentinho_site_src' . $i, '');
                set_setting('presentinho_site_id' . $i, '');
                set_setting('presentinho_site_date' . $i, '0');
                continue;
            }
            $curSrc = trim(setting('presentinho_site_src' . $i, ''));
            $curFile = trim(setting('presentinho_site_foto' . $i, ''));
            if ($curSrc === $c['src'] && $curFile !== '' && is_file(__DIR__ . '/uploads/' . basename($curFile))) {
                set_setting('presentinho_site_date' . $i, (string)$c['date']);
                set_setting('presentinho_site_id' . $i, $c['id']);
                continue; // já é essa imagem: nada pra copiar de novo
            }
            $saved = optimize_image(__DIR__ . '/data/media/' . $c['src'], __DIR__ . '/uploads/presentinho-site-' . $i, 900, 1200);
            if ($saved && is_file(__DIR__ . '/uploads/' . basename($saved))) {
                set_setting('presentinho_site_foto' . $i, basename($saved));
                set_setting('presentinho_site_src' . $i, $c['src']);
                set_setting('presentinho_site_id' . $i, $c['id']);
                set_setting('presentinho_site_date' . $i, (string)$c['date']);
            }
        }
        if (count($cands) >= 2) { set_setting('presentinho_site_status', 'ok'); set_setting('presentinho_site_error', ''); }
        elseif (count($cands) === 1) { set_setting('presentinho_site_status', 'poucas_fotos'); set_setting('presentinho_site_error', 'O site tem só 1 foto publicada nas Postagens — o Presentinho precisa de 2.'); }
        else { set_setting('presentinho_site_status', 'sem_fotos'); set_setting('presentinho_site_error', 'Nenhuma foto publicada nas Postagens do site ainda.'); }
        set_setting('presentinho_site_last_sync', (string)time());
    } catch (Throwable $ex) {}
    return gift_site_pair();
}
// ---------- Nº 373: PRESENTINHO — 30s POR APARELHO, NO SISTEMA ----------
// Limite TOTAL por aparelho: 30.000 ms de foto revelada, somando TODAS
// as aberturas do link. O relógio de verdade é o do SERVIDOR: begin
// abre a contagem, tick (heartbeat) liquida o trecho decorrido e stop
// liquida e fecha. O JS da página só exibe o restante que o servidor
// devolve — recarregar, fechar e reabrir NÃO devolve tempo nenhum.
// Conta do dono e conta de teste do dono não consomem (mesma trava dos
// contadores do nº 305: não são visitantes do funil).
define('GIFT_LIMIT_MS', 30000);
function gift_device_key(): string {
    return hash('sha256', stats_visitor_key());
}
function gift_time_exempt(): bool {
    try {
        $u = current_user();
        return $u && (is_owner($u) || is_owner_test($u));
    } catch (Throwable $ex) { return false; }
}
function gift_time_row(): array {
    db()->exec("CREATE TABLE IF NOT EXISTS gift_time (
        device TEXT PRIMARY KEY, used_ms INTEGER DEFAULT 0,
        open_since INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0)");
    $dev = gift_device_key();
    $st = db()->prepare("SELECT used_ms, open_since FROM gift_time WHERE device=?");
    $st->execute([$dev]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        db()->prepare("INSERT OR IGNORE INTO gift_time (device, used_ms, open_since, updated_at) VALUES (?,0,0,?)")
            ->execute([$dev, time()]);
        $r = ['used_ms' => 0, 'open_since' => 0];
    }
    return ['device' => $dev, 'used_ms' => (int)$r['used_ms'], 'open_since' => (int)$r['open_since']];
}
// Liquida o trecho de uma revelação aberta usando o relógio do
// servidor e devolve o estado atual. $keepOpen=true mantém a contagem
// aberta a partir de agora (heartbeat); false fecha a contagem.
function gift_time_settle(bool $keepOpen): array {
    if (gift_time_exempt()) return ['used_ms' => 0, 'remaining_ms' => GIFT_LIMIT_MS, 'locked' => false];
    $row = gift_time_row();
    $nowMs = (int)floor(microtime(true) * 1000);
    $used = $row['used_ms'];
    if ($row['open_since'] > 0) {
        $elapsed = $nowMs - $row['open_since'];
        if ($elapsed < 0) $elapsed = 0;
        $room = GIFT_LIMIT_MS - $used;
        if ($elapsed > $room) $elapsed = max(0, $room);
        $used += $elapsed;
    }
    $remaining = max(0, GIFT_LIMIT_MS - $used);
    $open = ($keepOpen && $remaining > 0) ? $nowMs : 0;
    db()->prepare("UPDATE gift_time SET used_ms=?, open_since=?, updated_at=? WHERE device=?")
        ->execute([$used, $open, time(), $row['device']]);
    return ['used_ms' => $used, 'remaining_ms' => $remaining, 'locked' => $remaining <= 0];
}
function gift_time_state(): array {
    // Leitura pra renderizar a página: liquida uma revelação que tenha
    // ficado aberta (aba fechada sem avisar) antes de dizer o restante.
    return gift_time_settle(false);
}
function gift_time_begin(): array { return gift_time_settle(true); }
function gift_time_tick(): array { return gift_time_settle(true); }
function gift_time_stop(): array { return gift_time_settle(false); }

// ---------- Nº 305: visitas e cliques no botão de comprar (REAIS) ----------
// Visita = 1 por visitante (cookie persistente dl_vid) por DIA, contada
// nas páginas públicas (conversa, perfil, assinar e item exclusivo), em
// pedido GET. Dono/conta de teste e robôs NÃO contam. Clique em comprar =
// cada toque num botão/link de comprar marcado com data-buy (perfil
// Assinar, Liberar item, Renovar, Pagar com Pix, botão de compra do chat),
// enviado por beacon pra track.php — cada clique conta 1, sem dedup.
function stats_visitor_key(): string {
    start_session();
    $k = '';
    if (!empty($_COOKIE['dl_vid']) && preg_match('/^[a-f0-9]{32,64}$/', (string)$_COOKIE['dl_vid'])) $k = (string)$_COOKIE['dl_vid'];
    if ($k === '') $k = bin2hex(random_bytes(32));
    if ((string)($_COOKIE['dl_vid'] ?? '') !== $k) {
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie('dl_vid', $k, ['expires' => time() + 60*60*24*365, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        }
        $_COOKIE['dl_vid'] = $k;
    }
    return $k;
}
function stats_is_bot(): bool {
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') return true;
    foreach (['bot', 'crawler', 'spider', 'curl', 'wget', 'python-requests', 'headless', 'facebookexternalhit', 'preview'] as $b) {
        if (str_contains($ua, $b)) return true;
    }
    return false;
}
function track_visit(): void {
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || stats_is_bot()) return;
        $u = current_user();
        if ($u && (is_owner($u) || is_owner_test($u))) return;
        $day = date('Y-m-d');
        $st = db()->prepare("INSERT OR IGNORE INTO site_visit_days (day, visitor) VALUES (?,?)");
        $st->execute([$day, stats_visitor_key()]);
        if ($st->rowCount() > 0) {
            db()->prepare("INSERT INTO site_stats (day, visits, buy_clicks) VALUES (?,1,0) ON CONFLICT(day) DO UPDATE SET visits=visits+1")->execute([$day]);
        }
    } catch (Throwable $ex) {}
}
function track_buy_click(): void {
    try {
        if (stats_is_bot()) return;
        $u = current_user();
        if ($u && (is_owner($u) || is_owner_test($u))) return;
        db()->prepare("INSERT INTO site_stats (day, visits, buy_clicks) VALUES (?,0,1) ON CONFLICT(day) DO UPDATE SET buy_clicks=buy_clicks+1")->execute([date('Y-m-d')]);
    } catch (Throwable $ex) {}
}
// ---------- Nº 377: ENGAJAMENTO COMPLETO + correção da subcontagem ----------
// O que estava sendo PERDIDO antes do nº 377 (investigado a pedido do dono):
// (1) O PORTÃO DE IDADE (idade.php) não contava NADA: toda primeira
//     entrada do site passava por ele invisível, e quem desistia no
//     portão nunca aparecia no admin.
// (2) A "visita" era 1 por pessoa por DIA pro site inteiro: quem voltava
//     5x no dia, ou abria 6 páginas, contava 1 só. O painel da hospedagem
//     mostrava bem mais porque conta cada pedido (páginas, arquivos e
//     até robôs/prévias de link) — os dois números nunca iam bater.
// (3) Páginas SEM nenhum rastreio: entrar, confirmar pagamento, conta,
//     mídia e as institucionais não contavam visita nenhuma.
// (4) Clique só existia pro botão de comprar (data-buy): WhatsApp,
//     Assinar como intenção separada, "Vem ver tudo" do Presentinho,
//     navegação Postagens/Mídias/Exclusivo e o "Sim, tenho 18 anos"
//     não contavam.
// Correção: TODA página pública chama track_page('<pagina>'), que conta
// (a) a VISUALIZAÇÃO (toda abertura, sem dedup), (b) a ENTRADA quando é
// a primeira página de uma visita (cookie dl_last: 30 min sem atividade
// = visita nova) e (c) mantém a visita única/dia legada (nº 305) pros
// cartões antigos. Impressões de publicação: track_impressions().
// Cliques: qualquer elemento com data-track="nome" (ou data-buy) vai
// por beacon/fetch keepalive pra track.php?kind=<nome> (lista fechada).
function eng_bump(string $k, int $n = 1): void {
    if ($n <= 0) return;
    try {
        db()->prepare("INSERT INTO site_engagement (day, k, n) VALUES (?,?,?) ON CONFLICT(day,k) DO UPDATE SET n=n+excluded.n")
            ->execute([date('Y-m-d'), $k, $n]);
    } catch (Throwable $ex) {}
}
function eng_stats_blocked(): bool {
    if (stats_is_bot()) return true;
    try { $u = current_user(); if ($u && (is_owner($u) || is_owner_test($u))) return true; } catch (Throwable $ex) {}
    return false;
}
function track_page(string $page): void {
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || eng_stats_blocked()) return;
        eng_bump('view:' . $page);
        eng_bump('view:all');
        // Entrada = primeira página de uma visita nova (30 min parado).
        $last = (int)($_COOKIE['dl_last'] ?? 0);
        $now = time();
        if ($last <= 0 || ($now - $last) > 1800) {
            eng_bump('entry:' . $page);
            eng_bump('entry:all');
        }
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie('dl_last', (string)$now, ['expires' => $now + 60*60*24*365, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        }
        $_COOKIE['dl_last'] = (string)$now;
    } catch (Throwable $ex) {}
}
function track_impressions(string $where, int $n): void {
    if ($n <= 0 || eng_stats_blocked()) return;
    eng_bump('imp:' . $where, $n);
    eng_bump('imp:all', $n);
}
// Cliques nomeados (nº 377): lista FECHADA de botões que o admin mostra.
// 'buy' mantém o contador legado do nº 305 (site_stats.buy_clicks).
function track_click_kind(string $kind): void {
    $allowed = ['buy', 'assinar', 'whatsapp', 'presentinho', 'revelar', 'nav_postagens', 'nav_midias', 'nav_exclusivo', 'entrar', 'idade_sim', 'ver_perfil'];
    if (!in_array($kind, $allowed, true)) return;
    try {
        if (eng_stats_blocked()) return;
        eng_bump('click:' . $kind);
        eng_bump('click:all');
        if ($kind === 'buy') track_buy_click();
    } catch (Throwable $ex) {}
}
function engagement_numbers(): array {
    $today = date('Y-m-d');
    $out = [];
    $keys = ['entry:all', 'view:all', 'imp:all', 'click:all', 'click:assinar', 'click:whatsapp', 'click:buy',
             'click:presentinho', 'click:revelar', 'click:entrar', 'click:idade_sim', 'click:nav_postagens', 'click:nav_midias', 'click:nav_exclusivo'];
    $q = db()->prepare("SELECT COALESCE(SUM(CASE WHEN day=? THEN n ELSE 0 END),0) AS t, COALESCE(SUM(n),0) AS tot FROM site_engagement WHERE k=?");
    foreach ($keys as $k) {
        $q->execute([$today, $k]);
        $r = $q->fetch(PDO::FETCH_ASSOC) ?: ['t' => 0, 'tot' => 0];
        $name = str_replace([':', '-'], '_', $k);
        $out['eng_' . $name . '_today'] = (int)$r['t'];
        $out['eng_' . $name . '_total'] = (int)$r['tot'];
    }
    // Visualizações por página (hoje e total), pras páginas nomeadas.
    $pages = ['perfil', 'idade', 'presentinho', 'assinar', 'postagens', 'midias', 'exclusivo', 'entrar', 'confirmar', 'conta', 'institucional'];
    $qp = db()->prepare("SELECT COALESCE(SUM(CASE WHEN day=? THEN n ELSE 0 END),0) AS t, COALESCE(SUM(n),0) AS tot FROM site_engagement WHERE k=?");
    $out['eng_pages'] = [];
    foreach ($pages as $p) {
        $qp->execute([$today, 'view:' . $p]);
        $r = $qp->fetch(PDO::FETCH_ASSOC) ?: ['t' => 0, 'tot' => 0];
        if ((int)$r['tot'] > 0 || (int)$r['t'] > 0) $out['eng_pages'][$p] = ['today' => (int)$r['t'], 'total' => (int)$r['tot']];
    }
    return $out;
}
function site_stats_numbers(): array {
    $today = date('Y-m-d');
    $st = db()->prepare("SELECT visits, buy_clicks FROM site_stats WHERE day=?"); $st->execute([$today]);
    $t = $st->fetch(PDO::FETCH_ASSOC) ?: ['visits' => 0, 'buy_clicks' => 0];
    $tot = db()->query("SELECT COALESCE(SUM(visits),0) AS v, COALESCE(SUM(buy_clicks),0) AS b FROM site_stats")->fetch(PDO::FETCH_ASSOC) ?: ['v' => 0, 'b' => 0];
    return ['visits_today' => (int)$t['visits'], 'visits_total' => (int)$tot['v'], 'buy_today' => (int)$t['buy_clicks'], 'buy_total' => (int)$tot['b']];
}
// ---------- Nº 338: FUNIL de compra (Análises do admin) ----------
// Etapa 2 — IDA AO CHECKOUT: a pessoa CHEGOU na página de pagar
// (assinar.php renderizada em GET, depois da porta +18). Contada no
// SERVIDOR, 1 por pessoa por dia (mesma chave de visitante das visitas,
// dl_vid): recarregar a página não infla. Dono/conta de teste e robôs
// NÃO contam, igual às visitas e aos cliques do nº 305.
function track_checkout_view(): void {
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || stats_is_bot()) return;
        $u = current_user();
        if ($u && (is_owner($u) || is_owner_test($u))) return;
        $day = date('Y-m-d');
        $st = db()->prepare("INSERT OR IGNORE INTO site_checkout_days (day, visitor) VALUES (?,?)");
        $st->execute([$day, stats_visitor_key()]);
        if ($st->rowCount() > 0) {
            db()->prepare("INSERT INTO site_stats (day, visits, buy_clicks, checkout_views) VALUES (?,0,0,1) ON CONFLICT(day) DO UPDATE SET checkout_views=checkout_views+1")->execute([$day]);
        }
    } catch (Throwable $ex) {}
}
// Funil completo, HOJE e TOTAL, só com números REAIS contados pelo site:
// 1) clicaram no botão de comprar (buy_clicks do nº 305, beacon data-buy);
// 2) foram pro checkout (checkout_views acima, a partir desta entrega —
//    antes dela não existia contagem, então o passado fica 0, sem inventar);
// 3) pagaram de verdade: pedidos de assinatura com status='paid'
//    (orders.paid_at), fora dono/conta de teste — mesma trava das vendas.
function funnel_numbers(): array {
    $today = date('Y-m-d');
    $st = db()->prepare("SELECT buy_clicks, checkout_views FROM site_stats WHERE day=?"); $st->execute([$today]);
    $t = $st->fetch(PDO::FETCH_ASSOC) ?: ['buy_clicks' => 0, 'checkout_views' => 0];
    $tot = db()->query("SELECT COALESCE(SUM(buy_clicks),0) AS b, COALESCE(SUM(checkout_views),0) AS c FROM site_stats")->fetch(PDO::FETCH_ASSOC) ?: ['b' => 0, 'c' => 0];
    $todayStart = (int)strtotime('today');
    $paidFilter = "o.status='paid' AND COALESCE(u.is_test,0)=0 AND u.phone<>'85991886568'";
    $paidToday = (int)db()->query("SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE $paidFilter AND o.paid_at>=$todayStart")->fetchColumn();
    $paidTotal = (int)db()->query("SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE $paidFilter")->fetchColumn();
    return [
        'buy_today' => (int)$t['buy_clicks'], 'buy_total' => (int)$tot['b'],
        'checkout_today' => (int)$t['checkout_views'], 'checkout_total' => (int)$tot['c'],
        'paid_today' => $paidToday, 'paid_total' => $paidTotal,
    ];
}
// ---------- Nº 353 (dono, 27/12): ADMIN SEMPRE ATUALIZADO, NA HORA ----------
// Regra permanente: NENHUM número do admin é congelado nem vem de cache.
// (1) Toda leitura é consulta NOVA ao banco no momento em que é pedida
// (site_stats_numbers/funnel_numbers já eram assim; esta função junta
// TODOS os números do painel numa foto única e fresca).
// (2) ANTES de somar, reconcilia as vendas pendentes recentes: pagamento
// confirmado no provedor com webhook atrasado entra na receita, nas
// vendas e no funil NESTE instante — não na virada do dia.
// (3) O admin pede esta foto sozinho a cada poucos segundos (endpoint
// ?live=1, só do dono, com cabeçalho no-store) e atualiza os cartões
// NO LUGAR, sem recarregar a página e sem tirar o dono da aba/rolagem.
// Vale pro funil, pros cartões da Visão geral, pras análises, pra
// receita, pros cadastros e pros contatos.
function admin_live_snapshot(): array {
    reconcile_recent_pending_sales();
    $nowT = time();
    $todayStart = (int)strtotime('today', $nowT);
    $yestStart = $todayStart - 86400;
    $monthStart = (int)strtotime(date('Y-m-01 00:00:00', $nowT));
    $testFilter = "COALESCE(u.is_test,0)=0 AND u.phone<>'85991886568'";
    $stats = site_stats_numbers();
    $funnel = funnel_numbers();
    $revSql = "SELECT (SELECT COALESCE(SUM(o.amount_cents),0) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND %s) + (SELECT COALESCE(SUM(x.amount_cents),0) FROM exclusive_purchases x JOIN users u ON u.id=x.user_id WHERE x.status='paid' AND %s)";
    $revTotal = (int)db()->query(sprintf($revSql, $testFilter, $testFilter))->fetchColumn();
    $revMonth = (int)db()->query(sprintf($revSql, "o.paid_at>=$monthStart AND $testFilter", "x.paid_at>=$monthStart AND $testFilter"))->fetchColumn();
    $revYest = (int)db()->query(sprintf($revSql, "o.paid_at>=$yestStart AND o.paid_at<$todayStart AND $testFilter", "x.paid_at>=$yestStart AND x.paid_at<$todayStart AND $testFilter"))->fetchColumn();
    $todayFilter = "COALESCE(u.is_owner,0)=0";
    $revTodayGross = (int)db()->query(sprintf($revSql, "o.paid_at>=$todayStart AND $todayFilter", "x.paid_at>=$todayStart AND $todayFilter"))->fetchColumn();
    $salesCount = (int)db()->query("SELECT (SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND $testFilter) + (SELECT COUNT(*) FROM exclusive_purchases x JOIN users u ON u.id=x.user_id WHERE x.status='paid' AND $testFilter)")->fetchColumn();
    $activeSubs = (int)db()->query("SELECT COUNT(*) FROM users WHERE is_owner=0 AND sub_until>$nowT")->fetchColumn();
    $expiring5 = (int)db()->query("SELECT COUNT(*) FROM users WHERE is_owner=0 AND sub_until>$nowT AND sub_until<=" . ($nowT + 5 * 86400))->fetchColumn();
    $regTotal = (int)db()->query("SELECT COUNT(*) FROM users WHERE is_owner=0")->fetchColumn();
    $regToday = (int)db()->query("SELECT COUNT(*) FROM users WHERE is_owner=0 AND created_at>=$todayStart")->fetchColumn();
    $contacts = contacts_list();
    $contactsTotal = count($contacts);
    $contactsSubs = count(array_filter($contacts, fn($c) => !empty($c['is_sub'])));
    $lastSales = db()->query("SELECT phone, label, amount_cents, paid_at FROM (
        SELECT u.phone AS phone, COALESCE(pl.label, u.plan_label, 'Assinatura') AS label, o.amount_cents AS amount_cents, o.paid_at AS paid_at
          FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN plans pl ON pl.id=o.plan_id
         WHERE o.status='paid' AND $testFilter
        UNION ALL
        SELECT u.phone, 'Item exclusivo', x.amount_cents, x.paid_at
          FROM exclusive_purchases x JOIN users u ON u.id=x.user_id
         WHERE x.status='paid' AND $testFilter
      ) ORDER BY paid_at DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
    $lastOut = [];
    foreach ($lastSales as $ls) $lastOut[] = ['phone' => (string)$ls['phone'], 'label' => (string)$ls['label'], 'amount' => money((int)$ls['amount_cents']), 'when' => date('d/m H:i', (int)$ls['paid_at'])];
    return [
        'ts' => $nowT, 'server_time' => date('H:i:s', $nowT),
        'visits_today' => $stats['visits_today'], 'visits_total' => $stats['visits_total'],
        'buy_today' => $stats['buy_today'], 'buy_total' => $stats['buy_total'],
        'funnel_buy_today' => $funnel['buy_today'], 'funnel_buy_total' => $funnel['buy_total'],
        'funnel_checkout_today' => $funnel['checkout_today'], 'funnel_checkout_total' => $funnel['checkout_total'],
        'funnel_paid_today' => $funnel['paid_today'], 'funnel_paid_total' => $funnel['paid_total'],
        'rev_month' => money($revMonth), 'rev_total' => money($revTotal),
        'rev_today_net' => money(net_after_livepix_cents($revTodayGross)), 'rev_yest' => money($revYest),
        'sales_count' => $salesCount, 'active_subs' => $activeSubs, 'expiring5' => $expiring5,
        'reg_today' => $regToday, 'reg_total' => $regTotal,
        'contacts_total' => $contactsTotal, 'contacts_subs' => $contactsSubs, 'contacts_nonsubs' => $contactsTotal - $contactsSubs,
        'notif_unread' => owner_notifications_unread(),
        'last_sales' => $lastOut,
    ] + engagement_numbers(); // nº 377: engajamento completo ao vivo (eng_*)
}
function pay_log(string $msg): void {
    db()->prepare("INSERT INTO pay_log (msg, created_at) VALUES (?,?)")->execute([$msg, time()]);
}

// ---------- Nº 323: avisos do dono (sininho + vigia da Central nº 249) ----------
// Grava um aviso durável pro dono. $ref é ÚNICO: repetir a chamada com a
// mesma ref NÃO duplica (webhook/polling podem confirmar o mesmo evento
// mais de uma vez). Conta do dono e conta de teste NUNCA geram aviso
// (não são inscrito de verdade). Falha aqui nunca derruba o fluxo
// principal (cadastro/pagamento): o aviso é consequência, não pré-condição.
function owner_notify(string $kind, string $title, string $body, string $ref): void {
    try {
        db()->prepare("INSERT OR IGNORE INTO owner_notifications (kind, title, body, ref, created_at) VALUES (?,?,?,?,?)")
            ->execute([$kind, $title, $body, $ref, time()]);
    } catch (Throwable $ex) {}
}
function owner_notify_user(array $u, string $kind, string $title, string $body, string $ref): void {
    if (!$u || (int)($u['is_owner'] ?? 0) === 1 || is_owner_test($u)) return;
    owner_notify($kind, $title, $body, $ref);
}
// Cadastro novo (criação de conta em entrar.php). Quem = celular da conta
// (é o identificador que o site guarda; o site não pede nome).
function notify_new_registration(array $u): void {
    owner_notify_user($u, 'cadastro',
        'Novo inscrito no site',
        (string)($u['phone'] ?? '') . ' criou uma conta em ' . date('d/m/Y H:i', (int)($u['created_at'] ?? time())) . '.',
        'cadastro:user:' . (int)($u['id'] ?? 0));
}
// ---------- Nº 331: base de contatos permanente (WhatsApp) ----------
// Guarda (ou atualiza) um WhatsApp na base de contatos. Chamado na
// CRIAÇÃO da conta: página de login (entrar.php, origin='login').
// (A origem 'conversa' só existe em cadastros antigos, de antes do nº 369.)
// Idempotente: número repetido NÃO duplica — atualiza conta/última vez
// e PRESERVA a origem primeira (foi lá que o cadastro nasceu). Nunca
// apaga: contato fica pra sempre, mesmo com a assinatura vencida.
function contact_save(string $phoneRaw, string $origin, int $userId = 0): void {
    try {
        $phone = preg_replace('/\D/', '', $phoneRaw);
        if (strlen($phone) < 10 || strlen($phone) > 13) return;
        if ($phone === '85991886568') return; // conta de teste do dono: fora da base de marketing
        if (!in_array($origin, ['conversa', 'login'], true)) $origin = 'cadastro';
        $now = time();
        db()->prepare("INSERT INTO contacts (phone, user_id, origin, first_at, last_at) VALUES (?,?,?,?,?)
            ON CONFLICT(phone) DO UPDATE SET
              user_id=CASE WHEN excluded.user_id>0 THEN excluded.user_id ELSE contacts.user_id END,
              origin=CASE WHEN contacts.origin IN ('conversa','login') THEN contacts.origin ELSE excluded.origin END,
              last_at=excluded.last_at")
            ->execute([$phone, $userId, $origin, $now, $now]);
    } catch (Throwable $ex) {}
}
// Lista da base pro admin: número, origem e a CATEGORIA calculada na
// hora do estado REAL da conta (sub_until > agora = assinante; venceu
// ou nunca pagou = não assinante) — a categoria muda sozinha com o
// tempo, o CONTATO nunca sai da lista.
function contacts_list(): array {
    $rows = db()->query("SELECT c.*, COALESCE(u.sub_until,0) AS sub_until
        FROM contacts c LEFT JOIN users u ON u.id=c.user_id ORDER BY c.first_at DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['is_sub'] = (int)($r['sub_until'] ?? 0) > time();
        $r['origin_label'] = match ((string)($r['origin'] ?? '')) {
            'conversa' => 'Cadastro antigo (conversa, encerrada no nº 369)',
            'login' => 'Cadastro na página de login',
            default => 'Cadastro no site',
        };
    }
    unset($r);
    return $rows ?: [];
}
// Assinatura PAGA confirmada — chamada SÓ na transição pendente->pago
// (webhook), então renovação também avisa e repetição não duplica.
function notify_new_subscription(array $u, string $planLabel, int $amountCents, string $orderUniq): void {
    owner_notify_user($u, 'assinatura',
        'Nova assinatura paga',
        (string)($u['phone'] ?? '') . ' assinou ' . ($planLabel !== '' ? $planLabel : plan_days_txt()) . ' — ' . money($amountCents) . ' confirmados em ' . date('d/m/Y H:i') . '.',
        'assinatura:order:' . $orderUniq);
}
function notify_new_exclusive(array $u, int $amountCents, string $buyUniq): void {
    owner_notify_user($u, 'exclusivo',
        'Item exclusivo vendido',
        (string)($u['phone'] ?? '') . ' comprou um item exclusivo — ' . money($amountCents) . ' confirmados em ' . date('d/m/Y H:i') . '.',
        'exclusivo:buy:' . $buyUniq);
}
function owner_notifications_list(int $limit = 12): array {
    $st = db()->prepare("SELECT * FROM owner_notifications ORDER BY id DESC LIMIT ?");
    $st->execute([$limit]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
function owner_notifications_unread(): int {
    $seen = (int)setting('owner_notif_seen_id', '0');
    $st = db()->prepare("SELECT COUNT(*) FROM owner_notifications WHERE id>?");
    $st->execute([$seen]);
    return (int)$st->fetchColumn();
}
function owner_notifications_mark_seen(): void {
    $max = (int)db()->query("SELECT COALESCE(MAX(id),0) FROM owner_notifications")->fetchColumn();
    set_setting('owner_notif_seen_id', (string)$max);
}

// ---------- Sessão e login persistente ----------
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https,
        'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
function current_user(): ?array {
    start_session();
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$_SESSION['uid']]);
        if ($u = $st->fetch(PDO::FETCH_ASSOC)) return $u;
    }
    if (!empty($_COOKIE['remember'])) {
        $hash = hash('sha256', $_COOKIE['remember']);
        $st = db()->prepare("SELECT user_id FROM remember_tokens WHERE token_hash=? AND expires>?");
        $st->execute([$hash, time()]);
        if ($uid = $st->fetchColumn()) {
            $_SESSION['uid'] = (int)$uid;
            $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([$uid]);
            if ($u = $st->fetch(PDO::FETCH_ASSOC)) return $u;
        }
    }
    return null;
}
function login_user(int $uid, bool $remember = true): void {
    start_session(); session_regenerate_id(true); $_SESSION['uid'] = $uid;
    if ($remember) {
        $token = bin2hex(random_bytes(32));
        db()->prepare("INSERT INTO remember_tokens (user_id, token_hash, expires) VALUES (?,?,?)")
            ->execute([$uid, hash('sha256', $token), time() + 60*60*24*120]);
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie('remember', $token, ['expires' => time() + 60*60*24*120, 'path' => '/',
            'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    }
}
// ---------- Nº 300 (dono, 27/12): gerar o Pix EXIGE conta ----------
// Quem clica pra pagar sem estar logado cai na PÁGINA DE LOGIN
// (WhatsApp + senha; quem não tem conta cria na mesma tela) com retorno
// de COMPRA (assinar.php?buy=1, nº 376): ao entrar/criar a conta, o fluxo
// segue DIRETO pro Pix — a cobrança é gerada na hora, sem voltar pra
// página 'Desbloqueie tudo agora' e sem segundo clique. Login comum fora
// do fluxo de compra (sem next de compra) continua como sempre.
// Ninguém paga sem conta: é a conta que recebe os 30 dias.
// O retorno (next) é validado numa lista fechada de páginas internas de
// pagamento — nunca um endereço livre (sem redirecionamento aberto).
function safe_next_path(string $next): string {
    $next = trim($next);
    if ($next === '') return '';
    if (preg_match('#^assinar\.php(\?[a-zA-Z0-9_=&%\-]*)?$#', $next)) return $next;
    if (preg_match('#^exclusivo\.php\?id=\d+$#', $next)) return $next;
    return '';
}
function login_url_for(string $next): string {
    $n = safe_next_path($next);
    return site_url('entrar.php' . ($n !== '' ? '?next=' . urlencode($n) : ''));
}
// ---------- Nº 301 + Nº 354 (dono, 27/12): +18 na PORTA DO CONTEÚDO ----------
// Desde o nº 354 a entrada do site é o PERFIL (index). A confirmação de
// idade NÃO some: ela mora na página própria idade.php e aparece ao
// entrar na página de vendas/perfil (index/assinar/exclusivo/entrar),
// ANTES de ver a grade. O destino pós-confirmação é validado numa
// lista fechada de páginas internas — nunca um endereço livre.
// ---------- Nº 381 (dono, 28/12): TESTE PROVISÓRIO — PORTÃO DESLIGADO ----------
// Por ordem do dono, o portão 'Sou maior de 18' está DESLIGADO neste
// teste: clicou no link, cai DIRETO no perfil (e Presentinho/assinar
// também abrem direto). O mecanismo INTEIRO fica guardado no código
// (idade.php, age_next_path, age_gate_url e os redirecionamentos das
// páginas) — só está desligado pela CHAVE 'age_gate_enabled' das
// configurações (config.php do servidor / config.example.php).
// RELIGAR: basta pôr 'age_gate_enabled' => true no config.php do
// servidor (ou pedir à Central) — sem a chave no config do servidor,
// vale o estado deste teste: DESLIGADO. Desligar o portão NÃO muda o
// conteúdo: a vitrine segue borrada pra quem não assina e a mídia
// paga continua exigindo conta logada com assinatura ativa
// (media.php confere a assinatura DEPOIS desta checagem).
function age_gate_enabled(): bool {
    $v = cfg()['age_gate_enabled'] ?? null;
    if ($v === null) return false; // nº 381: sem a chave, vale o teste (desligado)
    return filter_var($v, FILTER_VALIDATE_BOOLEAN);
}
function age_next_path(string $next): string {
    $next = trim($next);
    if ($next === '') return '';
    if (preg_match('#^assinar\.php(\?[a-zA-Z0-9_=&%\.\-]*)?$#', $next)) return $next;
    if (preg_match('#^exclusivo\.php\?id=\d+$#', $next)) return $next;
    if (preg_match('#^entrar\.php(\?[a-zA-Z0-9_=&%\.\-]*)?$#', $next)) return $next;
    if ($next === 'conta.php') return $next;
    if (preg_match('#^midias\.php(\?[a-zA-Z0-9_=&%\.\-]*)?$#', $next)) return $next; // nº 324: página própria das Mídias
    if ($next === 'exclusivo-lista.php') return $next; // nº 324: página própria do Exclusivo
    if ($next === 'perfil.php') return $next; // nº 346: link direto/fixo do perfil (/perfil)
    return '';
}
function age_gate_url(string $next = ''): string {
    $n = age_next_path($next);
    return site_url('idade.php' . ($n !== '' ? '?next=' . urlencode($n) : ''));
}
// ---------- Marcador de visita conhecida (nº 307/354/369) ----------
// entry_seen_before()/entry_mark_seen() são só o marcador de visita
// conhecida neste aparelho/navegador (cookie dl_seen e sinais antigos:
// dl_vid, age18, remember) — NÃO decidem pra onde a entrada vai: a
// entrada padrão (index) é o PERFIL pra todo mundo. Nº 369: o bate-papo
// do site acabou (chat.php apagada); a conversa é só no WhatsApp.
function entry_seen_before(): bool {
    if ((string)($_COOKIE['dl_seen'] ?? '') === '1') return true;
    if (!empty($_COOKIE['dl_vid']) && preg_match('/^[a-f0-9]{32,64}$/', (string)$_COOKIE['dl_vid'])) return true;
    if ((string)($_COOKIE['age18'] ?? '') === '1') return true;
    if (!empty($_COOKIE['remember'])) return true;
    return false;
}
function entry_mark_seen(): void {
    if ((string)($_COOKIE['dl_seen'] ?? '') === '1') return;
    $_COOKIE['dl_seen'] = '1';
    if (!headers_sent() && PHP_SAPI !== 'cli') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie('dl_seen', '1', ['expires' => time() + 60*60*24*365, 'path' => '/',
            'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    }
}
function logout_user(): void {
    start_session();
    if (!empty($_COOKIE['remember'])) {
        db()->prepare("DELETE FROM remember_tokens WHERE token_hash=?")->execute([hash('sha256', $_COOKIE['remember'])]);
        setcookie('remember', '', ['expires' => time() - 3600, 'path' => '/']);
    }
    $_SESSION = []; session_destroy();
}
function is_owner(?array $u): bool {
    // Só a conta do dono (is_owner=1, criada na tela de setup do admin com o
    // e-mail roohpaulino555@gmail.com) abre o painel. Conta comum nunca.
    return $u && (int)$u['is_owner'] === 1;
}
function owner_exists(): bool {
    return (int)db()->query("SELECT COUNT(*) FROM users WHERE is_owner=1")->fetchColumn() > 0;
}
function is_owner_test(?array $u): bool {
    // Conta do dono/teste (nº 273): celular 85991886568, acesso GRÁTIS
    // PERMANENTE a todo o conteúdo, sem vencimento e sem pagamento.
    // Não é a conta admin (is_owner) e NÃO é assinante pagante: não entra
    // em contadores, receita nem estatísticas de vendas.
    if (!$u) return false;
    if ((int)($u['is_test'] ?? 0) === 1) return true;
    return preg_replace('/\D/', '', (string)($u['phone'] ?? '')) === '85991886568';
}
function has_active_sub(?array $u): bool {
    if (!$u) return false;
    if (is_owner_test($u)) return true; // grátis permanente, sem vencimento
    return (int)$u['sub_until'] > time();
}
// ---------- Nº 319/320 (dono, 27/12): cobrança LivePix pela API, valor TRAVADO ----------
// Nº 320: o valor travado é o do PEDIDO, e o pedido lê o preço ATUAL do
// admin na hora da compra (plano: plans.price_cents; Exclusivo: preço do
// item) — nunca um valor fixo escrito no código.
// DEFEITO corrigido: o site mandava a pessoa pra página GENÉRICA do LivePix
// (livepix.gg/deboralins, formulário de doação com valor livre) — ela tinha
// que digitar o preço e podia pagar qualquer valor. Agora o site CRIA a
// cobrança pela API oficial do LivePix (app do dono): POST /v2/payments com
// amount em CENTAVOS travado no preço do pedido, guarda o id da cobrança
// (provider_id) amarrado àquele pedido/conta e manda a pessoa pro
// redirectUrl DESSA cobrança (livepix.gg/pay/<id>), onde o valor já vem
// pronto e não muda. Credenciais (client_id/client_secret do app) vivem SÓ
// no servidor: no config.php OU no banco do servidor via admin (nº 325) —
// nunca no GitHub nem no chat.
function livepix_api_base(): string {
    $b = trim((string)(cfg()['livepix_api_base'] ?? ''));
    return rtrim($b !== '' ? $b : 'https://api.livepix.gg', '/');
}
function livepix_client_id(): string {
    // Nº 325 (dono, 27/12): credenciais do app do LivePix podem vir do
    // config.php do servidor OU do que o dono salvar no admin
    // (Configurações > Pagamento), que fica SÓ no banco do servidor —
    // nunca no GitHub, no chat ou em arquivo comum. Antes só havia o
    // config.php: sem acesso ao gerenciador de arquivos da hospedagem,
    // as chaves nunca eram ligadas e TODA cobrança falhava com
    // 'Pagamento indisponível'.
    $v = trim((string)(cfg()['livepix_client_id'] ?? ''));
    return $v !== '' ? $v : trim(setting('livepix_client_id', ''));
}
function livepix_client_secret(): string {
    $v = trim((string)(cfg()['livepix_client_secret'] ?? ''));
    return $v !== '' ? $v : trim(setting('livepix_client_secret', ''));
}
function livepix_configured(): bool {
    return livepix_client_id() !== '' && livepix_client_secret() !== '';
}
// Nº 327 (dono, 27/12): chave salva NUNCA aparece por inteiro em tela
// nenhuma — nem no campo do admin. Isto devolve só o miolo mascarado
// (primeiros 4 + últimos 4) pra ele conferir que salvou a chave certa.
function livepix_mask(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    if (mb_strlen($v) <= 8) return '••••••••';
    return mb_substr($v, 0, 4) . '••••••••' . mb_substr($v, -4);
}
function livepix_http(string $method, string $url, array $headers, ?string $body): array {
    $headers[] = 'Accept: application/json';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return [$code, $res === false ? '' : (string)$res];
    }
    $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers),
        'content' => $body ?? '', 'timeout' => 20, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx); $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) $code = (int)$mm[1];
    return [$code, $res === false ? '' : (string)$res];
}
function livepix_access_token(bool $force = false): ?string {
    if (!livepix_configured()) return null;
    if (!$force) {
        $tok = trim(setting('livepix_token', '')); $exp = (int)setting('livepix_token_exp', '0');
        if ($tok !== '' && $exp > time() + 60) return $tok;
    } else {
        // Token forçado = o guardado não serve mais: apaga ANTES de pedir
        // outro, pra um token ruim nunca ficar preso no cache (nº 325).
        set_setting('livepix_token', ''); set_setting('livepix_token_exp', '0');
    }
    $cid = livepix_client_id(); $sec = livepix_client_secret();
    // Nº 325 — CAUSA RAIZ do 'Pagamento indisponível': o código pedia o
    // escopo 'payments:create', que NÃO existe na API v2 do LivePix.
    // Os escopos oficiais v2 são 'payments:read' e 'payments:write'
    // (criar cobrança = payments:write). Pedir escopo inexistente (ou
    // escopo que o app não recebeu) faz o servidor OAuth recusar o
    // token INTEIRO (invalid_scope) — sem token, nenhuma cobrança era
    // criada. Correção em camadas, nesta ordem, parando no 1º sucesso:
    // (1) endpoint oficial + escopos oficiais v2 no corpo do form;
    // (2) endpoint oficial SEM escopo (o servidor concede os escopos
    //     que o app 'Site Débora Lins' realmente tem);
    // (3) endpoint oficial com credenciais em Basic + escopos oficiais;
    // (4) endpoint legado da API com Basic, com e sem escopo.
    $scope = 'payments:read payments:write';
    $tokenUrl = trim((string)(cfg()['livepix_token_url'] ?? ''));
    $attempts = [];
    if ($tokenUrl !== '') $attempts[] = [$tokenUrl, 'form', $scope];
    $attempts[] = ['https://oauth.livepix.gg/oauth2/token', 'form', $scope];
    $attempts[] = ['https://oauth.livepix.gg/oauth2/token', 'form', ''];
    $attempts[] = ['https://oauth.livepix.gg/oauth2/token', 'basic', $scope];
    $attempts[] = ['https://api.livepix.gg/oauth/token', 'basic', $scope];
    $attempts[] = ['https://api.livepix.gg/oauth/token', 'basic', ''];
    foreach ($attempts as [$url, $mode, $scp]) {
        $fields = ['grant_type' => 'client_credentials'];
        $headers = ['Content-Type: application/x-www-form-urlencoded'];
        if ($mode === 'form') { $fields['client_id'] = $cid; $fields['client_secret'] = $sec; }
        else $headers[] = 'Authorization: Basic ' . base64_encode($cid . ':' . $sec);
        if ($scp !== '') $fields['scope'] = $scp;
        [$code, $res] = livepix_http('POST', $url, $headers, http_build_query($fields));
        $j = json_decode($res, true) ?: [];
        $tok = (string)($j['access_token'] ?? $j['data']['access_token'] ?? '');
        if ($code >= 200 && $code < 300 && $tok !== '') {
            $expIn = (int)($j['expires_in'] ?? $j['data']['expires_in'] ?? 3600);
            set_setting('livepix_token', $tok);
            set_setting('livepix_token_exp', (string)(time() + max(60, $expIn - 60)));
            return $tok;
        }
        pay_log('LivePix token falhou (' . $url . ', ' . $mode . ', escopo "' . ($scp !== '' ? $scp : '(nenhum)') . '", HTTP ' . $code . '): ' . substr($res, 0, 200));
    }
    return null;
}
// Nº 356: status de pago aceitos na API/webhook (lista única, usada por
// webhook, reconsulta e reconciliação — antes cada caminho tinha a sua
// e um status válido num caminho era recusado no outro).
function livepix_paid_statuses(): array {
    return ['paid', 'pago', 'confirmed', 'confirmado', 'completed', 'complete', 'approved', 'aprovado',
        'succeeded', 'success', 'successful', 'settled', 'received', 'recebido', 'done', 'paid_out'];
}
function livepix_is_paid_status(string $stt): bool {
    return $stt !== '' && in_array(strtolower(trim($stt)), livepix_paid_statuses(), true);
}
// Nº 356: valor da API em centavos, tolerando aninhado e reais decimais:
// 1990 (inteiro) = 1990 centavos; 19.9 / "19,90" (decimal) = 1990 centavos.
function livepix_amount_to_cents($v): ?int {
    if (is_string($v)) $v = str_replace(',', '.', trim($v));
    if (!is_numeric($v)) return null;
    $f = (float)$v;
    if ($f <= 0) return null;
    if ($f != floor($f)) return (int)round($f * 100);
    return (int)$f;
}
// Nº 356: procura uma chave em níveis aninhados comuns da resposta da API
// (data, payment, resource, transaction) — a reconsulta antiga só olhava
// o topo e, com amount/status aninhados, recusava Pix já pago pra sempre.
function livepix_find_field(array $j, array $keys) {
    $containers = [$j];
    foreach (['data', 'payment', 'resource', 'transaction', 'result'] as $sub) {
        if (isset($j[$sub]) && is_array($j[$sub])) {
            $containers[] = $j[$sub];
            foreach (['data', 'payment', 'resource'] as $sub2) {
                if (isset($j[$sub][$sub2]) && is_array($j[$sub][$sub2])) $containers[] = $j[$sub][$sub2];
            }
        }
    }
    foreach ($containers as $c) foreach ($keys as $k) {
        if (isset($c[$k]) && $c[$k] !== '' && $c[$k] !== null) return $c[$k];
    }
    return null;
}
// Cria a cobrança na API com o valor TRAVADO (centavos) e devolve
// [provider_id, redirectUrl] ou null (erro registrado no pay_log).
// Nº 356 (URGENTE): a cobrança nasce COM a referência uniq do pedido
// ('reference') — sem ela, o webhook recebia o id da TRANSAÇÃO, que não
// casava com provider_id de pedido nenhum, e nada liberava (202 sem
// ativar). Com a reference, webhook e reconsulta casam pelo pedido.
// Nº 361: na prática a API v2 ignora esse campo extra (o formato oficial
// de criação é só amount/currency/redirectUrl, e o identificador que
// ela devolve — e que vira o provider_id do pedido — é a reference
// DELA). O campo segue enviado por compatibilidade, mas NENHUM caminho
// de confirmação pode depender de a API devolver a NOSSA uniq.
function livepix_create_payment(int $amountCents, string $redirectUrl, string $reference = ''): ?array {
    if ($amountCents <= 0) { pay_log('LivePix: valor inválido pra cobrança (' . $amountCents . ')'); return null; }
    $tok = livepix_access_token();
    if (!$tok) { pay_log('LivePix: sem token — credenciais da API ausentes ou recusadas (config.php do servidor ou admin nº 325); ver as tentativas de token logo acima no registro'); return null; }
    $body = ['amount' => $amountCents, 'currency' => 'BRL', 'redirectUrl' => $redirectUrl];
    if ($reference !== '') $body['reference'] = $reference;
    $payload = json_encode($body);
    [$code, $res] = livepix_http('POST', livepix_api_base() . '/v2/payments',
        ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], $payload);
    if ($code === 401 || $code === 403) { // nº 325: token vencido OU sem o escopo da cobrança em cache: renova 1 vez já sem o token guardado
        $tok = livepix_access_token(true);
        if ($tok) [$code, $res] = livepix_http('POST', livepix_api_base() . '/v2/payments',
            ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], $payload);
    }
    $j = json_decode($res, true) ?: [];
    $d = $j['data'] ?? $j;
    $id = (string)($d['id'] ?? $d['reference'] ?? '');
    $url = (string)($d['redirectUrl'] ?? $d['redirect_url'] ?? $d['checkoutUrl'] ?? $d['url'] ?? '');
    if ($code >= 200 && $code < 300 && $id !== '' && $url !== '' && str_starts_with($url, 'https://')) {
        return ['id' => $id, 'url' => $url];
    }
    pay_log('LivePix criar cobrança falhou (HTTP ' . $code . ', ' . $amountCents . ' centavos): ' . substr($res, 0, 300));
    return null;
}
// Nº 361 (URGENTE, dono 28/12): busca um campo em QUALQUER profundidade
// da resposta da API (a busca do nº 356 parava em 2 níveis fixos).
function livepix_find_deep($node, array $keys, int $depth = 0) {
    if (!is_array($node) || $depth > 6) return null;
    foreach ($keys as $k) {
        if (isset($node[$k]) && $node[$k] !== '' && $node[$k] !== null && !is_array($node[$k])) return $node[$k];
    }
    foreach ($node as $v) {
        if (is_array($v)) { $r = livepix_find_deep($v, $keys, $depth + 1); if ($r !== null) return $r; }
    }
    return null;
}
// Nº 362: extrai o comprovante (proof) de QUALQUER formato que a API
// devolva: string solta, objeto/array estruturado (ex.: proof com
// endToEndId dentro — o find_deep descartava por não ser escalar) ou
// endToEndId/e2eId solto no pagamento. Devolve '' se não houver sinal.
function livepix_extract_proof($node, int $depth = 0): string {
    if (!is_array($node) || $depth > 6) return '';
    foreach (['proof', 'receipt', 'endToEndId', 'end_to_end_id', 'e2eId', 'e2e_id'] as $k) {
        if (!isset($node[$k])) continue;
        $v = $node[$k];
        if (is_scalar($v) && trim((string)$v) !== '') return trim((string)$v);
        if (is_array($v) && $v !== []) {
            $inner = livepix_extract_proof($v, $depth + 1);
            return $inner !== '' ? $inner : (string)json_encode($v);
        }
    }
    foreach ($node as $v) {
        if (is_array($v)) { $r = livepix_extract_proof($v, $depth + 1); if ($r !== '') return $r; }
    }
    return '';
}
// Nº 362: normaliza UM item de pagamento (da consulta individual ou da
// listagem) pro mesmo formato de livepix_get_payment().
function livepix_normalize_payment(array $j, string $fallbackId = ''): array {
    $amtRaw = livepix_find_deep($j, ['amount', 'value', 'price', 'total']);
    $status = strtolower(trim((string)(livepix_find_deep($j, ['status', 'payment_status', 'state']) ?? '')));
    $proof = livepix_extract_proof($j);
    $paidAt = livepix_find_deep($j, ['paid_at', 'paidAt', 'completed_at', 'completedAt', 'settled_at', 'settledAt']);
    $paid = ($status !== '' && livepix_is_paid_status($status)) || $proof !== '' || ($paidAt !== null && $paidAt !== '');
    $idRaw = livepix_find_deep($j, ['id']);
    $refRaw = livepix_find_deep($j, ['reference', 'external_reference', 'externalReference']);
    $createdRaw = livepix_find_deep($j, ['created_at', 'createdAt', 'created', 'date_created']);
    $createdTs = 0;
    if (is_numeric($createdRaw)) $createdTs = (int)$createdRaw > 9999999999 ? (int)($createdRaw / 1000) : (int)$createdRaw;
    elseif (is_string($createdRaw) && $createdRaw !== '') { $t = strtotime($createdRaw); if ($t) $createdTs = $t; }
    return ['id' => $idRaw !== null ? (string)$idRaw : $fallbackId,
        'amount_cents' => $amtRaw !== null ? livepix_amount_to_cents($amtRaw) : null,
        'reference' => $refRaw !== null ? (string)$refRaw : '',
        'status' => $status, 'proof' => $proof, 'paid' => $paid, 'created_ts' => $createdTs];
}
// Nº 362: lista os pagamentos RECENTES da conta no LivePix
// (GET /v2/payments). É a peça que faltava: TODOS os caminhos antigos
// só consultavam a cobrança guardada no pedido (provider_id) — se o
// Pix foi pago numa cobrança que o site não guardou (cobrança antiga
// descartada na troca de preço do nº 320, página de pagamento aberta
// de novo, cobrança paralela), o dinheiro caía no LivePix e NENHUM
// caminho achava. Falha da listagem = lista vazia (nunca lança erro).
function livepix_list_recent_payments(int $limit = 50): array {
    static $cache362 = null; // nº 362: 1 listagem por pedido HTTP — a varredura de pendentes reusa a mesma foto da conta
    if ($cache362 !== null) return $cache362;
    $tok = livepix_access_token();
    if (!$tok) return [];
    $items = [];
    foreach (['?limit=' . $limit, ''] as $qs) {
        [$code, $res] = livepix_http('GET', livepix_api_base() . '/v2/payments' . $qs,
            ['Authorization: Bearer ' . $tok], null);
        if ($code === 401 || $code === 403) {
            $tok2 = livepix_access_token(true);
            if (!$tok2) break;
            $tok = $tok2;
            [$code, $res] = livepix_http('GET', livepix_api_base() . '/v2/payments' . $qs,
                ['Authorization: Bearer ' . $tok], null);
        }
        if (!($code >= 200 && $code < 300)) { pay_log('nº 362: listagem de pagamentos do LivePix falhou (HTTP ' . $code . '): ' . substr($res, 0, 200)); continue; }
        $j = json_decode($res, true);
        if (!is_array($j)) continue;
        // Coleta listas de itens em qualquer envelope (data/items/results/…).
        $lists = [];
        $collect = function ($node, int $depth) use (&$collect, &$lists) {
            if (!is_array($node) || $depth > 4) return;
            $isList = $node !== [] && array_keys($node) === range(0, count($node) - 1);
            if ($isList && isset($node[0]) && is_array($node[0])) { $lists[] = $node; return; }
            foreach ($node as $v) if (is_array($v)) $collect($v, $depth + 1);
        };
        $collect($j, 0);
        foreach ($lists as $list) foreach ($list as $it) {
            if (!is_array($it)) continue;
            $n = livepix_normalize_payment($it);
            if ($n['id'] !== '') $items[$n['id']] = $n;
        }
        if ($items) break;
    }
    $cache362 = array_values($items);
    return $cache362;
}
// Nº 362: esse pagamento já foi consumido por OUTRO pedido/compra pago?
// (provider_ref/provider_id de linha 'paid' — nunca reusar o mesmo Pix)
function livepix_payment_already_used(string $payId): bool {
    if ($payId === '') return true;
    $st = db()->prepare("SELECT (SELECT COUNT(*) FROM orders WHERE status='paid' AND (provider_ref=? OR provider_id=?)) + (SELECT COUNT(*) FROM exclusive_purchases WHERE status='paid' AND (provider_ref=? OR provider_id=?))");
    $st->execute([$payId, $payId, $payId, $payId]);
    return (int)$st->fetchColumn() > 0;
}
// Nº 362: procura na conta do LivePix UM pagamento ÓRFÃO pago que case
// com este valor/pedido: pago de verdade (proof/status/carimbo, via
// API autenticada), valor EXATO, id ainda NÃO consumido, criado não
// antes do pedido (folga de 30 min) quando a data vem na resposta — e
// só devolve se houver EXATAMENTE UM candidato (dois candidatos do
// mesmo valor = ambíguo: registra e NÃO libera pra pessoa errada).
function livepix_find_orphan_payment(int $amountCents, int $sinceTs, string $excludeId = ''): ?array {
    if ($amountCents <= 0) return null;
    $found = [];
    foreach (livepix_list_recent_payments() as $p) {
        if (empty($p['paid'])) continue;
        if ($p['amount_cents'] === null || (int)$p['amount_cents'] !== $amountCents) continue;
        if ($p['id'] === '' || $p['id'] === $excludeId) continue;
        if (livepix_payment_already_used($p['id'])) continue;
        if ((int)($p['created_ts'] ?? 0) > 0 && $sinceTs > 0 && (int)$p['created_ts'] < $sinceTs - 1800) continue;
        $found[$p['id']] = $p;
    }
    if (count($found) === 1) return array_values($found)[0];
    if (count($found) > 1) pay_log('nº 362: casamento órfão ambíguo — ' . count($found) . ' pagamentos pagos de ' . $amountCents . ' centavos não consumidos; nenhum liberado automaticamente pra não liberar pra pessoa errada');
    return null;
}
// Consulta um pagamento na API — é a conferência oficial usada pelo
// webhook, pela página de confirmação e pela reconciliação.
//
// Nº 361 (URGENTE, dono 28/12): CAUSA RAIZ da confirmação infinita que o
// nº 356 NÃO pegou. A resposta REAL do GET /v2/payments/{id} da API v2
// do LivePix NÃO tem campo de status NENHUM (o formato dela é
// {id, currency, amount, proof} — conferido na tipagem pública da API):
// o sinal de que o Pix foi PAGO é o campo 'proof' (o comprovante/
// EndToEndId da transação Pix), que só existe depois do pagamento.
// A leitura anterior EXIGIA um status explícito de pago
// (livepix_is_paid_status) e, sem status na resposta, recusava TODA
// cobrança paga pra sempre: webhook em modo gatilho nunca ativava e a
// reconciliação do confirmar.php/admin devolvia false em 100% das
// consultas — a página ficava em 'Confirmando seu pagamento' girando
// sem liberar, mesmo com o dinheiro já no LivePix (casos nº 356 e 361).
// Correção: 'paid' passa a ser derivado do formato REAL da API —
// (a) status explícito de pago, quando a API trouxer um; OU
// (b) 'proof' presente e não vazio; OU (c) carimbo de pagamento
// (paid_at/completed_at/settled_at). E a consulta NÃO morre mais
// quando um campo some: valor ausente devolve amount_cents=null
// (quem chama só recusa se o valor vier e DIVERGIR), porque a consulta
// é autenticada e feita pelo id exato da cobrança daquele pedido.
function livepix_get_payment(string $paymentId): ?array {
    $tok = livepix_access_token();
    if (!$tok || $paymentId === '') return null;
    [$code, $res] = livepix_http('GET', livepix_api_base() . '/v2/payments/' . urlencode($paymentId),
        ['Authorization: Bearer ' . $tok], null);
    if ($code === 401 || $code === 403) {
        $tok = livepix_access_token(true);
        if ($tok) [$code, $res] = livepix_http('GET', livepix_api_base() . '/v2/payments/' . urlencode($paymentId),
            ['Authorization: Bearer ' . $tok], null);
    }
    if (!($code >= 200 && $code < 300)) {
        pay_log('LivePix consultar pagamento falhou (HTTP ' . $code . ', id ' . $paymentId . '): ' . substr($res, 0, 200));
        // Nº 365 (CAUSA RAIZ, provada no servidor em 28/12): a consulta
        // individual /v2/payments/{id} devolve HTTP 400
        // {"message":"Invalid request","errors":{"paymentId":"Required"}}
        // pra QUALQUER id — esse formato nunca funcionou, e era ele que
        // a reconciliação/webhook usavam pra confirmar a cobrança do
        // pedido. A LISTAGEM (/v2/payments) funciona (HTTP 200) e cada
        // item pago traz 'reference' = id da cobrança paga. Reserva:
        // procura na listagem o item com id == $paymentId OU
        // reference == $paymentId e devolve ele normalizado.
        foreach (livepix_list_recent_payments(50) as $lp365) {
            if ((string)$lp365['id'] === $paymentId || (string)($lp365['reference'] ?? '') === $paymentId) {
                pay_log('nº 365: consulta individual falhou (HTTP ' . $code . '), mas a listagem da conta trouxe o pagamento da cobrança ' . $paymentId . ' (pagamento ' . $lp365['id'] . ', pago=' . (!empty($lp365['paid']) ? 'sim' : 'nao') . ') — usando a listagem como fonte');
                return ['id' => (string)$lp365['id'], 'amount_cents' => $lp365['amount_cents'],
                    'reference' => (string)($lp365['reference'] ?? ''), 'status' => (string)($lp365['status'] ?? ''),
                    'proof' => (string)($lp365['proof'] ?? ''), 'paid' => !empty($lp365['paid'])];
            }
        }
        return null;
    }
    $j = json_decode($res, true) ?: [];
    if (!$j) {
        pay_log('LivePix consultar pagamento: resposta sem JSON (HTTP ' . $code . ', id ' . $paymentId . '): ' . substr($res, 0, 200));
        return null;
    }
    $amtRaw = livepix_find_deep($j, ['amount', 'value', 'price', 'total']);
    $amtCents = $amtRaw !== null ? livepix_amount_to_cents($amtRaw) : null;
    $status = strtolower(trim((string)(livepix_find_deep($j, ['status', 'payment_status', 'state']) ?? '')));
    $proof = livepix_extract_proof($j);
    $paidAt = livepix_find_deep($j, ['paid_at', 'paidAt', 'completed_at', 'completedAt', 'settled_at', 'settledAt']);
    // Nº 362 (dono, 28/12): o Pix CAIU no LivePix e mesmo assim não
    // liberou. Dois defeitos residuais do nº 361 nesta derivação:
    // (1) status presente mas FORA da lista (ex.: formato novo do
    // provedor) VETAVA o proof — a cadeia if/elseif fazia o proof ser
    // ignorado sempre que vinha qualquer status. Pago agora é OU:
    // status de pago OU proof OU carimbo de pagamento, sem veto.
    // (2) 'proof' como OBJETO/array (comprovante estruturado com
    // endToEndId dentro) era descartado pelo find_deep, que só aceita
    // escalar — livepix_extract_proof() aceita os dois formatos e
    // também lê endToEndId/e2eId soltos como comprovante.
    $paid = false;
    if ($status !== '' && livepix_is_paid_status($status)) $paid = true;
    if ($proof !== '') $paid = true; // nº 361/362: o comprovante (proof) É sinal de pago
    if ($paidAt !== null && $paidAt !== '') $paid = true;
    $idRaw = livepix_find_deep($j, ['id']);
    $refRaw = livepix_find_deep($j, ['reference', 'external_reference', 'externalReference']);
    return ['id' => $idRaw !== null ? (string)$idRaw : $paymentId, 'amount_cents' => $amtCents,
        'reference' => $refRaw !== null ? (string)$refRaw : '',
        'status' => $status, 'proof' => $proof, 'paid' => $paid];
}
// ---------- Nº 364 (dono, 28/12): DIAGNÓSTICO + LIBERAÇÃO MANUAL ----------
// Diagnóstico cru de UMA cobrança na API: registra no pay_log a
// resposta EXATA da API (HTTP + corpo, truncado) e a leitura dela
// (valor/status/proof/pago/reference) — é a prova que faltava nos
// nº 361/362, que só registravam a conclusão, nunca a resposta.
function livepix_diagnose_payment(string $paymentId, string $uniqForLog = ''): ?array {
    $tok = livepix_access_token();
    if (!$tok || $paymentId === '') { pay_log('nº 364 diagnóstico: sem token do LivePix pra consultar a cobrança ' . $paymentId . ' do pedido ' . $uniqForLog . ' — credenciais ausentes/recusadas; ver tentativas de token acima no registro'); return null; }
    [$code, $res] = livepix_http('GET', livepix_api_base() . '/v2/payments/' . urlencode($paymentId), ['Authorization: Bearer ' . $tok], null);
    if ($code === 401 || $code === 403) {
        $tok = livepix_access_token(true);
        if ($tok) [$code, $res] = livepix_http('GET', livepix_api_base() . '/v2/payments/' . urlencode($paymentId), ['Authorization: Bearer ' . $tok], null);
    }
    pay_log('nº 364 diagnóstico API LivePix GET /v2/payments/' . $paymentId . ' (pedido ' . $uniqForLog . ') HTTP ' . $code . ' resposta exata: ' . substr((string)$res, 0, 600));
    // Nº 365: resposta não-2xx também volta como diagnóstico (pago=false)
    // pra Central enxergar o HTTP/corpo exatos pelo canal do servidor —
    // quem chama só libera com paid=true, então nada muda na segurança.
    if (!($code >= 200 && $code < 300)) return ['id' => $paymentId, 'amount_cents' => null, 'reference' => '', 'status' => '', 'proof' => '', 'paid' => false, 'http' => $code, 'raw' => substr((string)$res, 0, 600)];
    $j = json_decode((string)$res, true) ?: [];
    if (!$j) return null;
    $amtRaw = livepix_find_deep($j, ['amount', 'value', 'price', 'total']);
    $status = strtolower(trim((string)(livepix_find_deep($j, ['status', 'payment_status', 'state']) ?? '')));
    $proof = livepix_extract_proof($j);
    $paidAt = livepix_find_deep($j, ['paid_at', 'paidAt', 'completed_at', 'completedAt', 'settled_at', 'settledAt']);
    $paid = ($status !== '' && livepix_is_paid_status($status)) || $proof !== '' || ($paidAt !== null && $paidAt !== '');
    $refRaw = livepix_find_deep($j, ['reference', 'external_reference', 'externalReference']);
    $out = ['id' => $paymentId, 'amount_cents' => $amtRaw !== null ? livepix_amount_to_cents($amtRaw) : null,
        'reference' => $refRaw !== null ? (string)$refRaw : '', 'status' => $status, 'proof' => $proof, 'paid' => $paid,
        // Nº 365: HTTP + resposta exata também no retorno (a Central lê
        // pelo canal do servidor, sem abrir o admin no celular do dono).
        'http' => $code, 'raw' => substr((string)$res, 0, 600)];
    pay_log('nº 364 diagnóstico lido: cobrança ' . $paymentId . ' amount_cents=' . var_export($out['amount_cents'], true) . ' status="' . $status . '" proof_presente=' . ($proof !== '' ? 'sim' : 'nao') . ' paid=' . ($paid ? 'sim' : 'nao') . ' reference="' . $out['reference'] . '"');
    return $out;
}
// Nº 364: quantos pedidos/compras PENDENTES do MESMO valor existem
// (janela de 7 dias) — é esta contagem que torna o casamento órfão
// AMBÍGUO entre contas diferentes.
function pending_same_amount_364(int $amountCents): array {
    $since = time() - 7 * 86400;
    $st = db()->prepare("SELECT uniq FROM orders WHERE status='pending' AND amount_cents=? AND created_at>? ORDER BY id DESC LIMIT 10");
    $st->execute([$amountCents, $since]); $o = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $st = db()->prepare("SELECT uniq FROM exclusive_purchases WHERE status='pending' AND amount_cents=? AND created_at>? ORDER BY id DESC LIMIT 10");
    $st->execute([$amountCents, $since]); $x = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    return ['orders' => $o, 'exclusive' => $x, 'total' => count($o) + count($x)];
}
// Nº 364: RECONCILIAÇÃO MANUAL desta compra, disparada SÓ pelo dono
// no admin, no pedido EXATO que ele escolheu — a escolha dele no
// admin é o que resolve a ambiguidade de pendentes (o automático
// nunca escolhe entre contas). Passos, todos no pay_log:
// (1) diagnostica a cobrança guardada neste pedido (resposta exata);
// pago + valor exato nela = libera por ela.
// (2) senão, lista os pagamentos recentes da conta: pagos, valor
// exato, ainda NÃO consumidos; havendo candidatos, amarra o MAIS
// ANTIGO não consumido a ESTE pedido e libera os dias do plano
// nesta conta (cada pagamento só é consumido uma vez).
function manual_reconcile_order364(array $order): array {
    if ((string)($order['status'] ?? '') === 'paid') return [true, 'Este pedido já está pago e liberado.'];
    $amt = (int)$order['amount_cents'];
    $pend = pending_same_amount_364($amt);
    pay_log('nº 364 manual: pedido ' . $order['uniq'] . ' (' . $amt . ' centavos) — pendentes do mesmo valor nos últimos 7 dias: ' . $pend['total'] . ' (pedidos: ' . implode(',', $pend['orders']) . '; exclusivo: ' . implode(',', $pend['exclusive']) . '). ' . ($pend['total'] > 1 ? 'AMBIGUIDADE CONFIRMADA: com mais de um pendente do mesmo valor, o casamento órfão automático (webhook nº 362) recusa liberar pra não liberar pra pessoa errada — por isso a compra paga não reconciliou sozinha. A liberação manual do dono neste pedido resolve a ambiguidade.' : 'Sem ambiguidade de pendentes.'));
    $pid = (string)($order['provider_id'] ?? '');
    if ($pid !== '') {
        $diag = livepix_diagnose_payment($pid, (string)$order['uniq']);
        if ($diag !== null && !empty($diag['paid'])) {
            if ($diag['amount_cents'] !== null && (int)$diag['amount_cents'] !== $amt) {
                pay_log('nº 364 manual recusado: valor da cobrança ' . $pid . ' (' . $diag['amount_cents'] . ') difere do pedido ' . $order['uniq'] . ' (' . $amt . ')');
                return [false, 'A cobrança deste pedido tem outro valor na API — nada liberado. Detalhe exato no Registro de pagamentos.'];
            }
            return activate_paid_order($order, $pid, 'reconciliação MANUAL nº 364 (cobrança do pedido)') ? [true, 'Liberado: a API confirmou a cobrança deste pedido como paga.'] : [false, 'Falha ao ativar — ver Registro de pagamentos.'];
        }
        pay_log('nº 364 manual: cobrança guardada ' . $pid . ' não consta paga na API — procurando pagamento órfão pago de valor exato na conta');
    }
    $cands = [];
    foreach (livepix_list_recent_payments(50) as $p) {
        if (empty($p['paid'])) continue;
        if ($p['amount_cents'] === null || (int)$p['amount_cents'] !== $amt) continue;
        if ($p['id'] === '' || livepix_payment_already_used($p['id'])) continue;
        $cands[] = $p;
    }
    pay_log('nº 364 manual: pagamentos pagos NÃO consumidos de ' . $amt . ' centavos na conta do LivePix: ' . count($cands) . ($cands ? ' (' . implode(',', array_column($cands, 'id')) . ')' : ''));
    if (!$cands) { pay_log('nº 364 manual: nenhum pagamento pago de valor exato disponível pra casar com o pedido ' . $order['uniq'] . ' — nada liberado'); return [false, 'Nenhum pagamento pago de valor exato foi encontrado na conta do LivePix pra este pedido. A resposta exata da API está no Registro de pagamentos.']; }
    usort($cands, fn($a, $b) => ((int)($a['created_ts'] ?? 0)) <=> ((int)($b['created_ts'] ?? 0)));
    $chosen = $cands[0];
    if (count($cands) > 1) pay_log('nº 364 manual: ' . count($cands) . ' pagamentos órfãos pagos do mesmo valor — o dono escolheu ESTE pedido no admin, então o mais antigo não consumido (' . $chosen['id'] . ') foi amarrado a ele; os demais seguem disponíveis pros outros pendentes, um por pedido');
    db()->prepare("UPDATE orders SET provider_id=? WHERE id=? AND status='pending'")->execute([$chosen['id'], (int)$order['id']]);
    pay_log('nº 364 manual: pagamento ' . $chosen['id'] . ' casado com o pedido ' . $order['uniq'] . ' por decisão do dono no admin — liberando os dias do plano nesta conta');
    return activate_paid_order($order, $chosen['id'], 'reconciliação MANUAL nº 364 pelo dono no admin') ? [true, 'Liberado manualmente: pagamento ' . $chosen['id'] . ' casado com este pedido e acesso ativado nesta conta.'] : [false, 'Falha ao ativar — ver Registro de pagamentos.'];
}
// ---------- Nº 365 (dono, 28/12): LIBERAÇÃO PELO SERVIDOR, SEM ESPERAR O DONO ----------
// Ordem do dono nesta noite: corrigir TUDO sozinho e testar até
// funcionar — ele foi dormir e NADA pode ficar esperando toque dele.
// O cartão manual do nº 364 ficou atrás do login do admin (que não
// está acessível fora do celular dele), então a liberação roda NO
// SERVIDOR, por este caminho único:
// (1) diagnostica CADA pedido pendente (livepix_diagnose_payment —
//     a resposta EXATA da API fica no pay_log);
// (2) a cobrança PAGA de valor exato é casada com o pedido CERTO
//     pela evidência do servidor, NUNCA só pelo valor: primeiro o
//     provider_id/reference gravados na criação da cobrança daquele
//     pedido; sem eles, o casamento órfão usa PROXIMIDADE DE HORÁRIO
//     (pagamento criado logo depois do pedido, pareamento cronológico
//     1-pra-1 entre pagamentos pagos não consumidos e pedidos
//     pendentes do mesmo valor, do mais antigo pro mais novo) — é
//     isso que resolve a ambiguidade que travava o nº 362/364 quando
//     havia vários pendentes de R$ 19,90;
// (3) credita os dias do plano na conta de quem pagou, pelo caminho
//     ÚNICO de ativação (activate_paid_order / _exclusive, idempotente);
// (4) havendo OUTRA cobrança paga presa do mesmo jeito, libera cada
//     uma no SEU pedido, na mesma rodada;
// (5) confere na base ao final: pedido 'paid' + users.sub_until novo,
//     e grava o resumo (pedido, conta, validade, leitura da API) em
//     settings.release365_last_result e no pay_log.
// A chamada em si NÃO libera nada: quem libera é SEMPRE a API oficial
// confirmando pago + valor exato + pagamento ainda não consumido.
function server_release365_assign_orphans(array $pendRows, array $payments, string $kind): array {
    // Pareamento cronológico 1-pra-1 por valor: devolve [id da linha => pagamento].
    $byAmt = [];
    foreach ($pendRows as $r) $byAmt[(int)$r['amount_cents']][] = $r;
    $assign = [];
    foreach ($byAmt as $amt => $rows) {
        usort($rows, fn($a, $b) => ((int)$a['created_at']) <=> ((int)$b['created_at']));
        $cands = [];
        foreach ($payments as $p) {
            if (empty($p['paid'])) continue;
            if ($p['amount_cents'] === null || (int)$p['amount_cents'] !== (int)$amt) continue;
            if ($p['id'] === '' || livepix_payment_already_used($p['id'])) continue;
            $cands[] = $p;
        }
        // Referência forte primeiro: reference da API == uniq/provider_id da linha.
        foreach ($rows as $ri => $r) {
            foreach ($cands as $ci => $p) {
                $ref = (string)($p['reference'] ?? '');
                if ($ref !== '' && ($ref === (string)$r['uniq'] || $ref === (string)($r['provider_id'] ?? ''))) {
                    $assign[(int)$r['id']] = $p; unset($rows[$ri], $cands[$ci]); break;
                }
            }
        }
        $rows = array_values($rows); $cands = array_values($cands);
        // Proximidade de horário: pagamentos em ordem cronológica, cada
        // um pro pedido pendente MAIS PRÓXIMO dele (criado até 30 min
        // antes do pagamento, nunca muito depois dele). Pagamento sem
        // carimbo de criação entra no fim, na ordem da listagem.
        usort($cands, function ($a, $b) {
            $ta = (int)($a['created_ts'] ?? 0); $tb = (int)($b['created_ts'] ?? 0);
            if ($ta === 0 && $tb === 0) return 0;
            if ($ta === 0) return 1; if ($tb === 0) return -1;
            return $ta <=> $tb;
        });
        foreach ($cands as $p) {
            $pts = (int)($p['created_ts'] ?? 0);
            $best = -1; $bestDiff = null;
            foreach ($rows as $ri => $r) {
                if (isset($assign[(int)$r['id']])) continue;
                if ((string)($r['provider_id'] ?? '') === (string)$p['id']) { $best = $ri; $bestDiff = 0; break; }
                if ($pts > 0) {
                    $diff = $pts - (int)$r['created_at'];
                    if ($diff < -1800) continue; // pagamento muito anterior a este pedido: não é dele
                    $diff = abs($diff);
                    if ($bestDiff === null || $diff < $bestDiff) { $best = $ri; $bestDiff = $diff; }
                }
            }
            if ($best < 0 && $pts === 0 && $rows) {
                // Sem carimbo na API: pareia na ordem (pagamento mais
                // antigo da listagem pro pedido pendente mais antigo).
                foreach ($rows as $ri => $r) { if (!isset($assign[(int)$r['id']])) { $best = $ri; break; } }
            }
            if ($best >= 0) $assign[(int)$rows[$best]['id']] = $p;
        }
        if ($assign) pay_log('nº 365 servidor: pareamento ' . $kind . ' de ' . $amt . ' centavos — ' . count($assign) . ' pagamento(s) casado(s) por provider_id/reference/horário entre ' . count($byAmt[$amt]) . ' pendente(s)');
    }
    return $assign;
}
function server_release365(): array {
    $out = ['released' => [], 'checked' => 0, 'at' => time(), 'diagnostics' => [], 'payments_seen' => []];
    try {
        $since = time() - 7 * 86400;
        $payments = livepix_list_recent_payments(50);
        foreach ($payments as $p362) $out['payments_seen'][] = ['id' => (string)$p362['id'], 'amount_cents' => $p362['amount_cents'], 'paid' => !empty($p362['paid']), 'status' => (string)($p362['status'] ?? ''), 'proof_present' => (($p362['proof'] ?? '') !== ''), 'reference' => (string)($p362['reference'] ?? ''), 'created_ts' => (int)($p362['created_ts'] ?? 0), 'created_br' => ((int)($p362['created_ts'] ?? 0) > 0 ? date('d/m H:i', (int)$p362['created_ts']) : ''), 'already_used' => livepix_payment_already_used((string)$p362['id'])];
        // Nº 365: foto da base pra Central decidir com evidência — pedidos
        // JÁ pagos recentes (quem consumiu qual pagamento) e a validade
        // atual da conta de cada pedido pendente.
        $out['paid_recent'] = [];
        $stp = db()->prepare("SELECT o.uniq, o.provider_id, o.provider_ref, o.amount_cents, o.paid_at, u.phone, u.sub_until FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND o.created_at>? ORDER BY o.id DESC LIMIT 20");
        $stp->execute([$since]);
        foreach ($stp->fetchAll(PDO::FETCH_ASSOC) ?: [] as $pr) $out['paid_recent'][] = ['uniq' => (string)$pr['uniq'], 'provider_id' => (string)$pr['provider_id'], 'provider_ref' => (string)$pr['provider_ref'], 'amount_cents' => (int)$pr['amount_cents'], 'paid_at_br' => $pr['paid_at'] ? date('d/m H:i', (int)$pr['paid_at']) : '', 'phone' => (string)$pr['phone'], 'sub_until_br' => $pr['sub_until'] ? date('d/m/Y H:i', (int)$pr['sub_until']) : ''];
        // Nº 365: sonda de formato da API — a consulta individual no
        // formato /v2/payments/{id} devolve HTTP 400 "paymentId:
        // Required" pra TODA cobrança; aqui ficam registrados, na base
        // e na resposta do canal, o corpo cru da LISTAGEM e os formatos
        // alternativos de consulta individual, pra evidência ser exata.
        try {
            $tokP = livepix_access_token();
            if ($tokP) {
                [$hcP, $hrP] = livepix_http('GET', livepix_api_base() . '/v2/payments?limit=50', ['Authorization: Bearer ' . $tokP], null);
                $out['list_probe'] = ['http' => $hcP, 'raw' => substr((string)$hrP, 0, 1000)];
                $probeId = '';
                $stpp = db()->prepare("SELECT provider_id FROM orders WHERE status='pending' AND provider_id<>'' ORDER BY id DESC LIMIT 1");
                $stpp->execute([]); $probeId = (string)($stpp->fetchColumn() ?: '');
                if ($probeId !== '') {
                    $out['get_probes'] = [];
                    foreach (['/v2/payments/' . urlencode($probeId), '/v2/payments?paymentId=' . urlencode($probeId), '/v2/payments?id=' . urlencode($probeId)] as $pathP) {
                        [$hc2, $hr2] = livepix_http('GET', livepix_api_base() . $pathP, ['Authorization: Bearer ' . $tokP], null);
                        $out['get_probes'][] = ['path' => $pathP, 'http' => $hc2, 'raw' => substr((string)$hr2, 0, 400)];
                    }
                }
            }
        } catch (Throwable $exP) {}
        $out['pending_accounts'] = [];
        $stq = db()->prepare("SELECT o.uniq, u.phone, u.sub_until FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='pending' AND o.created_at>? ORDER BY o.id ASC");
        $stq->execute([$since]);
        foreach ($stq->fetchAll(PDO::FETCH_ASSOC) ?: [] as $pa) $out['pending_accounts'][] = ['uniq' => (string)$pa['uniq'], 'phone' => (string)$pa['phone'], 'sub_until' => (int)$pa['sub_until'], 'sub_until_br' => $pa['sub_until'] ? date('d/m/Y H:i', (int)$pa['sub_until']) : '', 'sub_active' => (int)$pa['sub_until'] > time()];
        // ---- Assinaturas (orders) ----
        $st = db()->prepare("SELECT * FROM orders WHERE status='pending' AND created_at>? ORDER BY created_at ASC, id ASC");
        $st->execute([$since]); $pend = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $assign = server_release365_assign_orphans($pend, $payments, 'assinatura');
        foreach ($pend as $order) {
            $out['checked']++;
            $pid = (string)($order['provider_id'] ?? '');
            $diag = null; $usedId = '';
            if ($pid !== '') {
                $diag = livepix_diagnose_payment($pid, (string)$order['uniq']);
                if ($diag !== null && !empty($diag['paid']) && ($diag['amount_cents'] === null || (int)$diag['amount_cents'] === (int)$order['amount_cents']) && !livepix_payment_already_used($pid)) {
                    $usedId = $pid;
                } elseif ($diag !== null && !empty($diag['paid']) && livepix_payment_already_used($pid)) {
                    pay_log('nº 365 servidor: cobrança ' . $pid . ' do pedido ' . $order['uniq'] . ' já foi consumida por outro pedido pago — não libera de novo');
                }
            }
            $out['diagnostics'][] = ['type' => 'assinatura', 'uniq' => (string)$order['uniq'], 'amount_cents' => (int)$order['amount_cents'], 'provider_id' => $pid, 'created_br' => date('d/m H:i', (int)$order['created_at']), 'diag' => $diag === null ? null : ['http' => $diag['http'] ?? null, 'raw' => $diag['raw'] ?? '', 'amount_cents' => $diag['amount_cents'] ?? null, 'status' => (string)($diag['status'] ?? ''), 'proof_present' => (($diag['proof'] ?? '') !== ''), 'paid' => !empty($diag['paid']), 'reference' => (string)($diag['reference'] ?? '')], 'orphan_assigned' => isset($assign[(int)$order['id']]) ? (string)$assign[(int)$order['id']]['id'] : ''];
            if ($usedId === '' && isset($assign[(int)$order['id']])) {
                $cand = $assign[(int)$order['id']];
                $diag2 = livepix_diagnose_payment((string)$cand['id'], (string)$order['uniq']);
                $d = $diag2 ?? $cand;
                if (!empty($d['paid']) && ($d['amount_cents'] === null || (int)$d['amount_cents'] === (int)$order['amount_cents']) && !livepix_payment_already_used((string)$cand['id'])) {
                    db()->prepare("UPDATE orders SET provider_id=? WHERE id=? AND status='pending'")->execute([(string)$cand['id'], (int)$order['id']]);
                    $order['provider_id'] = (string)$cand['id']; $usedId = (string)$cand['id']; $diag = $d;
                    pay_log('nº 365 servidor: pagamento órfão ' . $usedId . ' casado com o pedido ' . $order['uniq'] . ' por evidência do servidor (reference/horário, valor exato, não consumido) — liberando');
                }
            }
            if ($usedId === '') continue;
            if (!activate_paid_order($order, $usedId, 'liberação pelo servidor nº 365')) continue;
            $st2 = db()->prepare("SELECT o.status, u.id AS uid, u.phone, u.sub_until, u.plan_label FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=?");
            $st2->execute([(int)$order['id']]); $v = $st2->fetch(PDO::FETCH_ASSOC);
            if ($v && $v['status'] === 'paid') {
                $rec = ['type' => 'assinatura', 'uniq' => (string)$order['uniq'], 'payment_id' => $usedId,
                    'amount_cents' => (int)$order['amount_cents'], 'user_id' => (int)$v['uid'], 'phone' => (string)$v['phone'],
                    'sub_until' => (int)$v['sub_until'], 'sub_until_br' => date('d/m/Y H:i', (int)$v['sub_until']),
                    'api_paid' => true, 'api_amount_cents' => $diag['amount_cents'] ?? null,
                    'api_status' => (string)($diag['status'] ?? ''), 'api_proof_present' => (($diag['proof'] ?? '') !== ''),
                    'api_reference' => (string)($diag['reference'] ?? '')];
                $out['released'][] = $rec;
                pay_log('nº 365 servidor: LIBERADO pedido ' . $rec['uniq'] . ' — conta ' . $rec['phone'] . ' (user ' . $rec['user_id'] . '), pagamento ' . $usedId . ', assinatura ativa até ' . $rec['sub_until_br'] . ' (conferido na base: pedido paid + sub_until atualizado)');
            }
        }
        // ---- Exclusivo (exclusive_purchases): mesmo caminho, no seu pedido ----
        $st = db()->prepare("SELECT * FROM exclusive_purchases WHERE status='pending' AND created_at>? ORDER BY created_at ASC, id ASC");
        $st->execute([$since]); $pendX = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $assignX = server_release365_assign_orphans($pendX, $payments, 'exclusivo');
        foreach ($pendX as $buy) {
            $out['checked']++;
            $pid = (string)($buy['provider_id'] ?? ''); $usedId = ''; $diag = null;
            if ($pid !== '') {
                $diag = livepix_diagnose_payment($pid, (string)$buy['uniq']);
                if ($diag !== null && !empty($diag['paid']) && ($diag['amount_cents'] === null || (int)$diag['amount_cents'] === (int)$buy['amount_cents']) && !livepix_payment_already_used($pid)) $usedId = $pid;
            }
            $out['diagnostics'][] = ['type' => 'exclusivo', 'uniq' => (string)$buy['uniq'], 'amount_cents' => (int)$buy['amount_cents'], 'provider_id' => $pid, 'created_br' => date('d/m H:i', (int)$buy['created_at']), 'diag' => $diag === null ? null : ['http' => $diag['http'] ?? null, 'raw' => $diag['raw'] ?? '', 'amount_cents' => $diag['amount_cents'] ?? null, 'status' => (string)($diag['status'] ?? ''), 'proof_present' => (($diag['proof'] ?? '') !== ''), 'paid' => !empty($diag['paid']), 'reference' => (string)($diag['reference'] ?? '')], 'orphan_assigned' => isset($assignX[(int)$buy['id']]) ? (string)$assignX[(int)$buy['id']]['id'] : ''];
            if ($usedId === '' && isset($assignX[(int)$buy['id']])) {
                $cand = $assignX[(int)$buy['id']];
                $diag2 = livepix_diagnose_payment((string)$cand['id'], (string)$buy['uniq']);
                $d = $diag2 ?? $cand;
                if (!empty($d['paid']) && ($d['amount_cents'] === null || (int)$d['amount_cents'] === (int)$buy['amount_cents']) && !livepix_payment_already_used((string)$cand['id'])) {
                    db()->prepare("UPDATE exclusive_purchases SET provider_id=? WHERE id=? AND status='pending'")->execute([(string)$cand['id'], (int)$buy['id']]);
                    $buy['provider_id'] = (string)$cand['id']; $usedId = (string)$cand['id']; $diag = $d;
                    pay_log('nº 365 servidor: pagamento órfão ' . $usedId . ' casado com a compra do Exclusivo ' . $buy['uniq'] . ' por evidência do servidor (reference/horário, valor exato, não consumido) — liberando');
                }
            }
            if ($usedId === '') continue;
            if (!activate_paid_exclusive($buy, $usedId, 'liberação pelo servidor nº 365')) continue;
            $st2 = db()->prepare("SELECT status FROM exclusive_purchases WHERE id=?"); $st2->execute([(int)$buy['id']]);
            if ((string)$st2->fetchColumn() === 'paid') {
                $out['released'][] = ['type' => 'exclusivo', 'uniq' => (string)$buy['uniq'], 'payment_id' => $usedId,
                    'amount_cents' => (int)$buy['amount_cents'], 'user_id' => (int)$buy['user_id'],
                    'api_paid' => true, 'api_amount_cents' => $diag['amount_cents'] ?? null,
                    'api_status' => (string)($diag['status'] ?? ''), 'api_proof_present' => (($diag['proof'] ?? '') !== ''),
                    'api_reference' => (string)($diag['reference'] ?? '')];
                pay_log('nº 365 servidor: LIBERADO Exclusivo ' . $buy['uniq'] . ' — conta user ' . (int)$buy['user_id'] . ', pagamento ' . $usedId . ' (conferido na base: compra paid)');
            }
        }
    } catch (Throwable $ex) { pay_log('nº 365 servidor: rodada falhou: ' . $ex->getMessage()); }
    set_setting('release365_last_run', (string)time());
    set_setting('release365_last_result', (string)json_encode($out, JSON_UNESCAPED_UNICODE));
    if (!$out['released']) pay_log('nº 365 servidor: rodada sem liberação — ' . $out['checked'] . ' pendente(s) diagnosticado(s), nenhum pagamento pago de valor exato não consumido casou (respostas exatas da API acima, por cobrança)');
    return $out;
}
// ---------- Nº 344 (dono, 27/12): TODA assinatura concluída APARECE no admin ----------
// Regra firme: pagamento confirmado => pedido 'paid' + users.sub_until
// atualizado => a pessoa aparece na área de assinantes do admin com
// QUEM é (WhatsApp), plano e validade — inclusive assinatura de TESTE
// do dono, que entra na LISTAGEM marcada como TESTE (só fica fora de
// receita/estatísticas públicas, pra não inflar número real).
// Ativação ÚNICA e idempotente, usada pelo webhook, pela página de
// confirmação (reconciliação) e pela autocorreção horária: se o webhook
// falhar/atrasar, a assinatura NÃO some — a reconciliação consulta a
// cobrança na API oficial e ativa aqui, do mesmo jeito.
function activate_paid_order(array $order, string $providerRef, string $source): bool {
    if ((string)($order['status'] ?? '') === 'paid') return true;
    $st = db()->prepare("SELECT * FROM plans WHERE id=?"); $st->execute([(int)$order['plan_id']]);
    $plan = $st->fetch(PDO::FETCH_ASSOC);
    $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([(int)$order['user_id']]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$plan || !$u) { pay_log('nº 344: ativação abortada (' . $source . '): plano ou conta sumiu no pedido ' . ($order['uniq'] ?? '?')); return false; }
    db()->prepare("UPDATE orders SET status='paid', paid_at=?, provider_ref=? WHERE id=? AND status<>'paid'")
        ->execute([time(), $providerRef !== '' ? $providerRef : (string)($order['provider_id'] ?? ''), (int)$order['id']]);
    $until = max(time(), (int)$u['sub_until']) + (int)$plan['days'] * 86400;
    db()->prepare("UPDATE users SET sub_until=?, plan_label=? WHERE id=?")
        ->execute([$until, $plan['label'], $u['id']]);
    notify_new_subscription($u, (string)$plan['label'], (int)$order['amount_cents'], (string)$order['uniq']);
    // Nº 344: conta de TESTE não gera sininho (owner_notify_user filtra),
    // mas a assinatura dela TEM que constar na listagem do admin — o
    // registro abaixo garante a trilha no pay_log/admin mesmo no teste.
    if (is_owner_test($u)) pay_log('nº 344: assinatura de TESTE confirmada (' . $source . ') — pedido ' . $order['uniq'] . ', conta ' . $u['phone'] . ', consta na lista de assinantes do admin marcada como TESTE até ' . date('d/m/Y', $until));
    pay_log('acesso liberado (+' . (int)$plan['days'] . ' dias, via ' . $source . '): pedido ' . $order['uniq'] . ' até ' . date('d/m/Y', $until));
    return true;
}
function reconcile_pending_order(array $order): bool {
    if ((string)($order['status'] ?? '') !== 'pending') return (string)($order['status'] ?? '') === 'paid';
    $pid = (string)($order['provider_id'] ?? '');
    if ($pid === '') return reconcile_order_via_orphan($order); // nº 362: sem cobrança guardada, só o casamento órfão pode achar o Pix pago
    $pay = livepix_get_payment($pid);
    if ($pay === null) return reconcile_order_via_orphan($order); // nº 362: consulta direta falhou — tenta a listagem da conta antes de desistir
    // Nº 361: valor só recusa se a API TROUXER um valor e ele divergir —
    // campo ausente não pode mais condenar uma cobrança paga.
    if ($pay['amount_cents'] !== null && (int)$pay['amount_cents'] !== (int)$order['amount_cents']) {
        pay_log('nº 344: reconciliação recusada — valor da cobrança ' . $pid . ' (' . $pay['amount_cents'] . ') difere do pedido ' . $order['uniq'] . ' (' . $order['amount_cents'] . ')');
        return false;
    }
    // Nº 361 (corrige o nº 356): a 'reference' que a API devolve é a
    // referência DO LIVPIX pra esta cobrança (= o próprio provider_id),
    // NÃO a uniq do pedido — a API v2 nem aceita reference nossa na
    // criação (só amount/currency/redirectUrl). Exigir ref == uniq
    // recusava toda cobrança real. Agora: ref só recusa se for uma uniq
    // DESTE site (dl…/dx…) de OUTRO pedido.
    $ref = (string)($pay['reference'] ?? '');
    if ($ref !== '' && $ref !== (string)($order['uniq'] ?? '') && $ref !== $pid
        && (str_starts_with($ref, 'dl') || str_starts_with($ref, 'dx'))) {
        pay_log('nº 361: reconciliação recusada — reference da cobrança ' . $pid . ' (' . $ref . ') é de outro pedido, não do ' . ($order['uniq'] ?? '?'));
        return false;
    }
    // Nº 361: pago pelo formato REAL da API (status pago OU proof —
    // ver livepix_get_payment). Sem um dos dois, nada ativa.
    if (!empty($pay['paid'])) return activate_paid_order($order, $pid, 'reconciliação nº 344/356/361');
    // Nº 362: a cobrança DESTE pedido consta não paga, mas o dono
    // confirmou que o dinheiro CAIU no LivePix — o Pix pode ter sido
    // pago numa cobrança irmã/órfã que o site não guardou. Última
    // rede: procurar o pagamento órfão pago de valor exato na conta.
    return reconcile_order_via_orphan($order);
}
// Nº 362: casamento órfão da ASSINATURA — pagamento pago no LivePix,
// valor exato do pedido, ainda não consumido por nenhum outro pedido,
// candidato ÚNICO na listagem da conta. Achou: amarra o id órfão a
// ESTE pedido (provider_id/provider_ref) e ativa pelos 30 dias do
// plano, pelo caminho único de ativação (idempotente).
function reconcile_order_via_orphan(array $order): bool {
    try {
        // Nº 364: pagamento ÓRFÃO não traz conta nenhuma — se houver
        // OUTRO pendente do mesmo valor, o automático NÃO escolhe
        // entre contas (era a ambiguidade que travava a compra paga
        // do dono entre os vários testes de R$ 19,90): registra os
        // candidatos e só a liberação MANUAL do dono no admin, no
        // pedido exato, resolve (manual_reconcile_order364).
        $pend364 = pending_same_amount_364((int)$order['amount_cents']);
        if ($pend364['total'] > 1) { pay_log('nº 364: casamento órfão automático NÃO liberou o pedido ' . ($order['uniq'] ?? '?') . ' — ambiguidade de pendentes: ' . $pend364['total'] . ' pendentes de ' . (int)$order['amount_cents'] . ' centavos nos últimos 7 dias (pedidos: ' . implode(',', $pend364['orders']) . '; exclusivo: ' . implode(',', $pend364['exclusive']) . '); liberação só manual no admin, no pedido certo'); return false; }
        $orphan = livepix_find_orphan_payment((int)$order['amount_cents'], (int)($order['created_at'] ?? 0), (string)($order['provider_id'] ?? ''));
        if (!$orphan) return false;
        db()->prepare("UPDATE orders SET provider_id=? WHERE id=? AND status='pending'")
            ->execute([$orphan['id'], (int)$order['id']]);
        pay_log('nº 362: pagamento órfão ' . $orphan['id'] . ' casado com o pedido ' . $order['uniq'] . ' (valor exato, pago no LivePix, não consumido) — liberando');
        return activate_paid_order($order, $orphan['id'], 'casamento órfão nº 362');
    } catch (Throwable $ex) { return false; }
}
function reconcile_exclusive_via_orphan(array $buy): bool {
    try {
        $orphan = livepix_find_orphan_payment((int)$buy['amount_cents'], (int)($buy['created_at'] ?? 0), (string)($buy['provider_id'] ?? ''));
        if (!$orphan) return false;
        db()->prepare("UPDATE exclusive_purchases SET provider_id=? WHERE id=? AND status='pending'")
            ->execute([$orphan['id'], (int)$buy['id']]);
        pay_log('nº 362: pagamento órfão ' . $orphan['id'] . ' casado com a compra do Exclusivo ' . $buy['uniq'] . ' (valor exato, pago no LivePix, não consumido) — liberando');
        return activate_paid_exclusive($buy, $orphan['id'], 'casamento órfão nº 362');
    } catch (Throwable $ex) { return false; }
}
// ---------- Nº 345 (dono, 27/12): VENDIDO HOJE = LÍQUIDO, COM TESTE ----------
// (1) LÍQUIDO: o 'Vendido hoje' do admin mostra quanto ficou pro dono,
// já sem os 5% da taxa do LivePix. O desconto é sobre a SOMA do dia
// (somou as vendas, desconta 5%, mostra o líquido) — nunca o bruto.
// (2) TESTE CONTA NO VENDIDO HOJE: a compra de teste do dono é venda
// confirmada e entra na soma do dia igual às outras (o filtro que
// excluía is_test/telefone de teste NÃO vale pro 'Vendido hoje').
// (3) NO MESMO MOMENTO: venda paga mas ainda 'pending' porque o webhook
// não chegou é reconciliada na hora (assinatura E item do Exclusivo)
// antes do admin somar — ver reconcile_recent_pending_sales().
function net_after_livepix_cents(int $grossCents): int {
    if ($grossCents <= 0) return 0;
    return (int)round($grossCents * 0.95);
}
function activate_paid_exclusive(array $buy, string $providerRef, string $source): bool {
    if ((string)($buy['status'] ?? '') === 'paid') return true;
    db()->prepare("UPDATE exclusive_purchases SET status='paid', paid_at=?, provider_ref=? WHERE id=? AND status<>'paid'")
        ->execute([time(), $providerRef !== '' ? $providerRef : (string)($buy['provider_id'] ?? ''), (int)$buy['id']]);
    $st = db()->prepare("SELECT * FROM users WHERE id=?"); $st->execute([(int)$buy['user_id']]);
    if ($bu = $st->fetch(PDO::FETCH_ASSOC)) notify_new_exclusive($bu, (int)$buy['amount_cents'], (string)$buy['uniq']);
    pay_log('exclusivo liberado (via ' . $source . '): item ' . ($buy['post_id'] ?? '?') . ' compra ' . ($buy['uniq'] ?? '?'));
    return true;
}
function reconcile_pending_exclusive(array $buy): bool {
    if ((string)($buy['status'] ?? '') !== 'pending') return (string)($buy['status'] ?? '') === 'paid';
    $pid = (string)($buy['provider_id'] ?? '');
    if ($pid === '') return reconcile_exclusive_via_orphan($buy); // nº 362
    $pay = livepix_get_payment($pid);
    if ($pay === null) return reconcile_exclusive_via_orphan($buy); // nº 362
    // Nº 361: idem assinatura — valor só recusa se vier e divergir;
    // reference do LivePix (= provider_id) não é a uniq da compra.
    if ($pay['amount_cents'] !== null && (int)$pay['amount_cents'] !== (int)$buy['amount_cents']) {
        pay_log('nº 345: reconciliação do Exclusivo recusada — valor da cobrança ' . $pid . ' (' . $pay['amount_cents'] . ') difere da compra ' . $buy['uniq'] . ' (' . $buy['amount_cents'] . ')');
        return false;
    }
    $ref = (string)($pay['reference'] ?? '');
    if ($ref !== '' && $ref !== (string)($buy['uniq'] ?? '') && $ref !== $pid
        && (str_starts_with($ref, 'dl') || str_starts_with($ref, 'dx'))) {
        pay_log('nº 361: reconciliação do Exclusivo recusada — reference da cobrança ' . $pid . ' (' . $ref . ') é de outra compra, não da ' . ($buy['uniq'] ?? '?'));
        return false;
    }
    if (!empty($pay['paid'])) return activate_paid_exclusive($buy, $pid, 'reconciliação nº 345/356/361');
    return reconcile_exclusive_via_orphan($buy); // nº 362: idem assinatura — Pix pago pode estar numa cobrança órfã
}
function reconcile_recent_pending_sales(): void {
    try {
        $since = time() - 7 * 86400;
        // Nº 362: SEM o filtro provider_id<>'' — pedido sem cobrança
        // guardada também entra, porque é justamente ele que o
        // casamento órfão precisa alcançar.
        $pend = db()->query("SELECT * FROM orders WHERE status='pending' AND created_at>$since ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pend as $po) reconcile_pending_order($po);
        $pendX = db()->query("SELECT * FROM exclusive_purchases WHERE status='pending' AND created_at>$since ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pendX as $px) reconcile_pending_exclusive($px);
    } catch (Throwable $ex) {}
}
// ---------- Nº 320 (dono, 27/12): preço SEMPRE o atual do ADMIN ----------
// Pedido/compra PENDENTE acompanha o preço que o dono salvar no admin:
// se o preço atual (plano ou item do Exclusivo) for diferente do valor
// gravado no pedido pendente, o valor do pedido é atualizado e a cobrança
// antiga (provider_id/checkout_url, criada com o valor velho) é descartada
// — a próxima cobrança nasce com o valor novo. Pedido PAGO nunca muda:
// quem já pagou mantém exatamente o que contratou.
function refresh_pending_order_amount(array $order, int $currentCents): array {
    if ((string)($order['status'] ?? 'pending') !== 'pending') return $order;
    if ($currentCents <= 0 || (int)$order['amount_cents'] === $currentCents) return $order;
    db()->prepare("UPDATE orders SET amount_cents=?, provider_id='', checkout_url='' WHERE id=? AND status='pending'")
        ->execute([$currentCents, (int)$order['id']]);
    $order['amount_cents'] = $currentCents; $order['provider_id'] = ''; $order['checkout_url'] = '';
    pay_log('nº 320: pedido pendente ' . ($order['uniq'] ?? '') . ' atualizado pro preço atual do admin (' . $currentCents . ' centavos); cobrança antiga descartada');
    return $order;
}
function refresh_pending_exclusive_amount(array $buy, int $currentCents): array {
    if ((string)($buy['status'] ?? 'pending') !== 'pending') return $buy;
    if ($currentCents <= 0 || (int)$buy['amount_cents'] === $currentCents) return $buy;
    db()->prepare("UPDATE exclusive_purchases SET amount_cents=?, provider_id='', checkout_url='' WHERE id=? AND status='pending'")
        ->execute([$currentCents, (int)$buy['id']]);
    $buy['amount_cents'] = $currentCents; $buy['provider_id'] = ''; $buy['checkout_url'] = '';
    pay_log('nº 320: compra pendente do Exclusivo ' . ($buy['uniq'] ?? '') . ' atualizada pro preço atual do admin (' . $currentCents . ' centavos); cobrança antiga descartada');
    return $buy;
}
// Endereço da cobrança DESTE pedido: reusa a cobrança já criada (pedido
// pendente não gera cobrança nova) ou cria uma nova com o valor do pedido.
// Nº 320: antes de reusar/criar, o valor do pedido pendente é conferido com
// o preço ATUAL do plano no admin — mudou no admin, a cobrança sai nova.
function livepix_checkout_for_order(array $order): ?string {
    $st = db()->prepare("SELECT price_cents FROM plans WHERE id=?"); $st->execute([(int)($order['plan_id'] ?? 0)]);
    $cur = $st->fetchColumn();
    if ($cur !== false) $order = refresh_pending_order_amount($order, (int)$cur);
    if (!empty($order['checkout_url']) && !empty($order['provider_id'])) return (string)$order['checkout_url'];
    $pay = livepix_create_payment((int)$order['amount_cents'], site_url('confirmar.php?o=' . urlencode((string)$order['uniq'])), (string)$order['uniq']);
    if (!$pay) return null;
    db()->prepare("UPDATE orders SET provider_id=?, checkout_url=? WHERE id=?")
        ->execute([$pay['id'], $pay['url'], (int)$order['id']]);
    return $pay['url'];
}
function livepix_checkout_for_exclusive(array $buy): ?string {
    // Nº 320: idem assinatura — confere o preço ATUAL do item no admin
    // (posts.price_cents) antes de reusar/criar a cobrança do pendente.
    $st = db()->prepare("SELECT price_cents FROM posts WHERE id=?"); $st->execute([(int)($buy['post_id'] ?? 0)]);
    $cur = $st->fetchColumn();
    if ($cur !== false) $buy = refresh_pending_exclusive_amount($buy, (int)$cur);
    if (!empty($buy['checkout_url']) && !empty($buy['provider_id'])) return (string)$buy['checkout_url'];
    $pay = livepix_create_payment((int)$buy['amount_cents'], site_url('confirmar-exclusivo.php?o=' . urlencode((string)$buy['uniq'])), (string)$buy['uniq']);
    if (!$pay) return null;
    db()->prepare("UPDATE exclusive_purchases SET provider_id=?, checkout_url=? WHERE id=?")
        ->execute([$pay['id'], $pay['url'], (int)$buy['id']]);
    return $pay['url'];
}
function csrf(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_ok(): bool {
    start_session();
    return !empty($_POST['csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['csrf']);
}
function age_confirmed(): bool {
    // Nº 381: portão desligado pela chave = entrada liberada direto,
    // sem apagar a confirmação (sessão/cookie seguem valendo ao religar).
    if (!age_gate_enabled()) return true;
    start_session();
    return !empty($_SESSION['age18']) || !empty($_COOKIE['age18']);
}
function money(int $cents): string { return 'R$ ' . number_format($cents / 100, 2, ',', '.'); }

// Pedido nº 275 (dono, 26/12), ajustado pelo nº 292 (dono, 26/12): contador
// PÚBLICO de assinantes com base de exibição de 192 — decisão expressa do dono.
// SÓ exibição na página pública (versão visitante): mostra 192 + assinantes
// reais, crescendo com as vendas.
// O ADMIN e as estatísticas internas NÃO usam esta função: lá os números
// continuam os reais (assinantes reais e receita real), sem inflar nada.
const PUBLIC_SUBSCRIBER_BASE = 192;
function public_subscribers_count(int $real): int {
    return PUBLIC_SUBSCRIBER_BASE + max(0, $real);
}

// ---------- Modelo avulso nº 270: 30 dias por pagamento único ----------
function avulso_plan(): ?array {
    // Nº 326: plano unico = o plano ATIVO do admin (primeiro por id). Sem
    // travar dias nem preco no codigo: o que o dono salvar no admin e o
    // que vale, na hora, em todo o site.
    $st = db()->prepare("SELECT * FROM plans WHERE active=1 ORDER BY id LIMIT 1");
    $st->execute(); return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
// ---------- Nº 326 (dono, 27/12): PRECO/DIAS = FONTE UNICA NO ADMIN ----------
// Regra permanente: mudou o preco (ou os dias) no admin, TUDO acompanha
// sozinho — cobranca, botao de assinar, pagina de vendas, checkout, termos,
// FAQ, conta, lembretes e TODAS as falas da conversa (assinatura e itens do
// Exclusivo). Nenhum preco pode ficar escrito fixo em codigo ou texto:
// todo lugar que mostra preco/dias usa ESTES helpers, que leem o banco na
// hora (plans.price_cents / plans.days; Exclusivo: posts.price_cents).
// Sem plano ativo, o preco NAO e inventado: volta '' e a tela omite o valor.
function plan_price_cents(): ?int { $p = avulso_plan(); return $p ? (int)$p['price_cents'] : null; }
function plan_price_txt(): string { $c = plan_price_cents(); return $c === null ? '' : money($c); }
// Nº 438 (dono, 30/12): TEXTO DO BOTÃO DE ASSINATURA editável no admin
// (Configurações, setting 'subscribe_btn_text'). Valor inicial/padrão:
// 'Ver fotos por {preco}' — o texto atual do botão (nº 380). O perfil lê
// o setting do banco A CADA requisição (sem cache, regra do nº 353), então
// salvou no admin, mudou na hora. Se o texto contiver {preco}, ele é
// substituído pelo preço ATUAL do admin (plan_price_txt(), nº 320/326);
// sem plano/preço, o {preco} sai vazio e os espaços sobrando são limpos.
// Texto salvo vazio volta ao padrão. Vale SÓ pro botão principal do
// perfil (assinar.php); o 'Pagar com Pix' do checkout não usa isto.
function subscribe_btn_template(): string {
    $t = trim((string)setting('subscribe_btn_text', ''));
    return $t !== '' ? $t : 'Ver fotos por {preco}';
}
function subscribe_button_text(): string {
    $t = subscribe_btn_template();
    $price = plan_price_txt();
    $t = str_replace('{preco}', $price, $t);
    if ($price === '') $t = trim(preg_replace('/\s+/', ' ', $t));
    return $t !== '' ? $t : 'Assinar';
}
function plan_days(): int { $p = avulso_plan(); return $p ? max(0, (int)$p['days']) : 0; }
function plan_days_txt(): string { $d = plan_days(); return $d > 0 ? $d . ' dias' : 'o periodo do plano'; }
function plan_per_day_txt(): string {
    $c = plan_price_cents(); $d = plan_days();
    if ($c === null || $d <= 0) return '';
    return money((int)round($c / $d));
}
function exclusive_price_txt(array $p): string { return money((int)($p['price_cents'] ?? 0)); }
function has_exclusive_access(?array $u, array $p): bool {
    if (!$u) return false;
    if (is_owner($u) || is_owner_test($u)) return true;
    if ((int)($p['exclusive'] ?? 0) !== 1) return has_active_sub($u);
    $st = db()->prepare("SELECT id FROM exclusive_purchases WHERE user_id=? AND post_id=? AND status='paid'");
    $st->execute([$u['id'], (int)$p['id']]);
    return (bool)$st->fetchColumn();
}
function sub_days_left(array $u): int {
    return (int)ceil(((int)$u['sub_until'] - time()) / 86400);
}
// Nº 322 (dono, 27/12): BARRINHA DE DIAS RESTANTES — tem que aparecer na
// conta de todo assinante (conta.php) e no perfil do assinante (index.php),
// mostrando os dias restantes do total do plano (30) e o aviso quando
// faltam 5 dias ou menos (nº 270). Conta permanente (teste do dono nº 273
// e conta do dono): barrinha CHEIA (100%) com aviso de acesso permanente,
// sem vencimento, pra ele conseguir ver e testar.
function sub_bar_html(?array $u): string {
    if (!$u) return '';
    $plan = avulso_plan();
    $total = $plan ? max(1, (int)$plan['days']) : 30;
    if (is_owner_test($u) || is_owner($u)) {
        return '<div class="subbar subbar-perm" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" aria-label="Acesso permanente, sem vencimento">'
            . '<div class="subbar-head"><strong>Acesso permanente</strong><span>sem vencimento</span></div>'
            . '<div class="subbar-track"><div class="subbar-fill" style="width:100%"></div></div>'
            . '<p class="subbar-note">Barrinha cheia: esta conta tem acesso permanente a todo o conteúdo, sem vencimento.</p></div>';
    }
    if (has_active_sub($u)) {
        $dl = max(0, sub_days_left($u));
        $pct = max(0, min(100, (int)round($dl * 100 / $total)));
        $warn = $dl <= 5;
        $h = '<div class="subbar' . ($warn ? ' subbar-warn' : '') . '" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100" aria-label="' . $dl . ' de ' . $total . ' dias restantes">'
            . '<div class="subbar-head"><strong>' . $dl . ($dl === 1 ? ' dia restante' : ' dias restantes') . '</strong><span>de ' . $total . ' dias</span></div>'
            . '<div class="subbar-track"><div class="subbar-fill" style="width:' . $pct . '%"></div></div>'
            . '<p class="subbar-note">Acesso ativo até ' . date('d/m/Y', (int)$u['sub_until']) . '.</p>';
        if ($warn) $h .= '<p class="subbar-note subbar-warn-note"><strong>Seu acesso acaba em ' . $dl . ($dl === 1 ? ' dia' : ' dias') . '</strong> — renove agora e os ' . $total . ' dias somam a partir do vencimento.</p>';
        return $h . '</div>';
    }
    if ((int)($u['sub_until'] ?? 0) > 0) {
        return '<div class="subbar subbar-warn" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="0 de ' . $total . ' dias restantes">'
            . '<div class="subbar-head"><strong>0 dias restantes</strong><span>de ' . $total . ' dias</span></div>'
            . '<div class="subbar-track"><div class="subbar-fill" style="width:0%"></div></div>'
            . '<p class="subbar-note">Seu acesso venceu em ' . date('d/m/Y', (int)$u['sub_until']) . '.</p></div>';
    }
    return '<div class="subbar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="0 de ' . $total . ' dias restantes">'
        . '<div class="subbar-head"><strong>0 dias restantes</strong><span>de ' . $total . ' dias</span></div>'
        . '<div class="subbar-track"><div class="subbar-fill" style="width:0%"></div></div>'
        . '<p class="subbar-note">Você ainda não liberou seu acesso.</p></div>';
}
// Envia o lembrete de vencimento pelo WhatsApp usando a API do chip que o dono
// configurar no admin (URL + token). Sem config, registra como 'na_fila' e o
// admin enxerga a pendência — nunca finge que enviou.
function send_whatsapp_reminder(array $u, string $msg): string {
    $url = trim(setting('wa_api_url', ''));
    if ($url === '') return 'na_fila';
    $payload = json_encode(['phone' => preg_replace('/\D/', '', (string)$u['phone']), 'number' => preg_replace('/\D/', '', (string)$u['phone']), 'message' => $msg, 'text' => $msg]);
    $headers = "Content-Type: application/json\r\n";
    $token = trim(setting('wa_api_token', ''));
    if ($token !== '') $headers .= "Authorization: Bearer " . $token . "\r\n";
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => $headers, 'content' => $payload, 'timeout' => 10, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $mm)) $code = (int)$mm[1];
    return ($res !== false && $code >= 200 && $code < 300) ? 'enviado' : 'erro';
}

// ---------- Otimizador de imagens (WebP no tamanho real de exibição) ----------
// Nº 297 (dono, 27/12): CORREÇÃO do envio que ficava CARREGANDO PRA SEMPRE.
// Causas encontradas: (1) nenhum ponto de envio conferia o erro/tamanho do
// upload — foto maior que o limite do PHP chegava vazia ou nem chegava e a
// página só recarregava (ou ficava esperando), sem mensagem nenhuma;
// (2) o otimizador carregava a foto INTEIRA na memória (GD) sem nenhum
// limite prévio — foto grande de celular (iPhone: 24–48 MP, vários MB)
// estourava a memória/tempo do servidor e a resposta nunca voltava;
// (3) formato HEIC/HEIF do iPhone não é aceito pelo GD e caía no mesmo
// silêncio. Correção: validação ANTES de decodificar (erro do PHP, tamanho
// em MB, dimensões e total de pixels), mensagem CLARA de cada falha,
// teto de pixels com redução prévia e salvamento conferido (imagewebp
// precisa retornar true e o arquivo existir). Nada aqui pode travar:
// qualquer problema vira retorno null + motivo em upload_last_error().
const UPLOAD_MAX_BYTES = 20 * 1024 * 1024; // 20 MB por imagem
const UPLOAD_MAX_PIXELS = 24000000;        // 24 MP — acima disso, erro claro
function upload_last_error(string $set = ''): string {
    static $err = '';
    if ($set !== '') $err = $set;
    return $err;
}
function upload_error_message(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'A imagem é grande demais pro servidor. Envie uma foto menor (até 20 MB).',
        UPLOAD_ERR_PARTIAL => 'O envio foi interrompido no meio. Confira sua internet e tente de novo.',
        UPLOAD_ERR_NO_FILE => 'Nenhuma imagem foi escolhida. Toque no campo da foto e escolha uma imagem.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'O servidor não conseguiu gravar a imagem agora. Tente de novo em alguns instantes.',
        default => 'Não consegui receber essa imagem. Tente de novo.',
    };
}
// Valida um item de $_FILES SEM decodificar nada. Retorna '' se está ok
// ou a mensagem clara do problema.
function validate_image_upload(array $f): string {
    $code = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) return upload_error_message($code);
    if (empty($f['tmp_name']) || !is_uploaded_file((string)$f['tmp_name'])) return 'Não consegui receber essa imagem. Tente de novo.';
    $size = (int)($f['size'] ?? 0);
    if ($size <= 0) return 'A imagem chegou vazia. Escolha outra foto.';
    if ($size > UPLOAD_MAX_BYTES) return 'A imagem é grande demais (' . number_format($size / 1048576, 1, ',', '.') . ' MB). Envie uma foto de até 20 MB.';
    $name = strtolower((string)($f['name'] ?? ''));
    if (preg_match('/\.(heic|heif)$/', $name)) return 'Essa foto está no formato do iPhone (HEIC), que o site não aceita. No iPhone: Ajustes > Câmera > Formatos > "Mais compatível", ou envie um print/JPG da foto.';
    $info = @getimagesize((string)$f['tmp_name']);
    if (!$info) return 'Arquivo de imagem inválido. Envie uma foto JPG, PNG ou WebP.';
    if (!in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) return 'Formato não aceito. Envie uma foto JPG, PNG ou WebP.';
    if ((int)$info[0] * (int)$info[1] > UPLOAD_MAX_PIXELS) return 'A foto tem resolução alta demais (' . (int)$info[0] . 'x' . (int)$info[1] . '). Envie uma versão menor da foto.';
    return '';
}
function optimize_image(string $tmp, string $destNoExt, int $maxW, int $maxH): ?string {
    $GLOBALS['__up_err'] = '';
    $fail = function (string $m): ?string { $GLOBALS['__up_err'] = $m; return null; };
    if (!is_file($tmp)) return $fail('Não consegui receber essa imagem. Tente de novo.');
    $fsize = (int)@filesize($tmp);
    if ($fsize > UPLOAD_MAX_BYTES) return $fail('A imagem é grande demais. Envie uma foto de até 20 MB.');
    $info = @getimagesize($tmp);
    if (!$info) return $fail('Arquivo de imagem inválido. Envie uma foto JPG, PNG ou WebP.');
    $w0 = (int)$info[0]; $h0 = (int)$info[1];
    if ($w0 < 1 || $h0 < 1) return $fail('Arquivo de imagem inválido. Envie uma foto JPG, PNG ou WebP.');
    if ($w0 * $h0 > UPLOAD_MAX_PIXELS) return $fail('A foto tem resolução alta demais (' . $w0 . 'x' . $h0 . '). Envie uma versão menor da foto.');
    $src = null;
    switch ($info['mime']) {
        case 'image/jpeg': $src = @imagecreatefromjpeg($tmp); break;
        case 'image/png':  $src = @imagecreatefrompng($tmp); break;
        case 'image/webp': $src = @imagecreatefromwebp($tmp); break;
        case 'image/gif':  $src = @imagecreatefromgif($tmp); break;
        default: return $fail('Formato não aceito. Envie uma foto JPG, PNG ou WebP (foto HEIC do iPhone precisa ser convertida pra JPG).');
    }
    if (!$src) return $fail('Não consegui abrir essa imagem. Tente outra foto (JPG ou PNG).');
    $w = imagesx($src); $h = imagesy($src);
    $scale = min(1, $maxW / max(1,$w), $maxH / max(1,$h));
    $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    if (!$dst) { imagedestroy($src); return $fail('O servidor ficou sem memória pra essa foto. Envie uma versão menor.'); }
    // Fundo branco pra PNG/GIF com transparência (WebP de capa/foto de perfil)
    $bg = imagecolorallocate($dst, 255, 255, 255); imagefill($dst, 0, 0, $bg);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $dest = $destNoExt . '.webp';
    $ok = @imagewebp($dst, $dest, 82);
    imagedestroy($src); imagedestroy($dst);
    if (!$ok || !is_file($dest) || (int)@filesize($dest) <= 0) return $fail('Não consegui salvar a imagem otimizada. Tente de novo.');
    return basename($dest);
}
// Ponto ÚNICO de envio de imagem do site (nº 297): valida o $_FILES,
// otimiza e devolve [nomeSalvo|null, mensagemDeErro]. Todo ponto de envio
// (postar no admin, capa/perfil e prévia do chat) passa por aqui — erro
// NUNCA é silêncio: sempre volta mensagem clara pra mostrar na tela.
function save_uploaded_image(array $f, string $destNoExt, int $maxW, int $maxH): array {
    $v = validate_image_upload($f);
    if ($v !== '') return [null, $v];
    $saved = optimize_image((string)$f['tmp_name'], $destNoExt, $maxW, $maxH);
    if ($saved) return [$saved, ''];
    $e = (string)($GLOBALS['__up_err'] ?? '');
    return [null, $e !== '' ? $e : 'Arquivo de imagem inválido. Envie uma foto (jpg, png ou webp).'];
}

function head(string $title, string $desc, string $path = '', string $ogImage = ''): void {
    $c = cfg(); $url = site_url($path);
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">';
    // Nº 315: trava crítica anti-rolagem-lateral JÁ no <head> (vale mesmo
    // com o CSS em cache antigo): nada passa da largura da tela.
    echo '<style>html,body{overflow-x:hidden;overflow-x:clip;width:100%;max-width:100%}img,video,svg,iframe,table{max-width:100%}</style>';
    echo '<title>' . e($title) . '</title>';
    echo '<meta name="description" content="' . e($desc) . '">';
    echo '<link rel="canonical" href="' . e($url) . '">';
    echo '<meta property="og:title" content="' . e($title) . '">';
    echo '<meta property="og:description" content="' . e($desc) . '">';
    echo '<meta property="og:url" content="' . e($url) . '">';
    // Nº 374 (dono, 28/12): prévia do link (og:image/twitter:image) só
    // quando a página passa uma imagem — no Presentinho é a foto que o
    // dono mandou, hospedada no próprio site em assets/.
    if ($ogImage !== '') {
        $ogImgUrl = site_url($ogImage);
        // Nº 384/385: largura/altura REAIS do arquivo no disco (o banner
        // do WhatsApp do perfil é 1290x355; a do Presentinho, 1290x1290,
        // segue igual).
        $ogW = 1290; $ogH = 1290;
        $ogSize = @getimagesize(__DIR__ . '/' . $ogImage);
        if (is_array($ogSize) && !empty($ogSize[0]) && !empty($ogSize[1])) { $ogW = (int)$ogSize[0]; $ogH = (int)$ogSize[1]; }
        echo '<meta property="og:image" content="' . e($ogImgUrl) . '">';
        echo '<meta property="og:image:type" content="image/jpeg">';
        echo '<meta property="og:image:width" content="' . $ogW . '">';
        echo '<meta property="og:image:height" content="' . $ogH . '">';
        echo '<meta name="twitter:card" content="summary_large_image">';
        echo '<meta name="twitter:title" content="' . e($title) . '">';
        echo '<meta name="twitter:description" content="' . e($desc) . '">';
        echo '<meta name="twitter:image" content="' . e($ogImgUrl) . '">';
    }
    echo '<meta name="rating" content="adult">';
    if (!empty($c['gsc_verification'])) echo $c['gsc_verification'];
    echo '<link rel="stylesheet" href="' . e(site_url('assets/style.css')) . '?v=388">';
    echo '</head><body>';
}
function foot(): void {
    $name = e(cfg()['site_name']);
    echo '<footer class="foot"><nav>'
        . '<a href="' . e(site_url('sobre.php')) . '">Sobre</a>'
        . '<a href="' . e(site_url('privacidade.php')) . '">Privacidade</a>'
        . '<a href="' . e(site_url('cookies.php')) . '">Cookies</a>'
        . '<a href="' . e(site_url('termos.php')) . '">Termos de Uso</a></nav>'
        . '<p>© ' . date('Y') . ' ' . $name . ' — Conteúdo exclusivo para maiores de 18 anos.</p></footer>';
    echo '<div id="cookiebar" class="cookiebar" hidden><p>Usamos cookies para o site funcionar e melhorar sua experiência. <a href="' . e(site_url('cookies.php')) . '" style="color:#fff;text-decoration:underline">Política de Cookies</a></p>'
        . '<div class="cb-btns"><button type="button" id="cb-accept">Aceitar</button>'
        . '<button type="button" id="cb-refuse">Recusar</button>'
        . '<button type="button" id="cb-config-btn" class="cb-ghost">Configurar</button></div>'
        . '<div class="cb-config" id="cb-config" hidden>'
        . '<label><input type="checkbox" checked disabled> Essenciais (login e segurança) — sempre ligados</label>'
        . '<label><input type="checkbox" id="cb-analytics"> Análise (medir visitas e melhorar o site)</label>'
        . '<label><input type="checkbox" id="cb-ads"> Anúncios</label>'
        . '<div class="cb-btns"><button type="button" id="cb-save">Salvar minha escolha</button></div></div></div>'
        . '<script>(function(){'
        . 'var bar=document.getElementById("cookiebar");if(!bar)return;'
        . 'function saved(){var v=null;try{v=localStorage.getItem("cookieConsent")}catch(e){}'
        . 'if(!v){var m=document.cookie.match(/(?:^|; )cookieConsent=([^;]*)/);if(m)v=decodeURIComponent(m[1])}return v}'
        . 'function hide(){bar.hidden=true;bar.style.display="none";document.body.classList.remove("cb-open")}'
        . 'function show(){bar.hidden=false;bar.style.display="";document.body.classList.add("cb-open")}'
        . 'window.cookieChoice=function(v){try{localStorage.setItem("cookieConsent",v)}catch(e){}'
        . 'var sec=(location.protocol==="https:")?";Secure":"";'
        . 'document.cookie="cookieConsent="+encodeURIComponent(v)+";max-age=31536000;path=/;SameSite=Lax"+sec;hide()};'
        . 'document.getElementById("cb-accept").addEventListener("click",function(){cookieChoice("all")});'
        . 'document.getElementById("cb-refuse").addEventListener("click",function(){cookieChoice("essential")});'
        . 'document.getElementById("cb-config-btn").addEventListener("click",function(){var p=document.getElementById("cb-config");p.hidden=!p.hidden});'
        . 'document.getElementById("cb-save").addEventListener("click",function(){'
        . 'var a=document.getElementById("cb-analytics").checked,d=document.getElementById("cb-ads").checked;'
        . 'cookieChoice("custom:analise="+(a?"1":"0")+",anuncios="+(d?"1":"0"))});'
        . 'if(saved()){hide()}else{show()}'
        . '})();</script>';
    // Nº 305 + Nº 377: clique REAL em qualquer botão marcado conta no
    // admin — data-buy (comprar) e data-track="nome" (assinar, whatsapp,
    // presentinho, navegação etc.). Envio por sendBeacon; se o navegador
    // RECUSAR o beacon (retorna false — acontece em navegadores internos
    // de apps, tipo o do Messenger, e era parte da subcontagem), cai pro
    // fetch keepalive. Um dos dois, nunca os dois (sem contar dobrado).
    echo '<script>(function(){var base="' . e(site_url('track.php?kind=')) . '";function send(kind){var u=base+encodeURIComponent(kind);var ok=false;try{if(navigator.sendBeacon){ok=navigator.sendBeacon(u)}}catch(e){}if(!ok){try{fetch(u,{method:"POST",keepalive:true}).catch(function(){})}catch(e){}}}document.addEventListener("click",function(ev){var el=ev.target&&ev.target.closest?ev.target.closest("[data-track],[data-buy]"):null;if(!el)return;var t=el.getAttribute("data-track");if(t)send(t);if(el.hasAttribute("data-buy")&&t!=="buy")send("buy");});})();</script>';
    // Nº 368 (dono, 28/12): máscara automática de WhatsApp/celular em TODO
    // campo de telefone do site (entrar/cadastro e qualquer outro campo
    // tel/phone): formata enquanto digita no padrão brasileiro
    // (85) 99188-6568 — parênteses no DDD, espaço, 5 dígitos, hífen,
    // 4 dígitos (fixo de 8 dígitos: 4+4). Só o VISUAL do campo muda:
    // o servidor continua recebendo e gravando só os dígitos com DDD
    // (entrar.php e o admin já fazem preg_replace('/\D/','') no POST).
    echo '<script>(function(){'
        . 'function fmt368(v){var d=(v||"").replace(/\D/g,"");if(d.length>11&&d.slice(0,2)==="55")d=d.slice(2);d=d.slice(0,11);if(!d)return "";if(d.length<=2)return "("+d;var dd=d.slice(0,2),r=d.slice(2);if(d.length<=10){if(r.length>4)r=r.slice(0,4)+"-"+r.slice(4)}else{if(r.length>5)r=r.slice(0,5)+"-"+r.slice(5)}return "("+dd+") "+r}'
        . 'function apply368(el){var f=fmt368(el.value);if(el.value!==f)el.value=f}'
        . 'function bind368(el){if(el.__mask368)return;el.__mask368=1;el.setAttribute("maxlength","15");apply368(el);el.addEventListener("input",function(){apply368(el)})}'
        . 'function scan368(){var list=document.querySelectorAll(\'input[type="tel"],input[name="phone"],input[name="wa_chip"]\');for(var i=0;i<list.length;i++)bind368(list[i])}'
        . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",scan368);else scan368();'
        . '})();</script>';
    echo '</body></html>';
}
