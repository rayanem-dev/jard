<?php
/* Génère web/naim-kb.json depuis l'aide. À relancer à chaque changement de version : php tools/naim-kb.php */
$v = json_decode(file_get_contents(__DIR__ . '/../web/version.json'), true)['version'];
$p = [];
foreach (require __DIR__ . '/../web/app/aide_source.php' as $id => $x) {
    foreach (['fr' => 1, 'en' => 2, 'ar' => 3] as $l => $i) {
        $p[] = ['id' => $id, 'langue' => $l, 'titre' => $x[$i][0], 'texte' => $x[$i][1], 'url' => "?p=aide&lang=$l#$id", 'audience' => $x[0]];
    }
}
file_put_contents(__DIR__ . '/../web/naim-kb.json', json_encode(['schema' => 1, 'appli' => 'jard', 'version' => $v, 'passages' => $p], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
echo count($p), " passages, version $v\n";
