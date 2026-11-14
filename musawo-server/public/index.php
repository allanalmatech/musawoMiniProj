<?php
/**
 * Musawo - web root. Sends visitors to the dashboard (or its login page).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
redirect(current_user() !== null ? '/dashboard/index.php' : '/dashboard/login.php');
