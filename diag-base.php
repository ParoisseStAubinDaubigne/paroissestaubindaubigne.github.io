<?php
// Diagnostic temporaire : résolution et accessibilité du serveur MySQL (aucun mot de passe utilisé).
header('Content-Type: text/plain; charset=utf-8');
foreach (['paroisb111.mysql.db', 'mysql008.eu004', 'mysql008.eu004.hosting.ovh.net', 'mysql008.eu004.ovh.net'] as $h) {
    $ip = gethostbyname($h);
    $f = $ip !== $h ? @fsockopen($ip, 3306, $no, $err, 4) : false;
    echo str_pad($h, 34), ' ', $ip !== $h ? $ip : 'non résolu', ' ', $f ? 'port 3306 ouvert' : 'port fermé', "\n";
    if ($f) fclose($f);
}
