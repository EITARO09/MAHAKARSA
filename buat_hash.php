<?php
// Ganti 'password123' dengan password yang Anda inginkan
$password_asli = 'admin123'; 

$hash = password_hash($password_asli, PASSWORD_DEFAULT);

echo "Password Asli: " . $password_asli . "<br>";
echo "Hasil Hash (Copy teks di bawah ini):<br>";
echo "<textarea rows='3' cols='70' readonly>" . $hash . "</textarea>";
?>