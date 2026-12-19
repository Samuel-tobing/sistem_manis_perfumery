<?php
require __DIR__ . '/includes/bootstrap.php';
logout_user();
header('Location: ' . url('login.php?msg=logout'));
exit;
