<?php
return [
    'import.title' => 'Import data from PROCURA',
    'import.intro' => 'Upload a fresh dump (.sql) to storage/import with cPanel File Manager. Only the whole chain of active needs is taken from it (needs, orders, receipts, status history). Products, suppliers, links and people stay as they are in ORBA. A rehearsal that writes nothing runs first.',
    'import.no_files' => 'No .sql files in storage/import.',
    'import.file' => 'Dump file',
    'import.dry_run' => 'Preview (writes nothing)',
    'import.table' => 'Table',
    'import.source' => 'In dump',
    'import.target' => 'Currently in ORBA',
    'import.missing' => 'TABLE MISSING',
    'import.warning' => 'This writes data into the ORBA database. The PROCURA database is not touched.',
    'import.backup_confirm' => 'I have a backup of the PROCURA database.',
    'import.type_word' => 'Type UVOZ to confirm',
    'import.run' => 'Import',
    'import.confirm_required' => 'Confirm the backup and type UVOZ.',
    'import.done' => 'Import finished, tables: {n}. Counts match.',
];
