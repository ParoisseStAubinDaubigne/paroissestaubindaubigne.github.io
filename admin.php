<?php
// Paroisse : espace modérateurs (questions, demandes, contenus, comptes, paramètres, journal, mode d'emploi).
declare(strict_types=1);
require __DIR__ . '/lib.php';
if (!config_presente()) { header('Location: install.php'); exit; }
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
demarrer_session();

function aller(string $q): never { header('Location: admin.php' . ($q ? '?' . $q : '')); exit; }
function flash(?string $m = null, string $type = 'ok'): string {
    if ($m !== null) { $_SESSION['flash'] = [$type, $m]; return ''; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
    return $f ? '<div class="flash' . ($f[0] === 'err' ? ' err' : '') . '">' . h($f[1]) . '</div>' : '';
}
function page(string $titre, string $corps, ?array $u): never {
    $menu = '';
    if ($u) {
        $l = ['' => 'Tableau de bord', 'questions' => 'Questions', 'demandes' => 'Demandes', 'messes' => 'Messes', 'annonces' => 'Annonces', 'evenements' => 'Agenda',
              'carnet' => 'Carnet', 'contenus' => 'Textes du site', 'journal' => 'Journal', 'aide' => 'Mode d\'emploi'];
        if (est_admin($u)) $l += ['comptes' => 'Comptes', 'parametres' => 'Paramètres'];
        foreach ($l as $k => $v) $menu .= '<a href="admin.php' . ($k ? "?v=$k" : '') . '"' . (($_GET['v'] ?? '') === $k ? ' aria-current="page"' : '') . '>' . h($v) . '</a>';
        $menu .= '<a href="./">Voir le site</a><a href="admin.php?v=deconnexion">Se déconnecter</a>';
    }
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . h($titre) . ' · Espace modérateurs</title><link rel="stylesheet" href="style.css?v=' . VERSION . '"></head><body class="admin">'
        . '<header class="hero petit"><div class="wrap"><div class="eyebrow">Espace modérateurs' . ($u ? ' · ' . h($u['nom']) : '') . '</div><a class="site" href="admin.php">Paroisse Saint-Aubin de l\'Illet</a></div></header>'
        . ($menu ? '<nav><div class="wrap">' . $menu . '</div></nav>' : '')
        . '<main><div class="wrap">' . flash() . '<h1>' . h($titre) . '</h1>' . $corps . '</div></main></body></html>';
    exit;
}
function bouton(string $action, array $champs, string $libelle, string $classe = 'btn clair', string $confirm = ''): string {
    $s = '<form method="post" style="display:inline">' . champ_csrf() . '<input type="hidden" name="a" value="' . h($action) . '">';
    foreach ($champs as $k => $v) $s .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return $s . '<button class="' . $classe . '" type="submit"' . ($confirm ? ' onclick="return confirm(\'' . h($confirm) . '\')"' : '') . '>' . h($libelle) . '</button></form>';
}
function ecrire_config(array $modifs): bool {
    global $CFG;
    $c = array_merge($CFG, $modifs);
    $ok = @file_put_contents(chemin_config(), "<?php\n// Configuration du site de la paroisse : fichier écrit par l'application, à ne pas diffuser.\nreturn " . var_export($c, true) . ";\n") !== false;
    if ($ok) $CFG = $c;
    return $ok;
}
function lien_jeton(array $u, int $jours): string {
    $j = jeton();
    q('UPDATE ' . t('utilisateurs') . ' SET jeton = ?, jeton_expire = ? WHERE id = ?', [hash('sha256', $j), date('Y-m-d H:i:s', strtotime("+$jours days")), $u['id']]);
    return url('admin.php?v=mdp&j=' . $j);
}
function options(array $l, $cur): string { $s = ''; foreach ($l as $k => $v) $s .= '<option value="' . h($k) . '"' . ((string)$cur === (string)$k ? ' selected' : '') . '>' . h($v) . '</option>'; return $s; }

$v = (string)($_GET['v'] ?? '');
$u = moi();

// ---------- Accès sans connexion : connexion, mot de passe oublié, définition du mot de passe ----------
if ($v === 'deconnexion') { deconnecter(); demarrer_session(); flash('Vous êtes déconnecté.'); aller(''); }
if ($v === 'mdp') {
    $j = (string)($_GET['j'] ?? '');
    $c = q('SELECT * FROM ' . t('utilisateurs') . ' WHERE jeton = ? AND jeton_expire > ? AND actif = 1', [hash('sha256', $j), maintenant()])->fetch();
    if (!$c) page('Lien expiré', '<p>Ce lien n\'est plus valable. Demandez un nouveau lien depuis la page de connexion.</p><p><a href="admin.php">Connexion</a></p>', null);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifier_csrf();
        $m = (string)($_POST['mdp'] ?? '');
        if (mb_strlen($m) < 10 || $m !== (string)($_POST['mdp2'] ?? '')) { flash('Les deux saisies doivent être identiques et compter au moins 10 caractères.', 'err'); header('Location: admin.php?v=mdp&j=' . urlencode($j)); exit; }
        q('UPDATE ' . t('utilisateurs') . ' SET mdp_hash = ?, jeton = NULL, jeton_expire = NULL WHERE id = ?', [password_hash($m, PASSWORD_DEFAULT), $c['id']]);
        connecter($c); flash('Mot de passe enregistré.'); aller('');
    }
    page('Choisir votre mot de passe', '<form method="post" class="edit">' . champ_csrf() . '<p>Compte : ' . h($c['email']) . '</p>'
        . '<label>Mot de passe (10 caractères au moins)<input type="password" name="mdp" required minlength="10" autocomplete="new-password"></label>'
        . '<label>Confirmation<input type="password" name="mdp2" required minlength="10" autocomplete="new-password"></label><div><button class="btn">Enregistrer</button></div></form>', null);
}
if (!$u) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifier_csrf();
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $c = q('SELECT * FROM ' . t('utilisateurs') . ' WHERE email = ? AND actif = 1', [$email])->fetch();
        if (($_POST['a'] ?? '') === 'oubli') {
            if ($c) envoyer($c['email'], 'Site de la paroisse : choisir un nouveau mot de passe', "Bonjour,\n\nPour choisir un nouveau mot de passe, ouvrez ce lien, valable 24 heures :\n" . lien_jeton($c, 1) . "\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n");
            flash('Si cette adresse correspond à un compte, un lien vient d\'y être envoyé.'); aller('');
        }
        usleep(300000);
        if ($c && $c['mdp_hash'] && password_verify((string)($_POST['mdp'] ?? ''), $c['mdp_hash'])) { connecter($c); aller(''); }
        flash('Adresse ou mot de passe incorrect.', 'err'); aller('');
    }
    page('Connexion', '<form method="post" class="edit">' . champ_csrf()
        . '<label>Courriel<input type="email" name="email" required autocomplete="username"></label>'
        . '<label>Mot de passe<input type="password" name="mdp" autocomplete="current-password"></label>'
        . '<div class="ligne-btn"><button class="btn" name="a" value="connexion">Se connecter</button>'
        . '<button class="btn clair" name="a" value="oubli" formnovalidate>Mot de passe oublié : recevoir un lien</button></div></form>', null);
}

// ---------- Actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();
    $a = (string)($_POST['a'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $P = fn($k) => trim((string)($_POST[$k] ?? ''));
    $retour = (string)($_POST['retour'] ?? $v);
    $admin_seul = ['compte_ajouter', 'compte_modifier', 'compte_lien', 'parametres', 'cle_api', 'expediteurs'];
    if (in_array($a, $admin_seul, true) && !est_admin($u)) { flash('Action réservée aux administrateurs.', 'err'); aller(''); }
    switch ($a) {
        case 'question_enregistrer':
        case 'question_publier':
        case 'question_privee':
            $x = q('SELECT * FROM ' . t('questions') . ' WHERE id = ?', [$id])->fetch();
            if (!$x) break;
            $statut = ['question_publier' => 'publiee', 'question_privee' => 'privee'][$a] ?? $x['statut'];
            if ($statut !== 'recue' && $P('reponse') === '') { flash('Rédigez une réponse avant de publier ou d\'envoyer.', 'err'); aller("v=question&id=$id"); }
            q('UPDATE ' . t('questions') . ' SET theme = ?, question = ?, reponse = ?, statut = ?, ordre = ?, publie_le = ? WHERE id = ?',
              [$P('theme') ?: null, $P('question'), $P('reponse'), $statut, (int)($_POST['ordre'] ?? 100), $statut === 'publiee' ? ($x['publie_le'] ?: maintenant()) : $x['publie_le'], $id]);
            if ($x['email'] && in_array($a, ['question_publier', 'question_privee'], true) && !empty($_POST['prevenir'])) {
                $txt = "Bonjour,\n\nVous avez posé une question sur le site de la paroisse Saint-Aubin de l'Illet :\n\n« " . ($x['question_recue'] ?: $x['question']) . " »\n\n"
                    . ($a === 'question_publier' ? "Sa réponse est publiée sur la page « Vos questions » :\n" . url('questions#q' . $id) . "\n\n" : "Voici notre réponse :\n\n" . $P('reponse') . "\n\n")
                    . "Vous pouvez répondre à ce message pour poursuivre l'échange.\n\nLa paroisse Saint-Aubin de l'Illet\n";
                envoyer($x['email'], "Réponse à votre question", $txt, $u['email']);
            }
            flash(['question_publier' => 'Question publiée.', 'question_privee' => 'Réponse privée enregistrée' . ($x['email'] && !empty($_POST['prevenir']) ? ' et envoyée.' : '.')][$a] ?? 'Enregistré.');
            aller('v=questions');
        case 'question_statut':
            $s = $P('statut');
            if (isset(STATUTS_QUESTION[$s])) q('UPDATE ' . t('questions') . ' SET statut = ? WHERE id = ?', [$s, $id]);
            flash('Statut modifié.'); aller('v=' . $retour);
        case 'question_supprimer':
            q('DELETE FROM ' . t('questions') . ' WHERE id = ?', [$id]); flash('Question supprimée.'); aller('v=questions');
        case 'exemples_valider':
            $n = q('UPDATE ' . t('questions') . " SET statut = 'publiee' WHERE statut = 'exemple'")->rowCount();
            flash("$n réponse(s) d'exemple validée(s)."); aller('v=questions');
        case 'demande_traitee':
            q('UPDATE ' . t('demandes') . ' SET traitee = ?, note = ? WHERE id = ?', [(int)!empty($_POST['traitee']), $P('note'), $id]); flash('Demande mise à jour.'); aller('v=demandes');
        case 'demande_supprimer':
            q('DELETE FROM ' . t('demandes') . ' WHERE id = ?', [$id]); flash('Demande supprimée.'); aller('v=demandes');
        case 'messe_ajouter':
            $d = date_iso($P('date')); $hh = heure_iso($P('heure'));
            if (!$d || !$hh || $P('lieu') === '') { flash('Date, heure et lieu sont obligatoires.', 'err'); aller('v=messes'); }
            q('INSERT INTO ' . t('messes') . ' (date, heure, lieu, nature, intentions, source) VALUES (?, ?, ?, ?, ?, ?)', [$d, $hh, $P('lieu'), $P('nature') ?: null, $P('intentions'), 'manuel']);
            definir_param('mise_a_jour', ['date' => aujourdhui(), 'source' => 'saisie dans l\'espace modérateurs']);
            flash('Célébration ajoutée.'); aller('v=messes');
        case 'messe_supprimer':
            q('DELETE FROM ' . t('messes') . ' WHERE id = ?', [$id]); flash('Célébration retirée.'); aller('v=messes');
        case 'annonce_enregistrer':
            if ($P('titre') === '') { flash('Titre obligatoire.', 'err'); aller('v=annonces'); }
            $fin = $P('date_fin') !== '' ? date_iso($P('date_fin')) : null;
            if ($id) q('UPDATE ' . t('annonces') . ' SET titre = ?, texte = ?, date_fin = ? WHERE id = ?', [$P('titre'), $P('texte'), $fin, $id]);
            else q('INSERT INTO ' . t('annonces') . ' (titre, texte, date_fin, source) VALUES (?, ?, ?, ?)', [$P('titre'), $P('texte'), $fin, 'manuel']);
            flash('Annonce enregistrée.'); aller('v=annonces');
        case 'annonce_supprimer':
            q('DELETE FROM ' . t('annonces') . ' WHERE id = ?', [$id]); flash('Annonce retirée.'); aller('v=annonces');
        case 'evenement_ajouter':
            $d = date_iso($P('date'));
            if (!$d || $P('titre') === '') { flash('Titre et date sont obligatoires.', 'err'); aller('v=evenements'); }
            $img = null;
            if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name']) && $_FILES['image']['size'] < 15_000_000)
                $img = enregistrer_image((string)file_get_contents($_FILES['image']['tmp_name']), identifiant($P('titre')));
            q('INSERT INTO ' . t('evenements') . ' (titre, date, date_fin, heure, lieu, texte, image, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
              [$P('titre'), $d, date_iso($P('date_fin')), heure_iso($P('heure')), $P('lieu') ?: null, $P('texte'), $img, 'manuel']);
            flash('Événement ajouté.'); aller('v=evenements');
        case 'evenement_supprimer':
            $e = q('SELECT image FROM ' . t('evenements') . ' WHERE id = ?', [$id])->fetch();
            if ($e && $e['image']) @unlink(__DIR__ . '/' . $e['image']);
            q('DELETE FROM ' . t('evenements') . ' WHERE id = ?', [$id]); flash('Événement retiré.'); aller('v=evenements');
        case 'carnet_ajouter':
            $d = date_iso($P('date'));
            if (!$d || $P('noms') === '' || !isset(TYPES_CARNET[$P('type')])) { flash('Type, noms et date sont obligatoires.', 'err'); aller('v=carnet'); }
            q('INSERT IGNORE INTO ' . t('carnet') . ' (type, noms, date, lieu) VALUES (?, ?, ?, ?)', [$P('type'), $P('noms'), $d, $P('lieu') ?: null]); flash('Mention ajoutée.'); aller('v=carnet');
        case 'carnet_supprimer':
            q('DELETE FROM ' . t('carnet') . ' WHERE id = ?', [$id]); flash('Mention retirée.'); aller('v=carnet');
        case 'contenus':
            $blocs = function (string $s): array {
                $r = [];
                foreach (preg_split("/\n\s*\n/", trim(str_replace("\r", '', $s))) as $b) {
                    $l = explode("\n", trim($b), 2);
                    if (trim($l[0]) !== '') $r[] = ['titre' => trim($l[0]), 'texte' => trim($l[1] ?? '')];
                }
                return $r;
            };
            definir_param('contenu_presentation', array_merge(contenu('presentation', []), ['accroche' => $P('accroche'), 'texte' => $P('presentation')]));
            definir_param('contenu_accueil_foi', ['titre' => $P('foi_titre'), 'texte' => $P('foi_texte')]);
            definir_param('contenu_contact', ['accueil' => $P('c_accueil'), 'adresse' => $P('c_adresse'), 'telephone' => $P('c_telephone'), 'courriel' => $P('c_courriel')]);
            definir_param('contenu_demarches', $blocs((string)($_POST['demarches'] ?? '')));
            definir_param('contenu_vie_paroissiale', $blocs((string)($_POST['vie'] ?? '')));
            definir_param('contenu_mentions', (string)($_POST['mentions'] ?? ''));
            definir_param('themes_questions', array_values(array_filter(array_map('trim', explode("\n", (string)($_POST['themes'] ?? ''))))));
            flash('Textes enregistrés.'); aller('v=contenus');
        case 'lieu_enregistrer':
            if ($P('commune') === '') aller('v=contenus');
            q('INSERT INTO ' . t('lieux') . ' (commune, edifice, clocher, ordre) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE edifice = VALUES(edifice), clocher = VALUES(clocher), ordre = VALUES(ordre)',
              [$P('commune'), $P('edifice'), (int)!empty($_POST['clocher']), (int)($_POST['ordre'] ?? 100)]);
            flash('Lieu enregistré.'); aller('v=contenus');
        case 'compte_ajouter':
            $email = mb_strtolower($P('email'));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $P('nom') === '') { flash('Nom et courriel valides obligatoires.', 'err'); aller('v=comptes'); }
            if (q('SELECT id FROM ' . t('utilisateurs') . ' WHERE email = ?', [$email])->fetch()) { flash('Ce courriel a déjà un compte.', 'err'); aller('v=comptes'); }
            q('INSERT INTO ' . t('utilisateurs') . ' (nom, email, role, actif, recoit_demandes, cree_le) VALUES (?, ?, ?, 1, ?, ?)',
              [$P('nom'), $email, isset(ROLES[$P('role')]) ? $P('role') : 'moderateur', (int)!empty($_POST['recoit_demandes']), maintenant()]);
            $c = q('SELECT * FROM ' . t('utilisateurs') . ' WHERE email = ?', [$email])->fetch();
            envoyer($email, "Site de la paroisse : votre accès modérateur",
                "Bonjour,\n\n{$u['nom']} vous a ouvert un accès à l'espace modérateurs du site de la paroisse Saint-Aubin de l'Illet.\n\n"
                . "Pour choisir votre mot de passe, ouvrez ce lien, valable 7 jours :\n" . lien_jeton($c, 7) . "\n\n"
                . "Votre adresse peut aussi mettre le site à jour par courriel, en écrivant à " . cfg('imap_user') . ". Le mode d'emploi figure dans l'espace modérateurs.\n");
            flash("Compte créé ; une invitation a été envoyée à $email."); aller('v=comptes');
        case 'compte_modifier':
            if ($id === (int)$u['id'] && (empty($_POST['actif']) || $P('role') !== 'admin')) { flash('Vous ne pouvez pas retirer vos propres droits d\'administrateur.', 'err'); aller('v=comptes'); }
            q('UPDATE ' . t('utilisateurs') . ' SET role = ?, actif = ?, recoit_demandes = ? WHERE id = ?', [isset(ROLES[$P('role')]) ? $P('role') : 'moderateur', (int)!empty($_POST['actif']), (int)!empty($_POST['recoit_demandes']), $id]);
            flash('Compte mis à jour.'); aller('v=comptes');
        case 'compte_lien':
            $c = q('SELECT * FROM ' . t('utilisateurs') . ' WHERE id = ?', [$id])->fetch();
            if ($c) envoyer($c['email'], 'Site de la paroisse : choisir votre mot de passe', "Bonjour,\n\nPour choisir votre mot de passe, ouvrez ce lien, valable 7 jours :\n" . lien_jeton($c, 7) . "\n");
            flash('Lien envoyé.'); aller('v=comptes');
        case 'expediteurs':
            $l = array_values(array_filter(array_map(fn($x) => mb_strtolower(trim($x)), explode("\n", (string)($_POST['liste'] ?? ''))), fn($x) => filter_var($x, FILTER_VALIDATE_EMAIL)));
            definir_param('expediteurs_complementaires', $l); flash('Liste enregistrée.'); aller('v=comptes');
        case 'parametres':
            foreach (['afficher_intentions', 'afficher_carnet', 'proposer_rappel', 'formulaires_actifs', 'indexation'] as $k) definir_param($k, !empty($_POST[$k]));
            definir_param('duree_carnet_jours', max(1, (int)$P('duree_carnet_jours')));
            definir_param('duree_annonce_defaut_jours', max(1, (int)$P('duree_annonce_defaut_jours')));
            definir_param('heure_rapport', min(23, max(0, (int)$P('heure_rapport'))));
            foreach (['delai_reponse', 'bandeau', 'questions_note'] as $k) definir_param($k, $P($k));
            flash('Paramètres enregistrés.'); aller('v=parametres');
        case 'cle_api':
            $ok = ecrire_config(['anthropic_key' => $P('anthropic_key')]);
            flash($ok ? 'Clé API enregistrée.' : 'Écriture de la configuration impossible.', $ok ? 'ok' : 'err'); aller('v=parametres');
    }
    aller($v ? "v=$v" : '');
}

// ---------- Vues ----------
$Q = fn(string $sql, array $p = []) => q($sql, $p)->fetchAll();
switch ($v) {
case '':
    $n = fn($s, $p = []) => (int)q($s, $p)->fetchColumn();
    $tu = [
        ['questions', $n('SELECT COUNT(*) FROM ' . t('questions') . " WHERE statut = 'recue'"), 'question(s) à traiter'],
        ['demandes', $n('SELECT COUNT(*) FROM ' . t('demandes') . ' WHERE traitee = 0'), 'demande(s) de contact en attente'],
        ['messes', $n('SELECT COUNT(*) FROM ' . t('messes') . ' WHERE date >= ?', [aujourdhui()]), 'célébration(s) à venir'],
        ['journal', $n('SELECT COUNT(*) FROM ' . t('journal') . " WHERE statut IN ('erreur','attention','ecarte') AND le > ?", [date('Y-m-d', strtotime('-7 days'))]), 'message(s) à revoir sur 7 jours'],
    ];
    $s = '<div class="tuiles">';
    foreach ($tu as [$k, $nb, $l]) $s .= '<a href="admin.php?v=' . $k . '"><b>' . $nb . '</b>' . h($l) . '</a>';
    $s .= '</div>';
    $maj = param('mise_a_jour', []);
    $s .= '<p>Dernière mise à jour des horaires : ' . h(date_longue($maj['date'] ?? null, false, true)) . ' (' . h($maj['source'] ?? '') . ').</p>';
    if (!cfg('anthropic_key')) $s .= '<p class="flash err">La clé API Anthropic n\'est pas renseignée : la feuille de messe et les messages RETIRER ou MODIFIER ne peuvent pas être lus automatiquement. ' . (est_admin($u) ? '<a href="admin.php?v=parametres">La renseigner</a>' : '') . '</p>';
    if (!param('formulaires_actifs', false)) $s .= '<p class="flash">Les formulaires du site (contact, question anonyme) sont désactivés. ' . (est_admin($u) ? '<a href="admin.php?v=parametres">Les activer</a>' : '') . '</p>';
    $s .= '<h2>Mettre le site à jour par courriel</h2><p>Écrire à <b>' . h(cfg('imap_user')) . '</b> depuis une adresse autorisée. Le traitement a lieu chaque heure ; un accusé de traitement vous est renvoyé. <a href="admin.php?v=aide">Mode d\'emploi</a></p>';
    page('Tableau de bord', $s, $u);
case 'questions':
    $s = '<p>Les questions anonymes arrivent ici sans être publiées. Reformulez au besoin la question pour en retirer tout élément personnel, rédigez la réponse, puis publiez-la ou envoyez-la en privé.</p>';
    if ((int)q('SELECT COUNT(*) FROM ' . t('questions') . " WHERE statut = 'exemple'")->fetchColumn()) $s .= '<p>' . bouton('exemples_valider', [], 'Valider toutes les réponses d\'exemple', 'btn', 'Publier toutes les réponses d\'exemple comme réponses validées ?') . '</p>';
    foreach (STATUTS_QUESTION as $st => $lib) {
        $l = $Q('SELECT * FROM ' . t('questions') . ' WHERE statut = ? ORDER BY ' . ($st === 'recue' ? 'cree_le' : 'theme, ordre, id'), [$st]);
        if (!$l) continue;
        $s .= '<h2>' . h($lib) . ' (' . count($l) . ')</h2><div class="tableau"><table><tr><th>Question</th><th>Thème</th><th>Reçue le</th><th></th></tr>';
        foreach ($l as $x) $s .= '<tr><td>' . h(mb_strimwidth($x['question'], 0, 140, '…')) . ($x['email'] ? ' <span class="pastille att">courriel laissé</span>' : '') . '</td><td>' . h($x['theme']) . '</td><td>' . h(substr($x['cree_le'], 0, 10)) . '</td>'
            . '<td><a class="btn clair" href="admin.php?v=question&id=' . $x['id'] . '">' . ($st === 'recue' ? 'Répondre' : 'Modifier') . '</a></td></tr>';
        $s .= '</table></div>';
    }
    page('Questions', $s, $u);
case 'question':
    $x = q('SELECT * FROM ' . t('questions') . ' WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$x) aller('v=questions');
    $th = array_combine((array)param('themes_questions', []), (array)param('themes_questions', []));
    $deja = $Q('SELECT id, question FROM ' . t('questions') . " WHERE statut IN ('publiee','exemple') AND id <> ? ORDER BY theme, ordre", [$x['id']]);
    $s = ($x['question_recue'] && $x['question_recue'] !== $x['question'] ? '<p><b>Question reçue :</b> ' . nl2br(h($x['question_recue'])) . '</p>' : '')
        . '<p>Statut : <span class="pastille">' . h(STATUTS_QUESTION[$x['statut']] ?? $x['statut']) . '</span>' . ($x['email'] ? ' · la personne a laissé une adresse et peut être prévenue' : ' · aucune adresse laissée') . '</p>'
        . '<form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="id" value="' . $x['id'] . '">'
        . '<label>Question, telle qu\'elle sera publiée<textarea name="question" required>' . h($x['question']) . '</textarea></label>'
        . '<label>Thème<select name="theme">' . options($th, $x['theme']) . '</select></label>'
        . '<label>Réponse (paragraphes séparés par une ligne vide)<textarea name="reponse" style="min-height:14rem">' . h($x['reponse']) . '</textarea></label>'
        . '<label>Ordre d\'affichage dans le thème<input type="number" name="ordre" value="' . (int)$x['ordre'] . '"></label>'
        . ($x['email'] ? '<label class="case"><input type="checkbox" name="prevenir" value="1" checked style="width:auto"> Prévenir la personne par courriel</label>' : '')
        . '<div class="ligne-btn"><button class="btn" name="a" value="question_publier">Publier sur le site</button>'
        . ($x['email'] ? '<button class="btn clair" name="a" value="question_privee">Répondre en privé, sans publier</button>' : '')
        . '<button class="btn clair" name="a" value="question_enregistrer">Enregistrer sans publier</button></div></form>'
        . '<p class="ligne-btn" style="margin-top:1rem">' . bouton('question_statut', ['id' => $x['id'], 'statut' => 'rejetee', 'retour' => 'questions'], 'Écarter') . bouton('question_supprimer', ['id' => $x['id']], 'Supprimer définitivement', 'btn danger', 'Supprimer définitivement cette question ?') . '</p>';
    if ($deja) {
        $s .= '<h2>Réponses déjà publiées</h2><p>Pour renvoyer la personne vers une réponse existante, copiez son lien dans votre réponse privée.</p><ul>';
        foreach ($deja as $d) $s .= '<li>' . h($d['question']) . ' : <code>' . h(url('questions#q' . $d['id'])) . '</code></li>';
        $s .= '</ul>';
    }
    page('Question', $s, $u);
case 'demandes':
    $s = '<p>Demandes reçues par le formulaire de contact. Elles sont transmises par courriel aux personnes désignées et supprimées automatiquement au bout de ' . (int)param('conservation_demandes_jours', 365) . ' jours.</p>';
    foreach ([0 => 'En attente', 1 => 'Traitées'] as $tr => $lib) {
        $l = $Q('SELECT * FROM ' . t('demandes') . ' WHERE traitee = ? ORDER BY cree_le DESC LIMIT 200', [$tr]);
        $s .= '<h2>' . $lib . ' (' . count($l) . ')</h2>';
        foreach ($l as $d) $s .= '<div style="border:1px solid var(--line);padding:1rem;margin-bottom:.8rem;background:var(--paper)"><p><b>' . h($d['prenom']) . '</b> · ' . h($d['contact'])
            . ($d['rappel'] ? ' · <span class="pastille att">souhaite être rappelé' . ($d['telephone'] ? ' au ' . h($d['telephone']) : '') . '</span>' : '') . ' · ' . h(substr($d['cree_le'], 0, 16)) . '</p>'
            . '<p><i>' . h($d['objet']) . '</i></p><p>' . nl2br(h($d['message'])) . '</p>'
            . '<form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="demande_traitee"><input type="hidden" name="id" value="' . $d['id'] . '">'
            . '<label>Suivi<input name="note" value="' . h($d['note']) . '" placeholder="Rappelé le..., rendez-vous fixé..."></label>'
            . '<label class="case"><input type="checkbox" name="traitee" value="1" style="width:auto"' . ($d['traitee'] ? ' checked' : '') . '> Traitée</label>'
            . '<div class="ligne-btn"><button class="btn">Enregistrer</button></div></form>' . bouton('demande_supprimer', ['id' => $d['id']], 'Supprimer', 'btn danger', 'Supprimer cette demande ?') . '</div>';
    }
    page('Demandes de contact', $s, $u);
case 'messes':
    $l = messes_a_venir();
    $s = '<p>Les célébrations sont normalement mises à jour par l\'envoi de la feuille de messe. Ce formulaire sert aux ajouts et corrections ponctuels.</p><div class="tableau"><table><tr><th>Date</th><th>Heure</th><th>Lieu</th><th>Nature et intentions</th><th>Source</th><th></th></tr>';
    foreach ($l as $m) $s .= '<tr><td>' . h(date_longue($m['date'])) . '</td><td>' . h(heure_fr($m['heure'])) . '</td><td>' . h($m['lieu']) . '</td><td>' . h($m['nature']) . ($m['intentions'] ? '<br><small>' . nl2br(h($m['intentions'])) . '</small>' : '') . '</td><td>' . h($m['source']) . '</td>'
        . '<td>' . bouton('messe_supprimer', ['id' => $m['id']], 'Retirer', 'btn clair', 'Retirer cette célébration ?') . '</td></tr>';
    $lieux = array_column(lieux(), 'commune', 'commune');
    $s .= '</table></div><h2>Ajouter une célébration</h2><form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="messe_ajouter">'
        . '<label>Date<input type="date" name="date" required></label><label>Heure<input type="time" name="heure" required></label>'
        . '<label>Lieu<select name="lieu">' . options($lieux, "Saint-Aubin-d'Aubigné") . '</select></label>'
        . '<label>Nature (facultatif : messe des familles, célébration de la Parole...)<input name="nature"></label>'
        . '<label>Intentions (une par ligne)<textarea name="intentions"></textarea></label><div><button class="btn">Ajouter</button></div></form>';
    page('Messes et célébrations', $s, $u);
case 'annonces':
    $ed = isset($_GET['id']) ? q('SELECT * FROM ' . t('annonces') . ' WHERE id = ?', [(int)$_GET['id']])->fetch() : null;
    $s = '<div class="tableau"><table><tr><th>Titre</th><th>Texte</th><th>Jusqu\'au</th><th>Source</th><th></th></tr>';
    foreach ($Q('SELECT * FROM ' . t('annonces') . ' ORDER BY ordre, id') as $a)
        $s .= '<tr><td>' . h($a['titre']) . '</td><td>' . h(mb_strimwidth($a['texte'], 0, 160, '…')) . '</td><td>' . h($a['date_fin'] ? date_longue($a['date_fin'], false, true) : 'sans fin') . '</td><td>' . h($a['source']) . '</td>'
            . '<td class="ligne-btn"><a class="btn clair" href="admin.php?v=annonces&id=' . $a['id'] . '">Modifier</a>' . bouton('annonce_supprimer', ['id' => $a['id']], 'Retirer', 'btn clair', 'Retirer cette annonce ?') . '</td></tr>';
    $s .= '</table></div><h2>' . ($ed ? 'Modifier l\'annonce' : 'Ajouter une annonce') . '</h2><form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="annonce_enregistrer"><input type="hidden" name="id" value="' . (int)($ed['id'] ?? 0) . '">'
        . '<label>Titre<input name="titre" required value="' . h($ed['titre'] ?? '') . '"></label><label>Texte<textarea name="texte">' . h($ed['texte'] ?? '') . '</textarea></label>'
        . '<label>Afficher jusqu\'au (vide : sans fin)<input type="date" name="date_fin" value="' . h($ed['date_fin'] ?? date('Y-m-d', strtotime('+' . (int)param('duree_annonce_defaut_jours', 21) . ' days'))) . '"></label><div><button class="btn">Enregistrer</button></div></form>'
        . '<p><small>Les annonces de source « feuille » sont remplacées à chaque nouvelle feuille de messe.</small></p>';
    page('Annonces', $s, $u);
case 'evenements':
    $s = '<div class="tableau"><table><tr><th>Date</th><th>Titre</th><th>Lieu</th><th>Affiche</th><th></th></tr>';
    foreach ($Q('SELECT * FROM ' . t('evenements') . ' ORDER BY date') as $e)
        $s .= '<tr><td>' . h(date_longue($e['date'], false, true)) . '</td><td>' . h($e['titre']) . '</td><td>' . h($e['lieu']) . '</td><td>' . ($e['image'] ? '<a href="' . h($e['image']) . '">voir</a>' : '') . '</td>'
            . '<td>' . bouton('evenement_supprimer', ['id' => $e['id']], 'Retirer', 'btn clair', 'Retirer cet événement ?') . '</td></tr>';
    $s .= '</table></div><h2>Ajouter un événement</h2><form method="post" class="edit" enctype="multipart/form-data">' . champ_csrf() . '<input type="hidden" name="a" value="evenement_ajouter">'
        . '<label>Titre<input name="titre" required></label><label>Date<input type="date" name="date" required></label><label>Date de fin (facultatif)<input type="date" name="date_fin"></label>'
        . '<label>Heure (facultatif)<input type="time" name="heure"></label><label>Lieu<input name="lieu"></label><label>Présentation<textarea name="texte"></textarea></label>'
        . '<label>Affiche ou photo (facultatif)<input type="file" name="image" accept="image/*"></label><div><button class="btn">Ajouter</button></div></form>';
    page('Agenda', $s, $u);
case 'carnet':
    $s = '<p>Mentions affichées ' . (param('afficher_carnet', true) ? 'pendant ' . (int)param('duree_carnet_jours', 45) . ' jours' : '<b>nulle part : le carnet est masqué dans les paramètres</b>') . '.</p><div class="tableau"><table><tr><th>Type</th><th>Noms</th><th>Date</th><th>Lieu</th><th></th></tr>';
    foreach ($Q('SELECT * FROM ' . t('carnet') . ' ORDER BY date DESC') as $c)
        $s .= '<tr><td>' . h(TYPES_CARNET[$c['type']] ?? $c['type']) . '</td><td>' . h($c['noms']) . '</td><td>' . h(date_longue($c['date'], false, true)) . '</td><td>' . h($c['lieu']) . '</td><td>' . bouton('carnet_supprimer', ['id' => $c['id']], 'Retirer', 'btn clair', 'Retirer cette mention ?') . '</td></tr>';
    $s .= '</table></div><h2>Ajouter une mention</h2><form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="carnet_ajouter">'
        . '<label>Type<select name="type">' . options(TYPES_CARNET, '') . '</select></label><label>Noms<input name="noms" required></label><label>Date<input type="date" name="date" required></label><label>Lieu<input name="lieu"></label><div><button class="btn">Ajouter</button></div></form>';
    page('Carnet paroissial', $s, $u);
case 'contenus':
    $pr = contenu('presentation', []); $f = contenu('accueil_foi', []); $c = contenu('contact', []);
    $txtb = fn(array $l) => implode("\n\n", array_map(fn($b) => $b['titre'] . "\n" . $b['texte'], $l));
    $s = '<form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="contenus">'
        . '<h2>Présentation</h2><label>Accroche de la page d\'accueil<textarea name="accroche">' . h($pr['accroche'] ?? '') . '</textarea></label>'
        . '<label>Texte de la page « La paroisse »<textarea name="presentation">' . h($pr['texte'] ?? '') . '</textarea></label>'
        . '<h2>Encadré d\'accueil</h2><label>Titre<input name="foi_titre" value="' . h($f['titre'] ?? '') . '"></label><label>Texte<textarea name="foi_texte">' . h($f['texte'] ?? '') . '</textarea></label>'
        . '<h2>Contact</h2><label>Horaires d\'accueil<input name="c_accueil" value="' . h($c['accueil'] ?? '') . '"></label><label>Adresse<input name="c_adresse" value="' . h($c['adresse'] ?? '') . '"></label>'
        . '<label>Téléphone<input name="c_telephone" value="' . h($c['telephone'] ?? '') . '"></label><label>Courriel<input name="c_courriel" value="' . h($c['courriel'] ?? '') . '"></label>'
        . '<h2>Démarches</h2><label>Un bloc par démarche : titre sur la première ligne, texte en dessous, une ligne vide entre deux blocs<textarea name="demarches" style="min-height:14rem">' . h($txtb((array)contenu('demarches', []))) . '</textarea></label>'
        . '<h2>Services et mouvements</h2><label>Même présentation<textarea name="vie" style="min-height:12rem">' . h($txtb((array)contenu('vie_paroissiale', []))) . '</textarea></label>'
        . '<h2>Thèmes des questions</h2><label>Un thème par ligne<textarea name="themes">' . h(implode("\n", (array)param('themes_questions', []))) . '</textarea></label>'
        . '<h2>Mentions légales</h2><label>Éditeur, directeur de la publication, hébergeur (OVH SAS, 2 rue Kellermann, 59100 Roubaix), données personnelles<textarea name="mentions" style="min-height:12rem">' . h((string)param('contenu_mentions', '')) . '</textarea></label>'
        . '<div><button class="btn">Enregistrer les textes</button></div></form>';
    $s .= '<h2>Lieux de culte</h2><div class="tableau"><table><tr><th>Commune ou lieu</th><th>Édifice</th><th>Clocher affiché</th><th>Ordre</th></tr>';
    foreach (lieux() as $l) $s .= '<tr><td>' . h($l['commune']) . '</td><td>' . h($l['edifice']) . '</td><td>' . ($l['clocher'] ? 'oui' : 'non') . '</td><td>' . (int)$l['ordre'] . '</td></tr>';
    $s .= '</table></div><form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="lieu_enregistrer"><p>Ajouter ou modifier un lieu (même nom : modification)</p>'
        . '<label>Commune ou lieu<input name="commune" required></label><label>Édifice<input name="edifice"></label><label class="case"><input type="checkbox" name="clocher" value="1" style="width:auto" checked> Afficher parmi les clochers</label>'
        . '<label>Ordre<input type="number" name="ordre" value="100"></label><div><button class="btn">Enregistrer le lieu</button></div></form>';
    page('Textes du site', $s, $u);
case 'journal':
    $s = '<p>Messages reçus par la boîte du site et traitements effectués (400 jours d\'historique).</p><div class="tableau"><table><tr><th>Date</th><th>Expéditeur</th><th>Objet</th><th>Résultat</th></tr>';
    foreach ($Q('SELECT * FROM ' . t('journal') . ' ORDER BY le DESC LIMIT 150') as $j)
        $s .= '<tr><td>' . h(substr($j['le'], 0, 16)) . '</td><td>' . h($j['expediteur']) . '</td><td>' . h($j['objet'] ?: $j['action']) . '</td><td><span class="pastille' . ($j['statut'] !== 'ok' ? ' att' : '') . '">' . h($j['statut']) . '</span><br><small>' . nl2br(h((string)$j['detail'])) . '</small></td></tr>';
    page('Journal', $s . '</table></div>', $u);
case 'comptes':
    if (!est_admin($u)) aller('');
    $s = '<p>Chaque compte actif peut se connecter ici et mettre le site à jour par courriel depuis son adresse. « Reçoit les demandes » : reçoit par courriel les demandes de contact et les questions anonymes.</p>'
        . '<div class="tableau"><table><tr><th>Nom</th><th>Courriel</th><th>Rôle</th><th>Actif</th><th>Reçoit les demandes</th><th></th></tr>';
    foreach ($Q('SELECT * FROM ' . t('utilisateurs') . ' ORDER BY nom') as $c)
        $s .= '<tr><td>' . h($c['nom']) . ($c['mdp_hash'] ? '' : ' <span class="pastille att">invitation en attente</span>') . '</td><td>' . h($c['email']) . '</td>'
            . '<td><select name="role" form="c' . $c['id'] . '">' . options(ROLES, $c['role']) . '</select></td>'
            . '<td><input type="checkbox" form="c' . $c['id'] . '" name="actif" value="1" style="width:auto"' . ($c['actif'] ? ' checked' : '') . '></td>'
            . '<td><input type="checkbox" form="c' . $c['id'] . '" name="recoit_demandes" value="1" style="width:auto"' . ($c['recoit_demandes'] ? ' checked' : '') . '></td>'
            . '<td class="ligne-btn"><form method="post" id="c' . $c['id'] . '">' . champ_csrf() . '<input type="hidden" name="a" value="compte_modifier"><input type="hidden" name="id" value="' . $c['id'] . '"><button class="btn clair">Enregistrer</button></form>'
            . bouton('compte_lien', ['id' => $c['id']], 'Renvoyer un lien de mot de passe') . '</td></tr>';
    $s .= '</table></div><h2>Ajouter un modérateur</h2><form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="compte_ajouter">'
        . '<label>Nom<input name="nom" required></label><label>Courriel<input type="email" name="email" required></label><label>Rôle<select name="role">' . options(ROLES, 'moderateur') . '</select></label>'
        . '<label class="case"><input type="checkbox" name="recoit_demandes" value="1" style="width:auto"> Reçoit les demandes de contact et les questions</label><div><button class="btn">Créer et envoyer l\'invitation</button></div></form>'
        . '<h2>Autres adresses autorisées à envoyer des mises à jour</h2><p>Adresses sans compte (secrétariat, adresse du presbytère), une par ligne.</p><form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="expediteurs">'
        . '<textarea name="liste">' . h(implode("\n", (array)param('expediteurs_complementaires', []))) . '</textarea><div><button class="btn">Enregistrer</button></div></form>';
    page('Comptes et adresses autorisées', $s, $u);
case 'parametres':
    if (!est_admin($u)) aller('');
    $cb = fn($k, $l) => '<label class="case"><input type="checkbox" name="' . $k . '" value="1" style="width:auto"' . (param($k, false) ? ' checked' : '') . '> ' . h($l) . '</label>';
    $s = '<form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="parametres">'
        . '<h2>Publication</h2>' . $cb('afficher_intentions', 'Afficher les intentions de messe') . $cb('afficher_carnet', 'Afficher le carnet (baptêmes, mariages, obsèques)')
        . '<label>Durée d\'affichage du carnet, en jours<input type="number" name="duree_carnet_jours" value="' . (int)param('duree_carnet_jours', 45) . '"></label>'
        . '<label>Durée d\'affichage par défaut d\'une annonce, en jours<input type="number" name="duree_annonce_defaut_jours" value="' . (int)param('duree_annonce_defaut_jours', 21) . '"></label>'
        . '<label>Bandeau en haut du site (vide : aucun)<input name="bandeau" value="' . h((string)param('bandeau', '')) . '"></label>'
        . '<label>Avertissement sur les réponses d\'exemple<input name="questions_note" value="' . h((string)param('questions_note', '')) . '"></label>'
        . $cb('indexation', 'Autoriser le référencement par les moteurs de recherche (à cocher à l\'ouverture publique)')
        . '<h2>Formulaires</h2>' . $cb('formulaires_actifs', 'Activer les formulaires de contact et de question anonyme') . $cb('proposer_rappel', 'Proposer l\'option « être rappelé par téléphone »')
        . '<label>Délai de réponse annoncé<input name="delai_reponse" value="' . h((string)param('delai_reponse', '')) . '"></label>'
        . '<h2>Compte rendu</h2><label>Heure d\'envoi du compte rendu quotidien aux administrateurs<input type="number" min="0" max="23" name="heure_rapport" value="' . (int)param('heure_rapport', 7) . '"></label>'
        . '<div><button class="btn">Enregistrer</button></div></form>'
        . '<h2>Clé API Anthropic</h2><p>Nécessaire à la lecture de la feuille de messe et des messages RETIRER et MODIFIER. État : <b>' . (cfg('anthropic_key') ? 'renseignée' : 'absente') . '</b>.</p>'
        . '<form method="post" class="edit">' . champ_csrf() . '<input type="hidden" name="a" value="cle_api"><label>Nouvelle clé<input type="password" name="anthropic_key" autocomplete="off" placeholder="sk-ant-..."></label><div><button class="btn">Enregistrer la clé</button></div></form>'
        . '<h2>Tâche planifiée</h2><p>Dans l\'espace client OVH, onglet Cron de l\'hébergement : commande <code>www/cron.php</code>, PHP 8.4, toutes les heures.</p>';
    page('Paramètres', $s, $u);
case 'aide':
    $b = h((string)cfg('imap_user'));
    $s = '<p>Toute mise à jour se fait en écrivant à <b>' . $b . '</b> depuis une adresse autorisée. Le premier mot de l\'objet indique la nature du message. Le traitement a lieu chaque heure et un accusé vous est renvoyé.</p>'
        . '<div class="tableau"><table><tr><th>Objet</th><th>Corps du message</th><th>Effet</th></tr>'
        . '<tr><td>FEUILLE</td><td>La feuille paroissiale en pièce jointe, PDF ou photo nette de chaque page</td><td>Remplace les célébrations de la période couverte, les annonces et événements de la feuille précédente ; complète le carnet</td></tr>'
        . '<tr><td>ANNONCE : Concert d\'orgue</td><td>Le texte de l\'annonce ; facultativement une ligne « Jusqu\'au : 21/05/2027 »</td><td>Publie l\'annonce jusqu\'à la date indiquée, 21 jours par défaut</td></tr>'
        . '<tr><td>ÉVÉNEMENT : Concert de Noël</td><td>« Date : 20/12/2026 », « Heure : 20h30 », « Lieu : église de Saint-Aubin », puis la présentation ; affiche en pièce jointe</td><td>Ajoute l\'événement à l\'agenda, retiré après sa date</td></tr>'
        . '<tr><td>MESSE</td><td>« Date : 14/11/2026 », « Heure : 11h », « Lieu : Feins », facultativement « Intentions : ... » et « Nature : messe des familles »</td><td>Ajoute ou remplace la célébration</td></tr>'
        . '<tr><td>RETIRER : messe du 8 novembre à Feins</td><td>Rien, ou une précision</td><td>Retire l\'élément désigné s\'il est identifié sans ambiguïté</td></tr>'
        . '<tr><td>MODIFIER : Contact</td><td>Le nouveau texte ou la modification souhaitée</td><td>Modifie la rubrique (présentation, contact, démarches, services)</td></tr>'
        . '<tr><td>QUESTION : Comment se confesser ?</td><td>Facultativement « Thème : Sacrements », puis la réponse</td><td>Publie la question et sa réponse sur la page « Vos questions »</td></tr></table></div>'
        . '<p>Un message d\'une adresse non autorisée n\'est jamais publié : il apparaît au journal. Un paroissien qui souhaite publier une information l\'adresse à un modérateur, qui la transfère s\'il l\'approuve.</p>'
        . '<p>Les mêmes opérations sont possibles directement dans cet espace : menus Messes, Annonces, Agenda, Carnet et Textes du site.</p>';
    page('Mode d\'emploi', $s, $u);
default:
    aller('');
}
