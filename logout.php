<?php
require_once __DIR__ . '/auth.php';
logout();
header('Location: ' . BASE_URL . '/');
exit;
