<?php // Portal stylesheets, stamped with their change time so browsers load edited files instead of old cached copies.
foreach (['css/portal.css', 'css/portal-layout.css', '../shared/css/profile.css', '../shared/css/card.css', '../shared/css/motion.css',
          '../shared/css/departures.css', 'css/departures.css'] as $style): ?>
    <link rel="stylesheet" href="<?= $style ?>?v=<?= filemtime(dirname(__DIR__) . "/$style") ?>">
<?php endforeach; ?>
