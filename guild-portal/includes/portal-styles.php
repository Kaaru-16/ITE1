<?php $portalCss = dirname(__DIR__) . '/css/'; ?>
<link rel="stylesheet" href="css/portal.css?v=<?= filemtime($portalCss . 'portal.css') ?>">
<link rel="stylesheet" href="css/portal-layout.css?v=<?= filemtime($portalCss . 'portal-layout.css') ?>">
<link rel="stylesheet" href="../shared/css/profile.css?v=<?= filemtime(dirname(__DIR__, 2) . '/shared/css/profile.css') ?>">
<link rel="stylesheet" href="../shared/css/card.css?v=<?= filemtime(dirname(__DIR__, 2) . '/shared/css/card.css') ?>">
<link rel="stylesheet" href="../shared/css/motion.css?v=<?= filemtime(dirname(__DIR__, 2) . '/shared/css/motion.css') ?>">
