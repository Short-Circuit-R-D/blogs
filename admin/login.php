<?php
/** Sign-in happens on the public site; the dashboard opens for accounts with admin.access. */
require_once __DIR__ . '/../includes/auth.php';

if (currentAdmin()) {
    redirect('dashboard.php');
}
header('Location: ' . appRootBase() . '/login');
exit;
