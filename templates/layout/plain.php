<!doctype html>
<html lang="<?= e(\Orba\Core\I18n::locale()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ORBA</title><link rel="stylesheet" href="<?= e(asset('app.css')) ?>"></head>
<body class="plain"><main class="narrow"><div class="brand"><strong>ORBA</strong><span><?= e(t('app.tagline')) ?></span></div>
<?= lang_switcher() ?><?= draft_notice() ?>
<?= $content ?>
<p class="foot"><?= e(t('app.footer')) ?></p></main></body></html>
