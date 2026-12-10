<?php
return [
    'import.title' => 'Import data from PROCURA',
    'import.intro' => 'Upload the dump (.sql) to storage/import with cPanel File Manager. The import only runs into an empty ORBA database, in one transaction, and rolls back on any mismatch.',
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
