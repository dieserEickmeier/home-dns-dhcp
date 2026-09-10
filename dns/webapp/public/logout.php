<?php
require_once __DIR__ . '/../src/lib/Auth.php';
Auth::logout();
header('Location: /login.php');
