<?php
require_once '../config/database.php';

unset($_SESSION['admin_id']);
unset($_SESSION['admin_name']);
unset($_SESSION['admin_email']);

setFlashMessage('success', 'Anda telah logout.');
redirect('login.php');
