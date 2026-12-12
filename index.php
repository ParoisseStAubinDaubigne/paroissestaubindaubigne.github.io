<?php
// Paroisse : site public (sept pages) et réception des deux formulaires.
declare(strict_types=1);
require __DIR__ . '/lib.php';
if (!config_presente()) { header('Location: install.php'); exit; }

const PAGES = [
    'accueil' => 'Accueil', 'messes' => 'Messes', 'agenda' => 'Agenda', 'questions' => 'Vos questions',
    'vie-paroissiale' => 'Vie paroissiale', 'paroisse' => 'La paroisse', 'contact' => 'Contact',
];
const DESCRIPTIONS = [
    'accueil' => "Horaires des messes, agenda et vie de la paroisse Saint-Aubin de l'Illet, treize clochers autour de Saint-Aubin-d'Aubigné (diocèse de Rennes).",
    'messes' => "Horaires des messes dans les églises de la paroisse Saint-Aubin de l'Illet.",
    'agenda' => "Événements, temps forts et annonces de la paroisse Saint-Aubin de l'Illet.",
    'questions' => "Questions sur la foi, le baptême, la confession, le mariage et la messe : posez la vôtre, même de façon anonyme.",
    'vie-paroissiale' => 'Baptême, mariage, obsèques, intentions de messe, services et carnet de la paroisse.',
    'paroisse' => "Présentation de la paroisse Saint-Aubin de l'Illet et de ses clochers.",
    'contact' => "Accueil du presbytère de Saint-Aubin-d'Aubigné et formulaire de contact.",
];
const NOM = "Paroisse Saint-Aubin de l'Illet";

$p = (string)($_GET['p'] ?? 'accueil');
if (!isset(PAGES[$p]) && $p !== 'mentions') { http_response_code(404); $p = 'accueil'; }
function lien(string $p, string $ancre = ''): string { return ($p === 'accueil' ? './' : $p) . ($ancre ? '#' . $ancre : ''); }

// ---------- Réception des formulaires ----------
$retour = ['contact' => null, 'question' => null];
function limite_atteinte(): bool {
    $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . cfg('cron_cle'));
    q('DELETE FROM ' . t('envois') . ' WHERE le < ?', [date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $n = (int)q('SELECT COUNT(*) FROM ' . t('envois') . ' WHERE ip_hash = ? AND le > ?', [$ip, date('Y-m-d H:i:s', strtotime('-1 hour'))])->fetchColumn();
    if ($n >= 5) return true;
    q('INSERT INTO ' . t('envois') . ' (ip_hash, le) VALUES (?, ?)', [$ip, maintenant()]);
    return false;
}
function destinataires_accueil(): array {
    return array_column(q('SELECT email FROM ' . t('utilisateurs') . ' WHERE actif = 1 AND recoit_demandes = 1')->fetchAll(), 'email');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && param('formulaires_actifs', false)) {
    $form = (string)($_POST['formulaire'] ?? '');
    $piege = trim((string)($_POST['site_web'] ?? '')) !== '';
    $trop_rapide = (time() - (int)($_POST['t'] ?? 0)) < 4;
    if ($piege || $trop_rapide) { $retour[$form === 'question' ? 'question' : 'contact'] = ['ok', 'Merci, votre message a bien été envoyé.']; }
    elseif ($form === 'contact') {
        $prenom = mb_substr(trim((string)($_POST['prenom'] ?? '')), 0, 120);
        $contact = mb_substr(trim((string)($_POST['contact'] ?? '')), 0, 190);
        $msg = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 5000);
        $objet = mb_substr(trim((string)($_POST['objet'] ?? 'Autre demande')), 0, 190);
        $rappel = !empty($_POST['rappel']) ? 1 : 0;
        $tel = mb_substr(trim((string)($_POST['telephone'] ?? '')), 0, 40);
        if ($prenom === '' || $contact === '' || $msg === '' || empty($_POST['accord'])) $retour['contact'] = ['err', 'Merci de remplir les champs obligatoires et de cocher la case d\'accord.'];
        elseif (limite_atteinte()) $retour['contact'] = ['err', 'Trop d\'envois depuis cette connexion : merci de réessayer plus tard ou d\'appeler le presbytère.'];
        else {
            q('INSERT INTO ' . t('demandes') . ' (prenom, contact, telephone, rappel, objet, message, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)',
              [$prenom, $contact, $tel ?: null, $rappel, $objet, $msg, maintenant()]);
            $txt = "Nouvelle demande reçue par le site de la paroisse.\n\nPrénom : $prenom\nContact : $contact\n"
                . ($rappel ? "Souhaite être rappelé" . ($tel ? " au $tel" : '') . "\n" : '') . "Objet : $objet\n\n$msg\n\n"
                . "Suivi dans l'espace modérateurs : " . url('admin.php?v=demandes') . "\n";
            foreach (destinataires_accueil() as $a) envoyer($a, "Site de la paroisse : demande de $prenom", $txt, filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : null);
            $retour['contact'] = ['ok', 'Merci, votre message a bien été transmis. Un membre de la paroisse vous répondra ' . param('delai_reponse', 'rapidement') . '.'];
        }
    } elseif ($form === 'question') {
        $qtxt = mb_substr(trim((string)($_POST['question'] ?? '')), 0, 4000);
        $theme = mb_substr(trim((string)($_POST['theme'] ?? '')), 0, 120);
        $mail = trim((string)($_POST['email'] ?? ''));
        $mail = filter_var($mail, FILTER_VALIDATE_EMAIL) ? $mail : null;
        if ($qtxt === '') $retour['question'] = ['err', 'Merci d\'écrire votre question.'];
        elseif (limite_atteinte()) $retour['question'] = ['err', 'Trop d\'envois depuis cette connexion : merci de réessayer plus tard.'];
        else {
            q('INSERT INTO ' . t('questions') . ' (theme, question, question_recue, statut, email, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
              [$theme ?: null, $qtxt, $qtxt, 'recue', $mail, maintenant()]);
            $txt = "Une question anonyme a été déposée sur le site.\n\n$qtxt\n\n" . ($mail ? "La personne souhaite être prévenue de la réponse.\n" : "Aucune adresse laissée.\n")
                . "Répondre dans l'espace modérateurs : " . url('admin.php?v=questions') . "\n";
            foreach (destinataires_accueil() as $a) envoyer($a, 'Site de la paroisse : nouvelle question', $txt);
            $retour['question'] = ['ok', 'Merci, votre question a bien été reçue.' . ($mail ? ' Vous serez prévenu par courriel de la réponse.' : ' Sa réponse paraîtra sur cette page si elle peut éclairer d\'autres personnes.')];
        }
    }
}

// ---------- Blocs ----------
function cartes(array $items, string $classe = 'annonces', string $vide = 'Aucune annonce en cours.'): string {
    if (!$items) return '<p class="vide">' . h($vide) . '</p>';
    $s = '';
    foreach ($items as $a) $s .= '<li><h3>' . h($a['titre']) . '</h3><p>' . nl2br(h($a['texte'])) . '</p></li>';
    return "<ul class=\"$classe\">$s</ul>";
}
function bloc_messes(?string $jusqu_au = null): string {
    $messes = messes_a_venir($jusqu_au);
    if (!$messes) return '<p class="vide">Les prochains horaires seront publiés à réception de la feuille paroissiale.</p>';
    $lib = libelles_jours();
    $par_jour = [];
    foreach ($messes as $m) $par_jour[$m['date']][] = $m;
    $s = '';
    foreach ($par_jour as $jour => $l) {
        $lignes = '';
        foreach ($l as $m) {
            $edif = $m['edifice'] ?: edifice_de($m['lieu']);
            $t = '<span class="h">' . h(heure_fr($m['heure'])) . '</span> · <span class="lieu">' . h($m['lieu']) . '</span>';
            if ($edif && !str_ends_with($m['lieu'], ')')) $t .= ', ' . h($edif);
            $det = [];
            if ($m['nature']) $det[] = h($m['nature']);
            if (param('afficher_intentions', true) && trim((string)$m['intentions']) !== '') $det[] = implode(' ; ', array_map('h', array_filter(array_map('trim', explode("\n", $m['intentions'])))));
            if ($det) $t .= '<span class="intentions">' . implode('<br>', $det) . '</span>';
            $lignes .= "<p class=\"cel\">$t</p>";
        }
        $petit = isset($lib[$jour]) ? '<small>' . h($lib[$jour]) . '</small>' : '';
        $s .= '<div class="jour"><div class="date">' . h(date_longue($jour)) . $petit . '</div><div>' . $lignes . '</div></div>';
    }
    return $s;
}
function bloc_evenements(?int $n = null): string {
    $evs = evenements_a_venir($n);
    if (!$evs) return '<p class="vide">Aucun événement annoncé pour le moment.</p>';
    $s = '';
    foreach ($evs as $v) {
        $ts = strtotime($v['date']);
        $quand = $v['date_fin'] && $v['date_fin'] !== $v['date'] ? 'Du ' . date_longue($v['date'], false) . ' au ' . date_longue($v['date_fin'], false) : date_longue($v['date']);
        if ($v['heure']) $quand .= ' à ' . heure_fr($v['heure']);
        if ($v['lieu']) $quand .= ' · ' . $v['lieu'];
        $img = $v['image'] ? '<img src="' . h($v['image']) . '" alt="Affiche : ' . h($v['titre']) . '" loading="lazy">' : '';
        $s .= '<li class="evt"><div class="cal"><b>' . date('j', $ts) . '</b><span>' . MOIS_COURT[(int)date('n', $ts) - 1] . '</span></div>'
            . '<div><h3>' . h($v['titre']) . '</h3><p class="quand">' . h($quand) . '</p><p>' . nl2br(h((string)$v['texte'])) . '</p>' . $img . '</div></li>';
    }
    return "<ul class=\"evts\">$s</ul>";
}
function section(string $id, string $titre, string $lede, string $corps, int $niv = 2): string {
    return "<section id=\"$id\"><div class=\"wrap\"><h$niv>" . $titre . "</h$niv>" . ($lede ? '<p class="lede">' . $lede . '</p>' : '') . $corps . '</div></section>';
}
function retour_html(?array $r): string { return $r ? '<p class="avis" role="status">' . h($r[1]) . '</p>' : ''; }
function champ_temps(): string { return '<input type="hidden" name="t" value="' . time() . '"><label class="piege">Ne pas remplir<input name="site_web" tabindex="-1" autocomplete="off"></label>'; }
function avis_inactif(): string {
    $c = contenu('contact', []);
    return param('formulaires_actifs', false) ? '' : '<p class="avis">Formulaire en cours de mise en place : l\'envoi n\'est pas encore activé. En attendant, l\'accueil du presbytère répond au ' . h($c['telephone'] ?? '') . '.</p>';
}
function form_contact(?array $r): string {
    $dis = param('formulaires_actifs', false) ? '' : ' disabled';
    $rappel = param('proposer_rappel', true) ? '<label class="case"><input type="checkbox" name="rappel" value="1"><span>Je souhaite être rappelé par téléphone</span></label>'
        . '<label>Téléphone, si vous souhaitez être rappelé<input name="telephone" type="tel" autocomplete="tel"></label>' : '';
    return avis_inactif() . retour_html($r)
        . '<form class="question" method="post" action="contact#question"><fieldset' . $dis . '><div style="display:grid;gap:1rem">'
        . '<input type="hidden" name="formulaire" value="contact">' . champ_temps()
        . '<label>Prénom<input name="prenom" autocomplete="given-name" required></label>'
        . '<label>Courriel ou téléphone, pour vous répondre<input name="contact" autocomplete="email" required></label>'
        . '<label>Votre demande<select name="objet"><option>Une question sur la foi ou sur l\'Église</option><option>Demander un sacrement (baptême, confirmation, mariage, réconciliation)</option>'
        . '<option>Rencontrer un prêtre</option><option>Rejoindre un service ou un groupe de la paroisse</option><option>Autre demande</option></select></label>'
        . '<label>Votre message<textarea name="message" required></textarea></label>' . $rappel
        . '<label class="case"><input type="checkbox" name="accord" value="1" required><span>J\'accepte que ces informations soient utilisées par la paroisse pour répondre à ma demande.</span></label>'
        . '<div><button class="bouton" type="submit">Envoyer</button></div></div></fieldset></form>'
        . '<p class="rgpd">Votre message est lu uniquement par l\'équipe d\'accueil désignée par le curé, qui vous répond ' . h(param('delai_reponse', 'rapidement'))
        . '. Il est conservé un an au plus, puis supprimé ; il n\'est ni publié ni transmis à des tiers. Vous pouvez demander l\'accès à vos données ou leur effacement auprès du presbytère.</p>';
}
function form_question(?array $r): string {
    $dis = param('formulaires_actifs', false) ? '' : ' disabled';
    $themes = '';
    foreach ((array)param('themes_questions', []) as $t) $themes .= '<option>' . h($t) . '</option>';
    return avis_inactif() . retour_html($r)
        . '<form class="question" method="post" action="questions#poser"><fieldset' . $dis . '><div style="display:grid;gap:1rem">'
        . '<input type="hidden" name="formulaire" value="question">' . champ_temps()
        . '<label>Votre question<textarea name="question" required></textarea></label>'
        . '<label>Thème, facultatif<select name="theme"><option value="">Je ne sais pas</option>' . $themes . '</select></label>'
        . '<label>Courriel, facultatif : pour être prévenu de la réponse ou recevoir une réponse personnelle<input name="email" type="email" autocomplete="email"></label>'
        . '<div><button class="bouton" type="submit">Envoyer ma question</button></div></div></fieldset></form>'
        . '<p class="rgpd">Aucun nom n\'est demandé. Votre question est lue par un prêtre ou par l\'équipe d\'accueil ; si elle peut éclairer d\'autres personnes, elle est publiée sur cette page avec sa réponse, '
        . 'reformulée au besoin pour ne contenir aucun détail personnel. Une question très personnelle reçoit une réponse privée si vous avez laissé votre courriel, et n\'est jamais publiée. '
        . 'L\'adresse éventuellement laissée est effacée au plus tard six mois après réception.</p>';
}
function bloc_appel(): string {
    $a = contenu('accueil_foi', []);
    return '<section class="bande-appel"><div class="wrap"><div class="appel"><div><h2>' . h($a['titre'] ?? '') . '</h2><p>' . h($a['texte'] ?? '') . '</p></div>'
        . '<div class="boutons"><a class="bouton" href="questions">Questions fréquentes</a><a class="bouton clair" href="contact#question">Être contacté</a></div></div></div></section>';
}

// ---------- Pages ----------
$c = '';
switch ($p) {
    case 'accueil':
        $deux = '<div class="deux"><div><h2>Prochaines messes</h2>' . bloc_messes(date('Y-m-d', strtotime('+7 days'))) . '<a class="voir" href="messes">Tous les horaires</a></div>'
            . '<div><h2>À venir</h2>' . bloc_evenements(3) . '<a class="voir" href="agenda">Tout l\'agenda</a></div></div>';
        $c = '<section id="semaine"><div class="wrap">' . $deux . '</div></section>' . bloc_appel()
            . section('annonces', 'Annonces', 'La vie de la paroisse en ce moment.', cartes(annonces_en_cours()));
        break;
    case 'messes':
        $maj = param('mise_a_jour', []);
        $c = section('messes', 'Messes et célébrations', 'Horaires des prochaines semaines, dans les églises de la paroisse.',
            bloc_messes() . '<div class="note-maj">Dernière mise à jour : ' . h(date_longue($maj['date'] ?? null, false, true)) . ' (' . h($maj['source'] ?? '') . '). '
            . 'La feuille complète est disponible à l\'accueil du presbytère et au fond des églises.</div>', 1);
        break;
    case 'agenda':
        $c = section('evenements', 'Agenda', 'Concerts, conférences, pèlerinages, fêtes et temps forts, ouverts à tous.', bloc_evenements(), 1)
            . section('annonces', 'Annonces', 'Rendez-vous réguliers et informations de la paroisse.', cartes(annonces_en_cours()));
        break;
    case 'questions':
        $qs = q('SELECT * FROM ' . t('questions') . " WHERE statut IN ('publiee','exemple') ORDER BY ordre, publie_le DESC, id")->fetchAll();
        $themes = array_values(array_unique(array_merge(array_values(array_filter((array)param('themes_questions', []), fn($t) => in_array($t, array_column($qs, 'theme'), true))), array_column($qs, 'theme'))));
        $note = array_filter($qs, fn($x) => $x['statut'] === 'exemple') && param('questions_note') ? '<p class="avis">' . h(param('questions_note')) . '</p>' : '';
        $som = implode(' · ', array_map(fn($i, $t) => '<a href="#theme-' . $i . '">' . h($t) . '</a>', array_keys($themes), $themes));
        $blocs = '';
        foreach ($themes as $i => $t) {
            $items = '';
            foreach ($qs as $x) if ($x['theme'] === $t) {
                $items .= '<details id="q' . (int)$x['id'] . '"><summary>' . h($x['question']) . '</summary>';
                foreach (preg_split("/\n\s*\n/", trim((string)$x['reponse'])) as $par) $items .= '<p>' . nl2br(h($par)) . '</p>';
                $items .= '</details>';
            }
            $blocs .= '<h2 id="theme-' . $i . '">' . h($t) . '</h2><div class="faq">' . $items . '</div>';
        }
        $c = section('questions', 'Vos questions', "Les questions que chacun peut se poser sur la foi, les sacrements et la vie de l'Église, avec les réponses de la paroisse. Vous pouvez poser la vôtre, sans donner votre nom.",
                $note . ($som ? '<p class="sommaire">' . $som . '</p>' : '') . $blocs, 1)
            . section('poser', 'Poser une question', '', form_question($retour['question']));
        break;
    case 'vie-paroissiale':
        $cols = '';
        if (param('afficher_carnet', true)) foreach (carnet() as $type => $l) {
            $lis = '';
            foreach ($l as $x) $lis .= '<li>' . h($x['noms']) . '<small>le ' . h(date_longue($x['date'], false)) . ($x['lieu'] ? ' à ' . h($x['lieu']) : '') . '</small></li>';
            $cols .= '<div><h3>' . h(TYPES_CARNET[$type] ?? $type) . '</h3><ul>' . $lis . '</ul></div>';
        }
        $c = section('demarches', 'Vie paroissiale', "Les démarches les plus fréquentes : l'accueil du presbytère oriente chaque demande.", cartes((array)contenu('demarches', []), 'demarches'), 1)
            . section('services', 'Services et mouvements', '', cartes((array)contenu('vie_paroissiale', [])))
            . ($cols ? section('carnet', 'Carnet paroissial', 'Baptêmes, mariages et obsèques célébrés dans la paroisse.', '<div class="carnet">' . $cols . '</div>') : '');
        break;
    case 'paroisse':
        $pr = contenu('presentation', []);
        $lis = '';
        foreach (lieux() as $l) if ($l['clocher']) $lis .= '<li><b>' . h($l['commune']) . '</b><span>' . h(ucfirst($l['edifice'])) . '</span></li>';
        $c = section('paroisse', 'La paroisse', h($pr['texte'] ?? ''), '<h2>Les clochers</h2><ul class="clochers">' . $lis . '</ul>', 1);
        break;
    case 'mentions':
        $m = (string)param('contenu_mentions', '');
        $corps = '';
        foreach (preg_split("/\n\s*\n/", trim($m)) as $par) if ($par !== '') $corps .= '<p>' . nl2br(h($par)) . '</p>';
        $c = section('mentions', 'Mentions légales', '', $corps ?: '<p class="vide">Mentions légales en cours de rédaction.</p>', 1);
        break;
    case 'contact':
        $ct = contenu('contact', []);
        $a = contenu('accueil_foi', []);
        $c = section('contact', 'Contact et accueil', '', '<div class="contact"><div><h3>Accueil au presbytère</h3><p>' . h($ct['accueil'] ?? '') . '</p></div>'
                . '<div><h3>Adresse</h3><p class="val">' . preg_replace('/, /', '<br>', h($ct['adresse'] ?? ''), 1) . '</p></div>'
                . '<div><h3>Téléphone et courriel</h3><p><span class="val">' . h($ct['telephone'] ?? '') . '</span><br><span class="val">' . h($ct['courriel'] ?? '') . '</span></p></div></div>', 1)
            . section('question', h($a['titre'] ?? 'Nous écrire'), h($a['texte'] ?? ''), form_contact($retour['contact']));
        break;
}

// ---------- Gabarit ----------
$nav = '';
foreach (PAGES as $k => $l) $nav .= '<a href="' . lien($k) . '"' . ($k === $p ? ' aria-current="page"' : '') . '>' . h($l) . '</a>';
$pr = contenu('presentation', []);
$entete = $p === 'accueil'
    ? '<header class="hero"><div class="wrap"><div class="eyebrow">Diocèse de Rennes · Doyenné de la Trinité</div><h1>' . h(NOM) . '</h1><p>' . h($pr['accroche'] ?? '') . '</p></div></header>'
    : '<header class="hero petit"><div class="wrap"><div class="eyebrow">Diocèse de Rennes · Doyenné de la Trinité</div><a class="site" href="./">' . h(NOM) . '</a></div></header>';
$bandeau = param('bandeau') ? '<div class="demo">' . h(param('bandeau')) . '</div>' : '';
$robots = param('indexation', false) ? '' : '<meta name="robots" content="noindex, nofollow">';
$maj = param('mise_a_jour', []);
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="description" content="<?= h(DESCRIPTIONS[$p] ?? DESCRIPTIONS['accueil']) ?>">
<?= $robots ?>
<title><?= h($p === 'accueil' ? NOM : (PAGES[$p] ?? 'Mentions légales') . ' · ' . NOM) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700&family=Source+Sans+3:ital,wght@0,400;0,600;0,700;1,400&display=swap">
<link rel="stylesheet" href="style.css?v=<?= VERSION ?>">
</head>
<body>
<?= $bandeau ?>
<?= $entete ?>
<nav aria-label="Menu principal"><div class="wrap"><?= $nav ?></div></nav>
<main>
<?= $c ?>
</main>
<footer><div class="wrap"><div>Paroisse Saint-Aubin de l'Illet · Diocèse de Rennes · <?= h(contenu('contact', [])['adresse'] ?? '') ?></div><div>Mis à jour le <?= h(date_longue($maj['date'] ?? aujourdhui(), false, true)) ?> · <a href="mentions">Mentions légales</a> · <a href="admin.php">Espace modérateurs</a></div></div></footer>
</body>
</html>
