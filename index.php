<?php
require_once 'includes/auth.php';
redirect(is_logged_in() ? 'dashboard.php' : 'login.php');
