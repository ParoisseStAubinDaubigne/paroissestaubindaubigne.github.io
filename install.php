<?php
// Paroisse : installation (une seule fois). Crée la configuration, les tables, le premier administrateur
// et reprend les contenus de la maquette. Refuse toute nouvelle exécution une fois la configuration écrite.
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');

function page_install(string $corps): never {
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>Installation du site</title><link rel="stylesheet" href="style.css"></head>'
        . '<body class="admin"><header class="hero petit"><div class="wrap"><div class="eyebrow">Installation</div>'
        . '<span class="site">Paroisse Saint-Aubin de l\'Illet</span></div></header><main><div class="wrap">' . $corps . '</div></main></body></html>';
    exit;
}

if (config_presente()) page_install('<p>Le site est déjà installé. <a href="admin.php">Espace modérateurs</a></p>');

function schema(): array {
    $T = fn($n) => t($n);
    return [
        "CREATE TABLE IF NOT EXISTS {$T('parametres')} (cle VARCHAR(80) PRIMARY KEY, valeur MEDIUMTEXT NOT NULL) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('utilisateurs')} (id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
            role VARCHAR(20) NOT NULL DEFAULT 'moderateur', mdp_hash VARCHAR(255) NULL, jeton VARCHAR(64) NULL, jeton_expire DATETIME NULL,
            actif TINYINT NOT NULL DEFAULT 1, recoit_demandes TINYINT NOT NULL DEFAULT 0, cree_le DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('lieux')} (id INT AUTO_INCREMENT PRIMARY KEY, commune VARCHAR(120) NOT NULL UNIQUE, edifice VARCHAR(190) NOT NULL DEFAULT '',
            clocher TINYINT NOT NULL DEFAULT 1, ordre INT NOT NULL DEFAULT 100) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('jours')} (date DATE PRIMARY KEY, libelle VARCHAR(250) NOT NULL) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('messes')} (id INT AUTO_INCREMENT PRIMARY KEY, date DATE NOT NULL, heure TIME NOT NULL, lieu VARCHAR(120) NOT NULL,
            edifice VARCHAR(190) NULL, nature VARCHAR(250) NULL, intentions TEXT NULL, source VARCHAR(20) NOT NULL DEFAULT 'feuille', INDEX(date)) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('annonces')} (id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(250) NOT NULL, texte TEXT NOT NULL, date_fin DATE NULL,
            source VARCHAR(20) NOT NULL DEFAULT 'feuille', ordre INT NOT NULL DEFAULT 100) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('evenements')} (id INT AUTO_INCREMENT PRIMARY KEY, titre VARCHAR(250) NOT NULL, date DATE NOT NULL, date_fin DATE NULL,
            heure TIME NULL, lieu VARCHAR(190) NULL, texte TEXT NULL, image VARCHAR(250) NULL, source VARCHAR(20) NOT NULL DEFAULT 'mail', INDEX(date)) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('carnet')} (id INT AUTO_INCREMENT PRIMARY KEY, type VARCHAR(20) NOT NULL, noms VARCHAR(250) NOT NULL, date DATE NOT NULL,
            lieu VARCHAR(120) NULL, UNIQUE KEY u (type, noms, date)) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('questions')} (id INT AUTO_INCREMENT PRIMARY KEY, theme VARCHAR(120) NULL, question TEXT NOT NULL, question_recue TEXT NULL,
            reponse MEDIUMTEXT NULL, statut VARCHAR(20) NOT NULL DEFAULT 'recue', email VARCHAR(190) NULL, ordre INT NOT NULL DEFAULT 100,
            cree_le DATETIME NOT NULL, publie_le DATETIME NULL, INDEX(statut)) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('demandes')} (id INT AUTO_INCREMENT PRIMARY KEY, prenom VARCHAR(120) NOT NULL, contact VARCHAR(190) NOT NULL,
            telephone VARCHAR(40) NULL, rappel TINYINT NOT NULL DEFAULT 0, objet VARCHAR(190) NOT NULL, message TEXT NOT NULL,
            cree_le DATETIME NOT NULL, traitee TINYINT NOT NULL DEFAULT 0, note TEXT NULL) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('journal')} (id INT AUTO_INCREMENT PRIMARY KEY, le DATETIME NOT NULL, source VARCHAR(30) NOT NULL, expediteur VARCHAR(190) NULL,
            objet VARCHAR(250) NULL, action VARCHAR(250) NOT NULL, detail MEDIUMTEXT NULL, statut VARCHAR(20) NOT NULL DEFAULT 'ok', INDEX(le)) DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS {$T('envois')} (id INT AUTO_INCREMENT PRIMARY KEY, ip_hash CHAR(64) NOT NULL, le DATETIME NOT NULL, INDEX(ip_hash, le)) DEFAULT CHARSET=utf8mb4",
    ];
}

function reprendre_donnees(): void {
    $d = json_decode((string)file_get_contents(__DIR__ . '/prive/donnees-initiales.json'), true);
    if (!is_array($d)) return;
    $o = 0;
    foreach ($d['lieux'] as $commune => $edifice) {
        $clocher = in_array($commune, $d['presentation']['clochers'] ?? [], true) ? 1 : 0;
        q('INSERT IGNORE INTO ' . t('lieux') . ' (commune, edifice, clocher, ordre) VALUES (?, ?, ?, ?)', [$commune, $edifice, $clocher, $o += 10]);
    }
    foreach ($d['jours'] as $j) q('INSERT IGNORE INTO ' . t('jours') . ' (date, libelle) VALUES (?, ?)', [$j['date'], $j['libelle']]);
    foreach ($d['messes'] as $m) q('INSERT INTO ' . t('messes') . ' (date, heure, lieu, nature, intentions, source) VALUES (?, ?, ?, ?, ?, ?)',
        [$m['date'], $m['heure'], $m['lieu'], $m['nature'] ?? null, implode("\n", $m['intentions'] ?? []), 'feuille']);
    foreach ($d['annonces'] as $a) q('INSERT INTO ' . t('annonces') . ' (titre, texte, date_fin, source) VALUES (?, ?, ?, ?)', [$a['titre'], $a['texte'], $a['date_fin'] ?: null, $a['source'] ?? 'mail']);
    foreach ($d['evenements'] as $e) q('INSERT INTO ' . t('evenements') . ' (titre, date, date_fin, heure, lieu, texte, source) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$e['titre'], $e['date'], $e['date_fin'] ?? null, $e['heure'] ?? null, $e['lieu'] ?? null, $e['texte'] ?? '', $e['source'] ?? 'mail']);
    foreach ($d['carnet'] as $type => $l) foreach ($l as $c) q('INSERT IGNORE INTO ' . t('carnet') . ' (type, noms, date, lieu) VALUES (?, ?, ?, ?)', [$type, $c['noms'], $c['date'], $c['lieu']]);
    $o = 0;
    foreach ($d['questions'] as $qq) q('INSERT INTO ' . t('questions') . ' (theme, question, reponse, statut, ordre, cree_le, publie_le) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$qq['theme'], $qq['question'], $qq['reponse'], 'exemple', $o += 10, maintenant(), maintenant()]);
    foreach ($d['parametres'] as $k => $v) definir_param($k, $v);
    definir_param('themes_questions', $d['themes_questions']);
    definir_param('contenu_presentation', $d['presentation']);
    definir_param('contenu_accueil_foi', $d['accueil_foi']);
    definir_param('contenu_contact', $d['contact']);
    definir_param('contenu_demarches', $d['demarches']);
    definir_param('contenu_vie_paroissiale', $d['vie_paroissiale']);
    definir_param('formulaires_actifs', false);
    definir_param('delai_reponse', 'sous huit jours');
    definir_param('conservation_demandes_jours', 365);
    definir_param('expediteurs_complementaires', []);
    definir_param('heure_rapport', 7);
    definir_param('mise_a_jour', ['date' => aujourdhui(), 'source' => 'reprise des contenus de la maquette']);
}

$erreurs = [];
$v = fn($k, $d = '') => trim((string)($_POST[$k] ?? $d));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $c = [
        'db_host' => $v('db_host'), 'db_name' => $v('db_name'), 'db_user' => $v('db_user'), 'db_pass' => (string)($_POST['db_pass'] ?? ''),
        'imap_host' => $v('imap_host', 'ssl0.ovh.net'), 'imap_user' => $v('imap_user'), 'imap_pass' => (string)($_POST['imap_pass'] ?? ''),
        'anthropic_key' => $v('anthropic_key'), 'anthropic_model' => 'claude-sonnet-5-5',
        'base_url' => $v('base_url'), 'mail_from' => $v('imap_user'), 'mail_from_nom' => "Paroisse Saint-Aubin de l'Illet",
        'mail_desactive' => false, 'cron_cle' => jeton(),
    ];
    // La base doit être une base OVH interne : un tiers ne peut pas l'utiliser sans en connaître le mot de passe.
    if (!preg_match('/^([a-z0-9-]+\.mysql\.db|mysql\d+\.eu\d+(\.[a-z0-9.-]+)?)$/', $c['db_host'])) $erreurs[] = 'Serveur de base de données invalide (adresse indiquée par OVH attendue).';
    if (!filter_var($c['imap_user'], FILTER_VALIDATE_EMAIL)) $erreurs[] = 'Adresse de la boîte du site invalide.';
    if (!filter_var($v('admin_email'), FILTER_VALIDATE_EMAIL)) $erreurs[] = 'Adresse de l\'administrateur invalide.';
    if (mb_strlen((string)($_POST['admin_pass'] ?? '')) < 10) $erreurs[] = 'Le mot de passe de l\'administrateur doit compter au moins 10 caractères.';
    if (!$erreurs) {
        $GLOBALS['CFG'] = $c;
        try { db(); } catch (Throwable $e) {
            $m = $e->getMessage();
            $erreurs[] = 'Connexion à la base impossible (' . (str_contains($m, 'Access denied') ? 'mot de passe ou utilisateur refusé' : (str_contains($m, 'Unknown database') ? 'nom de la base inconnu' : 'serveur injoignable')) . ').';
        }
    }
    if (!$erreurs && function_exists('imap_open')) {
        $mb = @imap_open('{' . $c['imap_host'] . ':993/imap/ssl}INBOX', $c['imap_user'], $c['imap_pass'], OP_READONLY, 1);
        if (!$mb) { $erreurs[] = 'Connexion à la boîte du site impossible : vérifier l\'adresse et son mot de passe.'; imap_errors(); }
        else imap_close($mb);
    }
    if (!$erreurs) {
        foreach (schema() as $sql) db()->exec($sql);
        reprendre_donnees();
        q('INSERT INTO ' . t('utilisateurs') . ' (nom, email, role, mdp_hash, actif, recoit_demandes, cree_le) VALUES (?, ?, ?, ?, 1, 1, ?)',
          [$v('admin_nom'), mb_strtolower($v('admin_email')), 'admin', password_hash((string)$_POST['admin_pass'], PASSWORD_DEFAULT), maintenant()]);
        $php = "<?php\n// Configuration du site de la paroisse : fichier écrit par install.php, à ne pas diffuser.\nreturn " . var_export($c, true) . ";\n";
        if (@file_put_contents(chemin_config(), $php) === false) {
            page_install('<p class="flash err">Les tables sont créées, mais le fichier de configuration n\'a pas pu être écrit.</p>');
        }
        @chmod(chemin_config(), 0600);
        page_install('<div class="flash">Installation terminée.</div>'
            . '<p>Dernière étape, dans l\'espace client OVH, onglet <b>Cron</b> de l\'hébergement : ajouter une tâche, commande <code>www/cron.php</code>, langage PHP 8.4, fréquence <b>toutes les heures</b>.</p>'
            . '<p><a class="btn" href="admin.php">Ouvrir l\'espace modérateurs</a></p>');
    }
}

$base = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'paroisse-saint-aubin-illet.org');
$f = fn($k, $d = '') => h($_POST[$k] ?? $d);
page_install(
    '<h1>Installation du site</h1>'
    . ($erreurs ? '<div class="flash err">' . implode('<br>', array_map('h', $erreurs)) . '</div>' : '')
    . '<p>Les mots de passe saisis ici sont enregistrés dans un fichier de configuration placé hors du dossier public. Ils ne sont transmis à personne.</p>'
    . '<form method="post" class="edit" autocomplete="off">'
    . '<h2>Base de données</h2>'
    . '<label>Serveur<input name="db_host" required value="' . $f('db_host', 'paroisb111.mysql.db') . '"></label>'
    . '<label>Nom de la base<input name="db_name" required value="' . $f('db_name', 'paroisb111') . '"></label>'
    . '<label>Utilisateur<input name="db_user" required value="' . $f('db_user', 'paroisb111') . '"></label>'
    . '<label>Mot de passe de la base<input type="password" name="db_pass" required autocomplete="new-password"></label>'
    . '<h2>Boîte de réception du site</h2>'
    . '<label>Adresse<input name="imap_user" type="email" required value="' . $f('imap_user', 'site@paroisse-saint-aubin-illet.org') . '"></label>'
    . '<label>Mot de passe de la boîte<input type="password" name="imap_pass" required autocomplete="new-password"></label>'
    . '<input type="hidden" name="imap_host" value="ssl0.ovh.net">'
    . '<h2>Lecture de la feuille de messe</h2>'
    . '<label>Clé API Anthropic (facultative, ajoutable plus tard)<input type="password" name="anthropic_key" autocomplete="off" placeholder="sk-ant-..."></label>'
    . '<h2>Premier administrateur</h2>'
    . '<label>Nom<input name="admin_nom" required value="' . $f('admin_nom', 'Patrice Valantin') . '"></label>'
    . '<label>Courriel<input name="admin_email" type="email" required value="' . $f('admin_email') . '"></label>'
    . '<label>Mot de passe de connexion (10 caractères au moins)<input type="password" name="admin_pass" required minlength="10" autocomplete="new-password"></label>'
    . '<input type="hidden" name="base_url" value="' . h($base) . '">'
    . '<div><button class="btn" type="submit">Installer</button></div></form>'
);
