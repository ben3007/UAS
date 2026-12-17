<?php
/**
 * File logout.php
 * Mengakhiri session pengguna
 */
session_start();
session_unset();
session_destroy();

header("Location: index.php");
exit;
?>