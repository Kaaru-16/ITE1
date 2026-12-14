<?php // Portal stylesheets.
foreach (['css/portal.css', 'css/portal-layout.css', '../shared/css/profile.css', '../shared/css/card.css', '../shared/css/motion.css',
          '../shared/css/departures.css', 'css/departures.css'] as $style): ?>
    <link rel="stylesheet" href="<?= $style ?>">
<?php endforeach; ?>
