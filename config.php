<?php
$host = "sql309.infinityfree.com";   // MySQL Host Name
$user = "if0_39924349";             // MySQL Username
$pass = "cbfsb1KiF12";                 // MySQL Password
$db   = "if0_39924349_skolskimaterijali";  // MySQL Database Name (provjeri tačan naziv u cPanel-u)

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("❌ Greška pri povezivanju sa bazom: " . $conn->connect_error);
}

// Ako je sve ok, neće se prikazati ništa, ali možeš dodati test poruku:
// echo "✅ Konekcija uspješna!";
?>
