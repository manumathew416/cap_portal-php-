<?php
require_once __DIR__ . '/../includes/auth_check.php';

logout_user();
session_start();
set_flash('info', 'You have been signed out securely.');
redirect('index.php');
