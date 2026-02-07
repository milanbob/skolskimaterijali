<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo "Nema pristupa";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int)($_POST['edit_user_id'] ?? 0);
    $username = trim($_POST['edit_username'] ?? '');
    $password = trim($_POST['edit_password'] ?? '');
    $role = $_POST['edit_role'] ?? 'student';
    $subjects = $_POST['edit_user_subjects'] ?? [];

    if ($user_id <= 0 || empty($username) || !in_array($role, ['admin','student'])) {
        echo "Neispravni podaci";
        exit;
    }

    // Provjeri da li korisnik postoji
    $res = $conn->query("SELECT * FROM users WHERE id=$user_id");
    if ($res->num_rows === 0) {
        echo "Korisnik ne postoji";
        exit;
    }

    // Update username i role
    $stmt = $conn->prepare("UPDATE users SET username=?, role=? WHERE id=?");
    $stmt->bind_param("ssi", $username, $role, $user_id);
    $stmt->execute();

    // Update password ako je unesena
    if (!empty($password)) {
        $hash_pass = password_hash($password, PASSWORD_DEFAULT);
        $stmt2 = $conn->prepare("UPDATE users SET password=? WHERE id=?");
        $stmt2->bind_param("si", $hash_pass, $user_id);
        $stmt2->execute();
    }

    // Ako je student, update predmete
    $conn->query("DELETE FROM user_subjects WHERE user_id=$user_id");
    if ($role === 'student' && !empty($subjects)) {
        $stmt3 = $conn->prepare("INSERT INTO user_subjects(user_id,subject_id) VALUES(?,?)");
        foreach ($subjects as $sub_id) {
            $sub_id = (int)$sub_id;
            $stmt3->bind_param("ii", $user_id, $sub_id);
            $stmt3->execute();
        }
    }

    echo "success";
    exit;
}
echo "Neispravan zahtjev";
?>
