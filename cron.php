<?php
// Paroisse : tâche planifiée horaire. Relève la boîte du site, retire les éléments périmés
// et adresse chaque jour aux administrateurs le compte rendu des traitements.
// Appel : Cron OVH (commande www/cron.php) ou https://.../cron.php?cle=CLE_CRON
declare(strict_types=1);
require __DIR__ . '/courrier.php';

if (!config_presente()) exit("Site non installé.\n");
if (PHP_SAPI !== 'cli' && !hash_equals((string)cfg('cron_cle'), (string)($_GET['cle'] ?? ''))) { http_response_code(403); exit('Clé invalide.'); }
header('Content-Type: text/plain; charset=utf-8');
set_time_limit(600);

$verrou = fopen(sys_get_temp_dir() . '/paroisse-cron-' . md5(__DIR__) . '.lock', 'c');
if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) exit("Traitement déjà en cours.\n");

$sortie = [date('c')];
$bilan = traiter_boite();
$sortie[] = 'Messages : ' . ($bilan ? implode(' | ', $bilan) : 'aucun');
$purge = purger();
if ($purge) journaliser('purge', 'éléments périmés retirés', json_encode($purge, JSON_UNESCAPED_UNICODE));
$sortie[] = 'Purge : ' . ($purge ? json_encode($purge, JSON_UNESCAPED_UNICODE) : 'rien');

// Compte rendu quotidien
$dernier = (string)param('dernier_rapport', '');
if ((int)date('G') >= (int)param('heure_rapport', 7) && $dernier !== aujourdhui()) {
    $depuis = $dernier ? $dernier . ' ' . sprintf('%02d', (int)param('heure_rapport', 7)) . ':00:00' : date('Y-m-d H:i:s', strtotime('-1 day'));
    $j = q('SELECT * FROM ' . t('journal') . " WHERE le >= ? AND source <> 'purge' ORDER BY le", [$depuis])->fetchAll();
    $qa = (int)q('SELECT COUNT(*) FROM ' . t('questions') . " WHERE statut = 'recue'")->fetchColumn();
    $da = (int)q('SELECT COUNT(*) FROM ' . t('demandes') . ' WHERE traitee = 0')->fetchColumn();
    if ($j || $qa || $da) {
        $txt = "Compte rendu du site de la paroisse, " . date_longue(aujourdhui(), true, true) . "\n\n";
        $txt .= $j ? "Messages traités :\n" . implode("\n", array_map(fn($x) => '- ' . substr($x['le'], 0, 16) . ' ' . $x['expediteur'] . ' « ' . $x['objet'] . ' » : ' . $x['statut'] . "\n  " . str_replace("\n", "\n  ", (string)$x['detail']), $j)) . "\n\n" : "Aucun message reçu.\n\n";
        $txt .= "En attente : $qa question(s) anonyme(s), $da demande(s) de contact.\n" . url('admin.php') . "\n";
        foreach (q('SELECT email FROM ' . t('utilisateurs') . " WHERE actif = 1 AND role = 'admin'")->fetchAll() as $a) envoyer($a['email'], 'Site de la paroisse : compte rendu du ' . date_longue(aujourdhui(), false), $txt);
    }
    definir_param('dernier_rapport', aujourdhui());
    $sortie[] = 'Compte rendu : envoyé';
}
q('DELETE FROM ' . t('journal') . ' WHERE le < ?', [date('Y-m-d', strtotime('-400 days'))]);
echo implode("\n", $sortie) . "\n";
