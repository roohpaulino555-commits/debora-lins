<?php
// Nº 439 (dono, 30/12): LINK EXCLUSIVO DO MESSENGER — /messenger
// Página de PASSAGEM no próprio site: quem abre cai no PERFIL dela
// (/perfil, via perfil.php), mas a PRÉVIA deste link é PRÓPRIA:
// og:image/twitter:image = a foto que o dono mandou pra este link
// (rosto dela, sensual e vestida), hospedada no site em
// assets/debora-previa-messenger.jpg. Título e descrição da prévia
// são os MESMOS textos neutros do perfil (Postagens, nº 324/314).
// A prévia do perfil em si (símbolo do WhatsApp, nº 437) NÃO muda,
// e a do Presentinho também não — só esta página passa a imagem nova.
// Como funciona sem brigar com o robô das redes: esta página NÃO faz
// redirect no servidor (um 301/302 faria o robô seguir pro perfil e
// ler a prévia DE LÁ). Ela entrega o HTML com as tags og da foto nova
// e manda o navegador da PESSOA pro perfil por JS (location.replace)
// + meta refresh de reserva; robô de prévia não executa nenhum dos
// dois e enxerga só a foto nova. Sem portão de idade aqui: quem cai
// no perfil passa pelo portão 18+ lá, como em qualquer entrada.
// Contagem: a visita conta como visita ao PERFIL — track_visit() e
// track_page('perfil'), igual a abrir /perfil (robôs são ignorados
// pelo próprio rastreador, nº 377). Sem AdSense (site adulto).
require __DIR__ . '/lib.php';
start_session();
entry_mark_seen(); // abrir este link já conta como visita conhecida
track_visit(); // visita real do site (1 por visitante/dia)
track_page('perfil'); // nº 439 + nº 377: entrada + visualização contadas como PERFIL
$perfilUrl439 = site_url('perfil.php');
head('Postagens — Débora Lins', 'Feed de publicações da Débora Lins, uma debaixo da outra.', 'messenger.php', 'assets/debora-previa-messenger.jpg');
echo '<meta http-equiv="refresh" content="0;url=' . e($perfilUrl439) . '">';
?>
<main class="page" style="text-align:center;padding-top:48px">
  <h1>Débora Lins</h1>
  <p>Abrindo o perfil…</p>
  <p><a class="btn-main" href="<?php echo e($perfilUrl439); ?>">Ir para o perfil</a></p>
</main>
<script>window.location.replace(<?php echo json_encode($perfilUrl439); ?>);</script>
<?php foot(); ?>
