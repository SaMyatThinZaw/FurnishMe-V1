<?php require_once __DIR__ . '/favicon.php'; ?>

<!-- remix icon cdn link  -->
<link href="https://cdn.jsdelivr.net/npm/remixicon@3.0.0/fonts/remixicon.css" rel="stylesheet">

<!-- locally hosted Bootstrap Icons -->
<link rel="stylesheet" href="<?= htmlspecialchars(app_url('vendor/bootstrap-icons/bootstrap-icons.min.css'), ENT_QUOTES, 'UTF-8') ?>">

<!-- custom css file link  -->
<link rel="stylesheet" href="<?= htmlspecialchars(shared_stylesheet_url(), ENT_QUOTES, 'UTF-8') ?>">

<link rel="stylesheet" href="<?= htmlspecialchars(app_url('css/image-fallback.css'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/../public/css/image-fallback.css') ?>">
<script src="<?= htmlspecialchars(app_url('js/image-fallback.js'), ENT_QUOTES, 'UTF-8') ?>?v=<?= (int) filemtime(__DIR__ . '/../public/js/image-fallback.js') ?>"></script>
