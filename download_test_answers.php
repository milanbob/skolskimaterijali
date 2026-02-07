<?php
session_start();
require 'config.php';

// Provjera da li je admin prijavljen
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Nemate dozvolu']);
    exit;
}

if (!isset($_GET['test_name'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Nedostaje naziv testa']);
    exit;
}

$test_name = trim($_GET['test_name']);
$test_folder = "uploads/tests/" . preg_replace('/[^a-zA-Z0-9_-]/', '_', $test_name);

if (!is_dir($test_folder)) {
    http_response_code(404);
    echo json_encode(['error' => 'Folder testa ne postoji']);
    exit;
}

// Provjera da li postoje JSON fajlovi
$json_files = glob($test_folder . "/*.json");
if (empty($json_files)) {
    http_response_code(404);
    echo json_encode(['error' => 'Nema odgovora za ovaj test']);
    exit;
}

// Kreiraj ZIP arhivu
$zip_filename = tempnam(sys_get_temp_dir(), 'test_answers_') . '.zip';
$zip = new ZipArchive();

if ($zip->open($zip_filename, ZipArchive::CREATE) !== TRUE) {
    http_response_code(500);
    echo json_encode(['error' => 'Greška pri kreiranju ZIP arhive']);
    exit;
}

// Dodaj fajlove u ZIP
foreach ($json_files as $file) {
    $zip->addFile($file, basename($file));
}

$zip->close();

// Pošalji ZIP fajl
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $test_name . '_odgovori.zip"');
header('Content-Length: ' . filesize($zip_filename));
readfile($zip_filename);

// Obriši privremeni fajl
unlink($zip_filename);
exit;
?></content>
<parameter name="filePath">c:\Users\Milan\Downloads\FinalnaVerzijaSkolskiMaterijali\download_test_answers.php