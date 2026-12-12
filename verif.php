<?php
// Vérification de l'hébergement pour le site de la paroisse.
// À déposer dans le dossier www, à ouvrir une fois dans le navigateur, puis à SUPPRIMER.
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

function ligne(string $libelle, bool $ok, string $detail = ''): string {
    $etat = $ok ? '<b style="color:#1a7f37">OK</b>' : '<b style="color:#c62828">NON</b>';
    return '<tr><td>' . htmlspecialchars($libelle) . '</td><td>' . $etat . '</td><td>' . htmlspecialchars($detail) . '</td></tr>';
}

function socket_ouvert(string $hote, int $port): array {
    $err = ''; $no = 0;
    $t = microtime(true);
    $f = @stream_socket_client("ssl://$hote:$port", $no, $err, 6);
    if ($f) { $banniere = trim((string)fgets($f, 200)); fclose($f); return [true, round((microtime(true) - $t) * 1000) . ' ms ' . mb_substr($banniere, 0, 60)]; }
    return [false, "$no $err"];
}

$l = [];
$l[] = ligne('Version de PHP', version_compare(PHP_VERSION, '8.1', '>='), PHP_VERSION);
foreach (['pdo_mysql' => 'Base MySQL (PDO)', 'curl' => 'Appels HTTPS (cURL)', 'openssl' => 'Chiffrement (OpenSSL)', 'mbstring' => 'Texte multilingue (mbstring)', 'fileinfo' => 'Type des pièces jointes (fileinfo)', 'gd' => 'Images (GD)', 'imap' => 'Lecture de boîte mail (extension imap, facultative)'] as $ext => $lib) {
    $l[] = ligne($lib, extension_loaded($ext));
}
$l[] = ligne('Envoi de courriels (mail)', function_exists('mail'));
$l[] = ligne('Connexions sortantes (stream_socket_client)', function_exists('stream_socket_client'));

foreach ([['ssl0.ovh.net', 993], ['imap.mail.ovh.net', 993], ['pro1.mail.ovh.net', 993]] as [$h, $p]) {
    [$ok, $d] = socket_ouvert($h, $p);
    $l[] = ligne("Boîte mail OVH : $h:$p", $ok, $d);
}

if (extension_loaded('curl')) {
    $c = curl_init('https://api.anthropic.com/v1/models');
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['anthropic-version: 2023-06-01']]);
    $r = curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $err = curl_error($c);
    curl_close($c);
    // Sans clé, l'API répond 401 : la connexion est donc établie.
    $l[] = ligne('API Anthropic (api.anthropic.com)', $code > 0, $code > 0 ? "réponse HTTP $code (401 attendu sans clé)" : $err);
} else {
    $l[] = ligne('API Anthropic (api.anthropic.com)', false, 'cURL absent');
}

$l[] = ligne('Fuseau horaire', true, date_default_timezone_get() . ' ' . date('Y-m-d H:i'));
$l[] = ligne('Dossier accessible en écriture', is_writable(__DIR__), __DIR__);
$l[] = ligne('Limite mémoire', true, (string)ini_get('memory_limit'));
$l[] = ligne('Taille maximale d\'envoi', true, (string)ini_get('upload_max_filesize'));
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Vérification de l'hébergement</title>
<style>body{font:15px system-ui,sans-serif;max-width:900px;margin:2rem auto;padding:0 1rem}td{padding:.35rem .6rem;border-bottom:1px solid #ddd;vertical-align:top}</style></head>
<body><h1>Vérification de l'hébergement</h1>
<p>Copiez l'intégralité de ce tableau et transmettez-le, puis supprimez le fichier verif.php du serveur.</p>
<table><?= implode("\n", $l) ?></table>
</body></html>
