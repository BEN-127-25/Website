<?php
session_start();
echo "<pre>";
echo "SESSION CONTENTS:\n";
print_r($_SESSION);
echo "\n\n";
echo "USER ID from session: " . ($_SESSION["user"]["id"] ?? "NOT SET") . "\n";
echo "USERNAME from session: " . ($_SESSION["user"]["username"] ?? "NOT SET") . "\n";
echo "</pre>";
?>