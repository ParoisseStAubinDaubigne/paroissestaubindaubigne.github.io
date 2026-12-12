<?php
// Paroisse : fonctions communes (configuration, base de données, sessions, droits, courriels, rendu).
declare(strict_types=1);

const VERSION = '1.0';
const TYPES_CARNET = ['baptemes' => 'Baptêmes', 'mariages' => 'Mariages', 'obseques' => 'Obsèques'];
const STATUTS_QUESTION = ['recue' => 'À traiter', 'publiee' => 'Publiée', 'exemple' => 'Exemple à valider', 'privee' => 'Réponse privée', 'rejetee' => 'Écartée'];
const ROLES = ['admin' => 'Administrateur', 'moderateur' => 'Modérateur'];

/** Emplacement du fichier de configuration : hors du dossier web si possible. */
function chemin_config(): string {
    $hors = dirname(__DIR__) . '/config-paroisse.php';
    if (is_file($hors) || is_writable(dirname(__DIR__))) return $hors;
    return __DIR__ . '/prive/config.php';
}
function config_presente(): bool { return is_file(chemin_config()); }

$CFG = config_presente() ? require chemin_config() : [];
date_default_timezone_set('Europe/Paris');
mb_internal_encoding('UTF-8');

function cfg(string $k, $defaut = null) { global $CFG; return $CFG[$k] ?? $defaut; }
function t(string $nom): string { return 'par_' . $nom; }
function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function maintenant(): string { return date('Y-m-d H:i:s'); }
function aujourdhui(): string { return date('Y-m-d'); }
function jeton(): string { return bin2hex(random_bytes(24)); }
function url(string $q = ''): string { return rtrim((string)cfg('base_url', ''), '/') . '/' . $q; }

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . cfg('db_host') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4', cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }

// ---------- Paramètres et contenus éditables ----------
function param(string $cle, $defaut = null) {
    static $cache = null;
    if ($cache === null) $cache = array_column(q('SELECT cle, valeur FROM ' . t('parametres'))->fetchAll(), 'valeur', 'cle');
    if (!array_key_exists($cle, $cache)) return $defaut;
    $v = json_decode((string)$cache[$cle], true);
    return $v ?? $defaut;
}
function definir_param(string $cle, $valeur): void {
    q('INSERT INTO ' . t('parametres') . ' (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)',
      [$cle, json_encode($valeur, JSON_UNESCAPED_UNICODE)]);
}

// ---------- Dates ----------
const JOURS_FR = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const MOIS_COURT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
function date_longue(?string $d, bool $jour = true, bool $annee = false): string {
    if (!$d) return '';
    $ts = strtotime($d);
    $j = (int)date('j', $ts);
    $s = ($j === 1 ? '1er' : (string)$j) . ' ' . MOIS_FR[(int)date('n', $ts) - 1];
    if ($annee) $s .= ' ' . date('Y', $ts);
    if ($jour) $s = ucfirst(JOURS_FR[(int)date('N', $ts) - 1]) . ' ' . $s;
    return $s;
}
function heure_fr(?string $h): string {
    if (!$h) return '';
    [$hh, $mm] = array_map('intval', explode(':', $h));
    return $hh . ' h ' . sprintf('%02d', $mm);
}
/** Convertit « 14/11/2026 », « 14-11-26 » ou « 2026-11-14 » en AAAA-MM-JJ ; null si invalide. */
function date_iso(string $s): ?string {
    $s = trim($s);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m)) [$a, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2,4})$#', $s, $m)) [$j, $mo, $a] = [(int)$m[1], (int)$m[2], (int)$m[3] < 100 ? 2000 + (int)$m[3] : (int)$m[3]];
    else return null;
    return checkdate($mo, $j, $a) ? sprintf('%04d-%02d-%02d', $a, $mo, $j) : null;
}
/** Convertit « 10h30 », « 10 h 30 », « 10:30 », « 9h » en HH:MM ; null si invalide. */
function heure_iso(string $s): ?string {
    if (!preg_match('/^\s*(\d{1,2})\s*(?:h|:|H)\s*(\d{2})?\s*$/u', $s, $m)) return null;
    $hh = (int)$m[1]; $mm = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
    return $hh < 24 && $mm < 60 ? sprintf('%02d:%02d', $hh, $mm) : null;
}

// ---------- Sessions, comptes, droits ----------
function demarrer_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('paroisse_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
function moi(): ?array {
    demarrer_session();
    if (empty($_SESSION['uid'])) return null;
    $u = q('SELECT * FROM ' . t('utilisateurs') . ' WHERE id = ? AND actif = 1', [(int)$_SESSION['uid']])->fetch();
    return $u ?: null;
}
function connecter(array $u): void { demarrer_session(); session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; }
function deconnecter(): void { demarrer_session(); $_SESSION = []; session_destroy(); }
function csrf(): string { demarrer_session(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = jeton(); return $_SESSION['csrf']; }
function champ_csrf(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function verifier_csrf(): void {
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Formulaire expiré : revenir en arrière et recharger la page.'); }
}
function est_admin(?array $u): bool { return $u !== null && $u['role'] === 'admin'; }

/** Adresses autorisées à mettre le site à jour par courriel : comptes actifs et adresses complémentaires. */
function expediteurs_autorises(): array {
    $l = array_map('mb_strtolower', array_column(q('SELECT email FROM ' . t('utilisateurs') . ' WHERE actif = 1')->fetchAll(), 'email'));
    foreach ((array)param('expediteurs_complementaires', []) as $e) $l[] = mb_strtolower(trim((string)$e));
    return array_values(array_unique(array_filter($l)));
}

// ---------- Courriels ----------
function envoyer(string $a, string $sujet, string $texte, ?string $repondre_a = null): bool {
    if (cfg('mail_desactive')) return true;
    $de = (string)cfg('mail_from');
    $entetes = 'From: =?UTF-8?B?' . base64_encode((string)cfg('mail_from_nom', 'Paroisse')) . "?= <$de>\r\n"
        . ($repondre_a && filter_var($repondre_a, FILTER_VALIDATE_EMAIL) ? "Reply-To: $repondre_a\r\n" : '')
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    return @mail($a, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $texte, $entetes, '-f' . $de);
}
function journaliser(string $source, string $action, string $detail = '', string $statut = 'ok', string $expediteur = '', string $objet = ''): void {
    q('INSERT INTO ' . t('journal') . ' (le, source, expediteur, objet, action, detail, statut) VALUES (?, ?, ?, ?, ?, ?, ?)',
      [maintenant(), $source, mb_substr($expediteur, 0, 190), mb_substr($objet, 0, 250), mb_substr($action, 0, 250), $detail, $statut]);
}

// ---------- Lecture des contenus ----------
function lieux(): array { return q('SELECT * FROM ' . t('lieux') . ' ORDER BY ordre, commune')->fetchAll(); }
function edifice_de(string $lieu): string {
    static $l = null;
    if ($l === null) $l = array_column(lieux(), 'edifice', 'commune');
    return (string)($l[$lieu] ?? '');
}
function messes_a_venir(?string $jusqu_au = null): array {
    $p = [aujourdhui()]; $w = 'date >= ?';
    if ($jusqu_au) { $w .= ' AND date <= ?'; $p[] = $jusqu_au; }
    return q('SELECT * FROM ' . t('messes') . " WHERE $w ORDER BY date, heure", $p)->fetchAll();
}
function libelles_jours(): array { return array_column(q('SELECT date, libelle FROM ' . t('jours') . ' WHERE date >= ?', [aujourdhui()])->fetchAll(), 'libelle', 'date'); }
function annonces_en_cours(): array { return q('SELECT * FROM ' . t('annonces') . ' WHERE date_fin IS NULL OR date_fin >= ? ORDER BY ordre, id', [aujourdhui()])->fetchAll(); }
function evenements_a_venir(?int $n = null): array {
    $s = 'SELECT * FROM ' . t('evenements') . ' WHERE COALESCE(date_fin, date) >= ? ORDER BY date, heure';
    if ($n) $s .= ' LIMIT ' . (int)$n;
    return q($s, [aujourdhui()])->fetchAll();
}
function carnet(): array {
    $limite = date('Y-m-d', strtotime('-' . (int)param('duree_carnet_jours', 45) . ' days'));
    $r = [];
    foreach (q('SELECT * FROM ' . t('carnet') . ' WHERE date >= ? ORDER BY date', [$limite])->fetchAll() as $c) $r[$c['type']][] = $c;
    return $r;
}
function contenu(string $cle, $defaut = null) { return param('contenu_' . $cle, $defaut); }

// ---------- Purge des éléments périmés ----------
function purger(): array {
    $auj = aujourdhui();
    $n = [];
    $n['messes'] = q('DELETE FROM ' . t('messes') . ' WHERE date < ?', [$auj])->rowCount();
    $n['jours'] = q('DELETE FROM ' . t('jours') . ' WHERE date < ?', [$auj])->rowCount();
    $n['annonces'] = q('DELETE FROM ' . t('annonces') . ' WHERE date_fin IS NOT NULL AND date_fin < ?', [$auj])->rowCount();
    foreach (q('SELECT id, image FROM ' . t('evenements') . ' WHERE COALESCE(date_fin, date) < ?', [$auj])->fetchAll() as $e) {
        if ($e['image'] && str_starts_with($e['image'], 'uploads/evenements/')) @unlink(__DIR__ . '/' . $e['image']);
        q('DELETE FROM ' . t('evenements') . ' WHERE id = ?', [$e['id']]);
        $n['evenements'] = ($n['evenements'] ?? 0) + 1;
    }
    $limite = date('Y-m-d', strtotime('-' . (int)param('duree_carnet_jours', 45) . ' days'));
    $n['carnet'] = q('DELETE FROM ' . t('carnet') . ' WHERE date < ?', [$limite])->rowCount();
    $conserv = (int)param('conservation_demandes_jours', 365);
    $n['demandes'] = q('DELETE FROM ' . t('demandes') . ' WHERE cree_le < ?', [date('Y-m-d H:i:s', strtotime("-$conserv days"))])->rowCount();
    $n['questions'] = q('UPDATE ' . t('questions') . " SET email = NULL WHERE email IS NOT NULL AND cree_le < ?", [date('Y-m-d H:i:s', strtotime('-180 days'))])->rowCount();
    return array_filter($n);
}

/** Enregistre une image envoyée (affiche, photo) après réduction et réencodage en JPEG. */
function enregistrer_image(string $octets, string $prefixe): ?string {
    $im = @imagecreatefromstring($octets);
    if (!$im) return null;
    $l = imagesx($im); $hh = imagesy($im);
    $k = min(1, 1200 / max(1, $l), 1800 / max(1, $hh));
    if ($k < 1) { $r = imagescale($im, (int)round($l * $k), (int)round($hh * $k)); if ($r) { imagedestroy($im); $im = $r; } }
    $nom = 'uploads/evenements/' . preg_replace('/[^a-z0-9-]/', '', $prefixe) . '-' . substr(jeton(), 0, 8) . '.jpg';
    @mkdir(__DIR__ . '/uploads/evenements', 0755, true);
    $ok = imagejpeg($im, __DIR__ . '/' . $nom, 82);
    imagedestroy($im);
    return $ok ? $nom : null;
}

function identifiant(string $s): string {
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-') ?: 'element';
}
