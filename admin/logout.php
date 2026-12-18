<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_post()) {
    redirect('admin/');
}
verify_csrf();
logout_admin();
flash('success', 'You are signed out.');
redirect('admin/login.php');
