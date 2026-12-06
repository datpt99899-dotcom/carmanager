<?php
require_once __DIR__ . '/../config/helpers.php';
secure_session_start();
$title = $title ?? 'Thủ Đô Car Manager';
?>
<!doctype html>
<html lang="vi" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e($title) ?> · Thủ Đô Car</title>
  <script>try{var t=localStorage.getItem('tdc-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-bs-theme',t);if(localStorage.getItem('tdc-sb-mini')==='1')document.documentElement.classList.add('sb-mini');}catch(e){}</script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= url('assets/style.css') ?>?v=9" rel="stylesheet">
</head>
<body class="app-body">
<div class="app-shell">
<?php include __DIR__ . '/nav.php'; ?>
<div class="app-main">
<?php include __DIR__ . '/topbar.php'; ?>
<main class="app-content">
