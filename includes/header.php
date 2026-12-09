<?php // Header bersama (dipegang Lead) ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($page_title ?? 'Gudang Locator') ?> - Gudang Locator</title>
  <link rel="stylesheet" href="../assets/css/main.css">
  <?php if (!empty($page_css)): ?>
  <link rel="stylesheet" href="../assets/css/<?= e($page_css) ?>.css">
  <?php endif; ?>
</head>
<body class="app">
