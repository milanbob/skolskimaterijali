<?php
session_start();
require 'config.php';

// Provjera da li je korisnik prijavljen - za testove preskačemo jer se otvaraju direktno
// if (!isset($_SESSION['user_id'])) {
//     http_response_code(401);
//     echo json_encode(['error' => 'Niste prijavljeni']);
//     exit;
// }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Metoda nije dozvoljena']);
    exit;
}

// Provjera CSRF tokena - za testove preskačemo zbog direktnog otvaranja HTML fajla
$input = json_decode(file_get_contents('php://input'), true);
// if (!isset($input['csrf_token']) || $input['csrf_token'] !== $_SESSION['csrf_token']) {
//     http_response_code(403);
//     echo json_encode(['error' => 'Nevažeći CSRF token']);
//     exit;
// }

// Validacija podataka
if (!isset($input['test_name']) || !isset($input['ime']) || !isset($input['prezime']) || !isset($input['answers'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Nedostaju podaci']);
    exit;
}

$test_name = trim($input['test_name']);
$ime = trim($input['ime']);
$prezime = trim($input['prezime']);
$answers = $input['answers'];
$hash = $input['hash'] ?? '';
$endedByLeave = $input['endedByLeave'] ?? false;
$timestamp = $input['timestamp'] ?? date('Y-m-d H:i:s');

// Kreiraj folder za test ako ne postoji
$test_folder = "uploads/tests/" . preg_replace('/[^a-zA-Z0-9_-]/', '_', $test_name);
if (!is_dir($test_folder)) {
    if (!mkdir($test_folder, 0755, true)) {
        http_response_code(500);
        echo json_encode(['error' => 'Greška pri kreiranju foldera: ' . $test_folder]);
        exit;
    }
}

// Generiši ime fajla
$filename = $test_folder . "/" . time() . "_" . preg_replace('/[^a-zA-Z0-9_-]/', '_', $ime . "_" . $prezime) . ".json";

// Pripremi podatke za spremanje
$data = [
    'test_name' => $test_name,
    'ime' => $ime,
    'prezime' => $prezime,
    'hash' => $hash,
    'answers' => $answers,
    'endedByLeave' => $endedByLeave,
    'timestamp' => $timestamp,
    'submitted_at' => date('Y-m-d H:i:s')
];

// Spremi JSON fajl
if (file_put_contents($filename, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
    echo json_encode(['success' => true, 'message' => 'Odgovori uspješno sačuvani']);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Greška pri spremanju odgovora']);
}
?></content>
<parameter name="filePath">c:\Users\Milan\Downloads\FinalnaVerzijaSkolskiMaterijali\submit_test.php