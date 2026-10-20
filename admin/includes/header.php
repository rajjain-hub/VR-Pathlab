<?php
$pageTitle=$pageTitle??'Dashboard';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=esc($pageTitle)?> | VR Pathlabs Admin</title><link rel="stylesheet" href="<?=esc(admin_url('../css/admin.css'))?>"></head><body><div class="shell"><?php require __DIR__.'/sidebar.php'; ?><main class="main"><header class="top"><div><small>VR PATHLABS / ADMINISTRATION</small><h1><?=esc($pageTitle)?></h1></div><span><?=esc($admin['full_name']??'Admin')?></span></header><?php show_flash(); ?>
