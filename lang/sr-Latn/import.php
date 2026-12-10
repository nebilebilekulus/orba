<?php
return [
    'import.title' => 'Uvoz podataka iz PROCURE',
    'import.intro' => 'Otpremite dump (.sql) u storage/import preko cPanel File Manager-a. Uvoz radi samo u praznu ORBA bazu, u jednoj transakciji, i poništava se pri svakom neslaganju.',
    'import.no_files' => 'Nema .sql fajlova u storage/import.',
    'import.file' => 'Dump fajl',
    'import.dry_run' => 'Probni pregled (ništa se ne upisuje)',
    'import.table' => 'Tabela',
    'import.source' => 'U dump-u',
    'import.target' => 'Trenutno u ORBA',
    'import.missing' => 'NEMA TABELE',
    'import.warning' => 'Ovo upisuje podatke u ORBA bazu. PROCURA baza se ne dira.',
    'import.backup_confirm' => 'Imam rezervnu kopiju PROCURA baze.',
    'import.type_word' => 'Za potvrdu ukucajte UVOZ',
    'import.run' => 'Uvezi',
    'import.confirm_required' => 'Potvrdite rezervnu kopiju i ukucajte UVOZ.',
    'import.done' => 'Uvoz završen, tabela: {n}. Brojevi se poklapaju.',
];
