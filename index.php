<?php
session_start();
require 'config.php';

// Postavi timezone na Belgrade
date_default_timezone_set('Europe/Belgrade');

// Osiguraj da uploads folder postoji
$uploadsDir = __DIR__ . '/uploads/radovi/';
if (!is_dir($uploadsDir)) {
  mkdir($uploadsDir, 0777, true);
}

// Osiguraj da student_works tabela postoji
$col_check = $conn->query("SHOW TABLES LIKE 'student_works'");
if ($col_check->num_rows == 0) {
  $create_result = $conn->query("CREATE TABLE IF NOT EXISTS student_works (
    id INT PRIMARY KEY AUTO_INCREMENT, 
    subject_id INT, 
    user_id INT, 
    filename VARCHAR(255), 
    filepath VARCHAR(255), 
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  )");
  if (!$create_result) {
    error_log("Greška pri kreiranju tabele student_works: " . $conn->error);
  }
}

// CSRF zaštita
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Provjera uloga
$is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
$is_student = isset($_SESSION['role']) && $_SESSION['role'] === 'student';

// Odabrani predmet
$selected_subject = isset($_GET['subject']) ? (int)$_GET['subject'] : 0;

// Upload rada učenika
// DEBUG: Loguj sve POST zahteve
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  error_log("=== POST zahtev ===");
  error_log("upload_student_work=" . (isset($_POST['upload_student_work']) ? 'yes' : 'no'));
  error_log("subject=$selected_subject");
  error_log("is_student=$is_student");
  error_log("role=" . $_SESSION['role']);
  error_log("FILES: " . (isset($_FILES['student_work_file']) ? 'yes' : 'no'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_student_work']) && $selected_subject > 0 && $is_student) {
  error_log("ULAZIM U UPLOAD HENDLER");
  // Provjera CSRF tokena
  if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    die("CSRF token nije validan!");
  }
  if (isset($_FILES['student_work_file']) && $_FILES['student_work_file']['error'] === 0) {
    $file_type = $_FILES['student_work_file']['type'];
    $file_extension = strtolower(pathinfo($_FILES['student_work_file']['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf','doc','docx','ppt','pptx','zip','rar','jpg','jpeg','png','txt','csv','xlsx','xls'];
    if (!in_array($file_extension, $allowed)) {
      $_SESSION['error_message'] = "Nedozvoljen tip fajla!";
      header("Location: index.php?subject=" . $selected_subject);
      exit;
    }
    if ($_FILES['student_work_file']['size'] > 10 * 1024 * 1024) {
      $_SESSION['error_message'] = "Fajl je prevelik (max 10MB)!";
      header("Location: index.php?subject=" . $selected_subject);
      exit;
    }
    // Kreiraj folder uploads/radovi/NazivPredmeta/
    $stmt = $conn->prepare("SELECT name FROM subjects WHERE id=?");
    $stmt->bind_param("i", $selected_subject);
    $stmt->execute();
    $res = $stmt->get_result();
    $subject_name = $selected_subject;
    if ($res->num_rows > 0) {
      $subject_name = preg_replace('/[^A-Za-z0-9_\-]/', '_', $res->fetch_assoc()['name']);
    }
    $workDir = __DIR__ . "/uploads/radovi/" . $subject_name . "/";
    if (!is_dir($workDir)) mkdir($workDir, 0777, true);
    $user = preg_replace('/[^A-Za-z0-9_\-]/', '_', $_SESSION['username']);
    $filename = time() . "_" . $user . "_" . basename($_FILES['student_work_file']['name']);
    $targetPath = $workDir . $filename;
    if (move_uploaded_file($_FILES['student_work_file']['tmp_name'], $targetPath)) {
      // Upis u bazu (tabela student_works)
      $col_check = $conn->query("SHOW TABLES LIKE 'student_works'");
      if ($col_check->num_rows == 0) {
        $conn->query("CREATE TABLE student_works (id INT PRIMARY KEY AUTO_INCREMENT, subject_id INT, user_id INT, filename VARCHAR(255), filepath VARCHAR(255), uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
      }
      $filepath = "uploads/radovi/" . $subject_name . "/" . $filename;
      
      // Konvertuj user_id u integer za sigurnost
      $user_id = (int)$_SESSION['user_id'];
      
      // Debug info
      error_log("DEBUG UPLOAD: subject_id=$selected_subject (type=" . gettype($selected_subject) . "), user_id=$user_id (type=" . gettype($user_id) . "), filename=$filename, filepath=$filepath");
      
      $stmt = $conn->prepare("INSERT INTO student_works(subject_id,user_id,filename,filepath) VALUES(?,?,?,?)");
      if (!$stmt) {
        echo "Greška pri pripremi SQL: " . $conn->error;
        exit;
      }
      $stmt->bind_param("iiss", $selected_subject, $user_id, $filename, $filepath);
      if ($stmt->execute()) {
        echo "success";
      } else {
        echo "Greška pri spremanju u bazu: " . $stmt->error;
      }
    } else {
      echo "Greška pri uploadu rada!";
    }
  } else {
    if (isset($_FILES['student_work_file'])) {
      echo "Greška pri uploadu: " . $_FILES['student_work_file']['error'];
    } else {
      echo "Nema fajla!";
    }
  }
  exit;
}
// Učitavanje radova učenika za predmet (admin)
// Učitavanje radova učenika za admin prikaz
$student_works = null;
if ($is_admin && $selected_subject > 0) {
  $col_check = $conn->query("SHOW TABLES LIKE 'student_works'");
  if ($col_check->num_rows > 0) {
    $stmt = $conn->prepare("SELECT sw.*, u.username FROM student_works sw LEFT JOIN users u ON sw.user_id=u.id WHERE sw.subject_id=? ORDER BY sw.uploaded_at DESC");
    if ($stmt) {
      $stmt->bind_param("i", $selected_subject);
      $stmt->execute();
      $student_works = $stmt->get_result();
    } else {
      error_log("Greška u pripremi SQL: " . $conn->error);
    }
  }
}
?>
<?php

// Dodavanje predmeta
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_subject']) && $is_admin) {
    // Provjera CSRF tokena
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token nije validan!");
    }
    
    $name = trim($_POST['new_subject']);
    if (!empty($name)) {
        $stmt = $conn->prepare("INSERT INTO subjects (name) VALUES (?)");
        $stmt->bind_param("s", $name);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Predmet uspješno dodat!";
        } else {
            $_SESSION['error_message'] = "Greška pri dodavanju predmeta!";
        }
    } else {
        $_SESSION['error_message'] = "Naziv predmeta ne može biti prazan!";
    }
    header("Location: index.php");
    exit;
}

// Brisanje predmeta
if (isset($_GET['delete_subject']) && $is_admin) {
    $id = (int)$_GET['delete_subject'];
    $stmt = $conn->prepare("DELETE FROM subjects WHERE id=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Predmet uspješno obrisan!";
    } else {
        $_SESSION['error_message'] = "Greška pri brisanju predmeta!";
    }
    header("Location: index.php");
    exit;
}

// Brisanje fajla
if (isset($_GET['delete_file']) && $is_admin) {
    $file_id = (int)$_GET['delete_file'];
    $stmt = $conn->prepare("SELECT * FROM files WHERE id=?");
    $stmt->bind_param("i", $file_id);
    $stmt->execute();
    $file_res = $stmt->get_result();
    if ($file_res->num_rows > 0) {
        $file = $file_res->fetch_assoc();
        if (file_exists($file['filepath'])) unlink($file['filepath']);
        $stmt = $conn->prepare("DELETE FROM files WHERE id=?");
        $stmt->bind_param("i", $file_id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Fajl uspješno obrisan!";
        } else {
            $_SESSION['error_message'] = "Greška pri brisanju fajla!";
        }
    } else {
        $_SESSION['error_message'] = "Fajl nije pronađen!";
    }
    header("Location: index.php?subject=" . $_GET['subject']);
    exit;
}

// Brisanje testa
if (isset($_GET['delete_test']) && $is_admin) {
    $test_id = (int)$_GET['delete_test'];
    $stmt = $conn->prepare("SELECT * FROM tests WHERE id=?");
    $stmt->bind_param("i", $test_id);
    $stmt->execute();
    $test_res = $stmt->get_result();
    if ($test_res->num_rows > 0) {
        $test = $test_res->fetch_assoc();
        if (file_exists($test['filepath'])) unlink($test['filepath']);
        $stmt = $conn->prepare("DELETE FROM tests WHERE id=?");
        $stmt->bind_param("i", $test_id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Test uspješno obrisan!";
        } else {
            $_SESSION['error_message'] = "Greška pri brisanju testa!";
        }
    } else {
        $_SESSION['error_message'] = "Test nije pronađen!";
    }
    header("Location: index.php?subject=" . $_GET['subject']);
    exit;
}

// Toggle sakrij/prikaži testove
// Sakrij/prikaži testove po predmetu (admin)
if (isset($_GET['toggle_tests']) && $is_admin && isset($_GET['subject'])) {
  $subject_id = (int)$_GET['subject'];
  // Provjeri da li postoji kolona hide_tests u tabeli subjects
  $col_check = $conn->query("SHOW COLUMNS FROM subjects LIKE 'hide_tests'");
  if ($col_check->num_rows == 0) {
    // Dodaj kolonu hide_tests ako ne postoji
    $conn->query("ALTER TABLE subjects ADD COLUMN hide_tests TINYINT(1) DEFAULT 0");
  }
  // Dohvati trenutno stanje
  $stmt = $conn->prepare("SELECT hide_tests FROM subjects WHERE id=?");
  $stmt->bind_param("i", $subject_id);
  $stmt->execute();
  $res = $stmt->get_result();
  if ($res->num_rows > 0) {
    $row = $res->fetch_assoc();
    $new_hide = $row['hide_tests'] ? 0 : 1;
    $stmt2 = $conn->prepare("UPDATE subjects SET hide_tests=? WHERE id=?");
    $stmt2->bind_param("ii", $new_hide, $subject_id);
    $stmt2->execute();
    if ($new_hide) {
      $_SESSION['success_message'] = "Testovi su sada sakriveni za učenike!";
    } else {
      $_SESSION['success_message'] = "Testovi su sada vidljivi za učenike!";
    }
  }
  header("Location: index.php?subject=" . $subject_id);
  exit;
}

// Upload fajla
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_file']) && $selected_subject > 0 && $is_admin) {
    // Provjera CSRF tokena
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token nije validan!");
    }
    
    if (isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
        // Validacija tipa fajla
        $allowed_types = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 
                         'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                         'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                         'text/plain', 'image/jpeg', 'image/png', 'image/gif', 'application/zip', 'application/x-rar-compressed'];
        $file_type = $_FILES['file']['type'];
        
        // Provjera ekstenzije
        $file_extension = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'zip', 'rar'];
        
        if (!in_array($file_type, $allowed_types) && !in_array($file_extension, $allowed_extensions)) {
            $_SESSION['error_message'] = "Nedozvoljen tip fajla! Dozvoljeni tipovi: PDF, Word, Excel, PowerPoint, tekst, slike, ZIP, RAR.";
            header("Location: index.php?subject=" . $selected_subject);
            exit;
        }
        
        // Ograničenje veličine (10MB)
        if ($_FILES['file']['size'] > 10 * 1024 * 1024) {
            $_SESSION['error_message'] = "Fajl je prevelik! Maksimalna veličina je 10MB.";
            header("Location: index.php?subject=" . $selected_subject);
            exit;
        }
        
        $uploadDir = "uploads/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = basename($_FILES['file']['name']);
        $targetPath = $uploadDir . time() . "_" . $filename;

        if (move_uploaded_file($_FILES['file']['tmp_name'], $targetPath)) {
            $stmt = $conn->prepare("INSERT INTO files(subject_id,filename,filepath) VALUES(?,?,?)");
            $stmt->bind_param("iss", $selected_subject, $filename, $targetPath);
            $stmt->execute();
            $_SESSION['success_message'] = "Fajl uspješno uploadovan!";
        } else {
            $_SESSION['error_message'] = "Greška pri uploadu fajla!";
        }
    } else {
        $_SESSION['error_message'] = "Molimo odaberite fajl za upload!";
    }
    header("Location: index.php?subject=" . $selected_subject);
    exit;
}

// Upload testa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_test']) && $selected_subject > 0 && $is_admin) {
    // Provjera CSRF tokena
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token nije validan!");
    }
    
    if (isset($_FILES['test_file']) && $_FILES['test_file']['error'] === 0) {
        // Validacija tipa fajla
        $allowed_types = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 
                         'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                         'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                         'text/plain', 'image/jpeg', 'image/png', 'image/gif', 'application/zip', 'application/x-rar-compressed', 'text/html'];
        $file_type = $_FILES['test_file']['type'];
        
        // Provjera ekstenzije
        $file_extension = strtolower(pathinfo($_FILES['test_file']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'zip', 'rar', 'html'];
        
        if (!in_array($file_type, $allowed_types) && !in_array($file_extension, $allowed_extensions)) {
            $_SESSION['error_message'] = "Nedozvoljen tip fajla! Dozvoljeni tipovi: PDF, Word, Excel, PowerPoint, tekst, slike, ZIP, RAR, HTML.";
            header("Location: index.php?subject=" . $selected_subject);
            exit;
        }
        
        // Ograničenje veličine (10MB)
        if ($_FILES['test_file']['size'] > 10 * 1024 * 1024) {
            $_SESSION['error_message'] = "Fajl je prevelik! Maksimalna veličina je 10MB.";
            header("Location: index.php?subject=" . $selected_subject);
            exit;
        }
        
        $uploadDir = "uploads/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = basename($_FILES['test_file']['name']);
        $targetPath = $uploadDir . time() . "_test_" . $filename;

        if (move_uploaded_file($_FILES['test_file']['tmp_name'], $targetPath)) {
            $stmt = $conn->prepare("INSERT INTO tests(subject_id,filename,filepath) VALUES(?,?,?)");
            $stmt->bind_param("iss", $selected_subject, $filename, $targetPath);
            $stmt->execute();
            $_SESSION['success_message'] = "Test uspješno uploadovan!";
        } else {
            $_SESSION['error_message'] = "Greška pri uploadu testa!";
        }
    } else {
        $_SESSION['error_message'] = "Molimo odaberite fajl za upload!";
    }
    header("Location: index.php?subject=" . $selected_subject);
    exit;
}

// Kreiranje korisnika
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_user']) && $is_admin) {
    // Provjera CSRF tokena
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token nije validan!");
    }
    
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $role = $_POST['role'];
    if (!empty($username) && !empty($password) && in_array($role, ['admin', 'student'])) {
        // Provjera da li korisničko ime već postoji
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $_SESSION['error_message'] = "Korisničko ime već postoji!";
        } else {
            $hash_pass = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users(username,password,role) VALUES(?,?,?)");
            $stmt->bind_param("sss", $username, $hash_pass, $role);
            if ($stmt->execute()) {
                $new_user_id = $stmt->insert_id;

                if ($role === 'student' && !empty($_POST['user_subjects'])) {
                    $stmt2 = $conn->prepare("INSERT INTO user_subjects(user_id,subject_id) VALUES(?,?)");
                    foreach ($_POST['user_subjects'] as $sub_id) {
                        $sub_id = (int)$sub_id;
                        $stmt2->bind_param("ii", $new_user_id, $sub_id);
                        $stmt2->execute();
                    }
                }

                $_SESSION['success_message'] = "Korisnik kreiran uspješno!";
            } else {
                $_SESSION['error_message'] = "Greška pri kreiranju korisnika: " . $conn->error;
            }
        }
    } else {
        $_SESSION['error_message'] = "Popuni sva polja ispravno!";
    }
}

// Brisanje korisnika
if (isset($_GET['delete_user']) && $is_admin) {
    $uid = (int)$_GET['delete_user'];
    try {
        // Prvo brišemo povezane zapise
        $stmt = $conn->prepare("DELETE FROM user_subjects WHERE user_id=?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        
        // Zatim brišemo korisnika
        $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        
        $_SESSION['success_message'] = "Korisnik uspješno obrisan!";
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Greška pri brisanju korisnika: " . $e->getMessage();
    }
    
    header("Location: index.php");
    exit;
}

// Izmjena korisnika
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_user_id']) && $is_admin) {
    // Provjera CSRF tokena
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token nije validan!");
    }
    
    $edit_id = (int)$_POST['edit_user_id'];
    $edit_username = trim($_POST['edit_username']);
    $edit_role = $_POST['edit_role'];
    
    try {
        if (!empty($edit_username) && in_array($edit_role, ['admin', 'student'])) {
            // Provjera da li korisničko ime već postoji kod drugog korisnika
            $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
            $stmt->bind_param("si", $edit_username, $edit_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $_SESSION['error_message'] = "Korisničko ime već postoji!";
            } else {
                // Ažuriranje korisničkih podataka
                if (!empty($_POST['edit_password'])) {
                    $edit_password = password_hash($_POST['edit_password'], PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET username=?, password=?, role=? WHERE id=?");
                    $stmt->bind_param("sssi", $edit_username, $edit_password, $edit_role, $edit_id);
                } else {
                    $stmt = $conn->prepare("UPDATE users SET username=?, role=? WHERE id=?");
                    $stmt->bind_param("ssi", $edit_username, $edit_role, $edit_id);
                }
                
                if ($stmt->execute()) {
                    // Brisanje postojećih predmeta za korisnika
                    $stmt = $conn->prepare("DELETE FROM user_subjects WHERE user_id=?");
                    $stmt->bind_param("i", $edit_id);
                    $stmt->execute();
                    
                    // Dodavanje novih predmeta za korisnika
                    if ($edit_role === 'student' && !empty($_POST['edit_user_subjects'])) {
                        $stmt = $conn->prepare("INSERT INTO user_subjects(user_id,subject_id) VALUES(?,?)");
                        foreach ($_POST['edit_user_subjects'] as $sub_id) {
                            $sub_id = (int)$sub_id;
                            $stmt->bind_param("ii", $edit_id, $sub_id);
                            $stmt->execute();
                        }
                    }
                    
                    $_SESSION['success_message'] = "Korisnik ažuriran uspješno!";
                } else {
                    $_SESSION['error_message'] = "Greška pri ažuriranju korisnika: " . $conn->error;
                }
            }
        } else {
            $_SESSION['error_message'] = "Popuni sva polja ispravno!";
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Došlo je do greške: " . $e->getMessage();
    }
}

// Učitavanje korisnika
$users = [];
if ($is_admin) {
    $stmt = $conn->prepare("SELECT * FROM users ORDER BY id DESC");
    $stmt->execute();
    $users = $stmt->get_result();
}

// Učitavanje predmeta
if ($is_admin) {
    $stmt = $conn->prepare("SELECT * FROM subjects ORDER BY name ASC");
    $stmt->execute();
    $subjects = $stmt->get_result();
} else {
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT s.* FROM subjects s
        JOIN user_subjects us ON s.id = us.subject_id
        WHERE us.user_id = ?
        ORDER BY s.name ASC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $subjects = $stmt->get_result();
}

// Učitavanje fajlova
$files = [];
if ($selected_subject > 0) {
    $stmt = $conn->prepare("SELECT * FROM files WHERE subject_id=? ORDER BY id ASC");
    $stmt->bind_param("i", $selected_subject);
    $stmt->execute();
    $files = $stmt->get_result();
}

// Učitavanje testova
$tests = [];
if ($selected_subject > 0) {
    $stmt = $conn->prepare("SELECT * FROM tests WHERE subject_id=? ORDER BY id ASC");
    $stmt->bind_param("i", $selected_subject);
    $stmt->execute();
    $tests = $stmt->get_result();
}
?>

<!DOCTYPE html>
<html lang="bs">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>📚 Školski materijali</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        screens: {
          'xs': '320px',
        }
      }
    }
  }
</script>
<style>
@layer utilities {
  .animate-fadeIn { animation: fadeIn 0.25s ease-out forwards; }
  @keyframes fadeIn { 0% { opacity:0; transform: scale(0.97); } 100% { opacity:1; transform: scale(1); } }
  .btn-hover { transition: all 0.2s ease; }
  .btn-hover:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.35); }
  .btn-gradient { background: linear-gradient(90deg,#7f00ff,#e100ff); }
  .btn-gradient:hover { background: linear-gradient(90deg,#a100ff,#ff4ce1); }
  .card-hover:hover { background-color: #2a2a2a; }
  .subject-item { cursor: pointer; transition: all 0.3s ease; border: 2px solid transparent; }
  .subject-item:not(.active):hover { 
    background-color: #1f2937;
    border: 2px solid #a855f7;
    box-shadow: 0 0 0 1px rgba(168, 85, 247, 0.5), inset 0 0 0 1px rgba(168, 85, 247, 0.2);
    transform: translateX(4px);
  }
  .subject-item.active { 
    background-color: #2d1b3d;
    border: 2px solid #c084fc;
    box-shadow: 0 0 0 1px rgba(192, 132, 252, 0.5), inset 0 0 0 1px rgba(192, 132, 252, 0.3);
  }
  .delete-btn { transition: all 0.2s ease; cursor: pointer; }
  .delete-btn:hover {
    filter: drop-shadow(0 0 8px rgba(239, 68, 68, 0.6));
    text-shadow: 0 0 8px rgba(239, 68, 68, 0.8);
  }
  .gradient-bg { background: linear-gradient(-45deg,#1a1a2e,#162447,#1f4068,#e43f5a); background-size: 400% 400%; animation: gradientBG 15s ease infinite; }
  @keyframes gradientBG { 0% {background-position:0% 50%;} 50% {background-position:100% 50%;} 100% {background-position:0% 50%;} }
  
  /* Responzivni stilovi za mobilne uređaje */
  @media (max-width: 640px) {
    .mobile-full-width {
      width: 100% !important;
      max-width: 100% !important;
      margin-left: 0 !important;
      margin-right: 0 !important;
      padding-left: 0.5rem !important;
      padding-right: 0.5rem !important;
    }
    .mobile-text-base {
      font-size: 1rem !important;
    }
    .mobile-text-lg {
      font-size: 1.125rem !important;
    }
    .mobile-text-xl {
      font-size: 1.25rem !important;
    }
    .mobile-py-2 {
      padding-top: 0.5rem !important;
      padding-bottom: 0.5rem !important;
    }
    .mobile-px-2 {
      padding-left: 0.5rem !important;
      padding-right: 0.5rem !important;
    }
    .mobile-my-2 {
      margin-top: 0.5rem !important;
      margin-bottom: 0.5rem !important;
    }
    .mobile-flex-col {
      flex-direction: column !important;
    }
    .mobile-w-full {
      width: 100% !important;
    }
    .mobile-text-center {
      text-align: center !important;
    }
  }
}
</style>
</head>
<body class="bg-gray-900 min-h-screen flex justify-center py-10 text-gray-100">

<!-- Poruke o uspjehu/greškama -->
<?php if(isset($_SESSION['success_message'])): ?>
<div id="successMsg" class="fixed top-4 right-4 bg-green-600 text-white px-4 py-2 rounded shadow-lg z-50 animate-fadeIn">
  <?= $_SESSION['success_message'] ?>
  <?php unset($_SESSION['success_message']); ?>
</div>
<?php endif; ?>

<?php if(isset($_SESSION['error_message'])): ?>
<div id="errorMsg" class="fixed top-4 right-4 bg-red-600 text-white px-4 py-2 rounded shadow-lg z-50 animate-fadeIn">
  <?= $_SESSION['error_message'] ?>
  <?php unset($_SESSION['error_message']); ?>
</div>
<?php endif; ?>

<script>
window.addEventListener('DOMContentLoaded', function() {
  setTimeout(function() {
    var s = document.getElementById('successMsg');
    if(s) s.style.display = 'none';
    var e = document.getElementById('errorMsg');
    if(e) e.style.display = 'none';
  }, 5000);
});
</script>

<div class="gradient-bg rounded-3xl shadow-2xl max-w-6xl w-full px-4 sm:px-10 py-6 sm:py-12 flex flex-col gap-4 sm:gap-8 mobile-full-width">

  <header class="flex flex-col sm:flex-row justify-between items-center gap-4">
    <h1 class="text-2xl sm:text-3xl font-bold text-white text-center sm:text-left">📚 Školski materijali</h1>
    <div class="flex flex-wrap justify-center sm:justify-end items-center gap-2 sm:gap-4 w-full sm:w-auto">
        <span class="w-full text-center sm:w-auto sm:text-left mb-2 sm:mb-0"><?= htmlspecialchars($_SESSION['username']) ?> (<?= $_SESSION['role']==='student'?'Učenik':'Admin' ?>)</span>
        <?php if($is_admin): ?>
        <button id="openUserModal" class="btn-gradient text-white px-3 py-1 sm:px-4 sm:py-2 rounded-xl btn-hover text-sm sm:text-base">Kreiraj korisnika</button>
        <button id="openManageUsers" class="btn-gradient text-white px-3 py-1 sm:px-4 sm:py-2 rounded-xl btn-hover text-sm sm:text-base">Upravljaj korisnicima</button>
        <?php endif; ?>
        <a href="logout.php" class="bg-red-600 hover:bg-red-500 text-white px-3 py-1 sm:px-4 sm:py-2 rounded-xl btn-hover text-sm sm:text-base">Logout</a>
    </div>
  </header>

  <main class="flex flex-col gap-4 sm:gap-6">

    <div class="bg-gray-800 bg-opacity-80 p-3 sm:p-6 rounded-2xl shadow-md">
      <h2 class="text-xl sm:text-2xl font-semibold mb-2 sm:mb-4 text-center sm:text-left">Predmeti</h2>
      <ul class="space-y-2">
      <?php while($row = $subjects->fetch_assoc()): ?>
        <li onclick="window.location.href='index.php?subject=<?= $row['id'] ?>'" class="subject-item flex justify-between items-center px-2 sm:px-4 py-2 sm:py-3 rounded-xl bg-gray-900 <?= ($row['id'] == $selected_subject) ? 'active' : '' ?>">
          <span class="<?= ($row['id'] == $selected_subject) ? 'text-purple-300 font-bold' : 'text-gray-200' ?> text-sm sm:text-base flex-1">
            <?= htmlspecialchars($row['name']) ?>
          </span>
          <?php if($is_admin): ?>
          <button onclick="event.stopPropagation(); showDeleteModal('subject', <?= $row['id'] ?>)" class="delete-btn ml-2">🗑</button>
          <?php endif; ?>
        </li>
      <?php endwhile; ?>
      </ul>

      <?php if($is_admin): ?>
      <form method="post" class="mt-4 flex flex-wrap gap-3">
        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
        <input type="text" name="new_subject" placeholder="Novi predmet" class="flex-1 p-3 rounded-xl border border-gray-600 bg-gray-900 text-gray-100 focus:outline-none focus:ring-2 focus:ring-purple-500">
        <button type="submit" class="btn-gradient text-white px-6 py-3 rounded-xl btn-hover border border-purple-500">+ Dodaj predmet</button>
      </form>
      <?php endif; ?>
    </div>

    <?php if($selected_subject > 0): ?>
    <div class="flex flex-col sm:flex-row justify-between items-center gap-2 sm:gap-0">
      <h2 class="text-xl sm:text-2xl font-bold text-white text-center sm:text-left">Materijali</h2>
      <div class="flex gap-3">
        <?php if($is_admin): ?>
        <button id="openUpload" class="btn-gradient text-white px-4 py-1 sm:px-5 sm:py-2 rounded-xl btn-hover text-sm sm:text-base border border-purple-500">+ Dodaj materijal</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="bg-gray-800 bg-opacity-80 p-3 sm:p-6 rounded-2xl shadow-md">
      <?php if(isset($_SESSION['error_message'])): ?>
        <div class="bg-red-600 text-white p-3 mb-4 rounded-lg">
          <?= $_SESSION['error_message'] ?>
          <?php unset($_SESSION['error_message']); ?>
        </div>
      <?php endif; ?>
      
      <?php if(isset($_SESSION['success_message'])): ?>
        <div class="bg-green-600 text-white p-3 mb-4 rounded-lg">
          <?= $_SESSION['success_message'] ?>
          <?php unset($_SESSION['success_message']); ?>
        </div>
      <?php endif; ?>
      
      <?php if($files->num_rows > 0): ?>
      <ul class="divide-y divide-gray-600">
        <?php while($file = $files->fetch_assoc()): ?>
        <li class="flex flex-col sm:flex-row justify-between items-center py-2 px-3 sm:py-3 sm:px-4 rounded-xl bg-gray-900 card-hover transition-all gap-2 sm:gap-0">
          <span class="text-sm sm:text-base text-center sm:text-left w-full sm:w-auto"><?= htmlspecialchars($file['filename']) ?></span>
          <div class="flex gap-2 sm:gap-3 w-full sm:w-auto justify-center sm:justify-end">
            <a href="<?= $file['filepath'] ?>" target="_blank" class="bg-blue-600 hover:bg-blue-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">📥 Preuzmi</a>
            <?php if($is_admin): ?>
            <button onclick="showDeleteModal('file', <?= $file['id'] ?>, <?= $selected_subject ?>)" class="bg-red-600 hover:bg-red-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">🗑 Obriši</button>
            <?php endif; ?>
          </div>
        </li>
        <?php endwhile; ?>
      </ul>
      <?php else: ?>
        <p class="text-gray-400">Nema još materijala za ovaj predmet.</p>
      <?php endif; ?>
    </div>

    <?php
    // Provjeri da li je za ovaj predmet sakriveno
    $hide_tests = false;
    if ($selected_subject > 0) {
      $col_check = $conn->query("SHOW COLUMNS FROM subjects LIKE 'hide_tests'");
      if ($col_check->num_rows > 0) {
        $stmt = $conn->prepare("SELECT hide_tests FROM subjects WHERE id=?");
        $stmt->bind_param("i", $selected_subject);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows > 0) {
          $row = $res->fetch_assoc();
          $hide_tests = (bool)$row['hide_tests'];
        }
      }
    }
    ?>

    <?php if($_SESSION['role']==='student' && $selected_subject > 0): ?>
    <div class="flex justify-end mt-4">
      <button id="openStudentWorkModal" class="btn-gradient text-white px-4 py-2 rounded-xl btn-hover text-sm sm:text-base border border-purple-500">➕ Predaj rad</button>
    </div>
    <?php endif; ?>

    <!-- Modal Upload Rada (za učenike) -->
    <div id="studentWorkModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
      <div id="studentWorkContent" class="bg-gray-800 p-4 sm:p-6 rounded-xl shadow-lg w-full max-w-md mx-4 sm:mx-0 transform scale-95 opacity-0 transition-all duration-300">
        <h2 class="text-lg sm:text-xl font-semibold mb-3 sm:mb-4 text-center sm:text-left">➕ Predaj rad</h2>
        <form id="studentWorkForm" method="post" enctype="multipart/form-data" class="flex flex-col gap-3 sm:gap-4">
          <input type="hidden" name="upload_student_work" value="1">
          <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
          <div id="studentWorkDropZone" class="border-2 border-dashed border-gray-600 rounded-lg p-4 sm:p-6 text-center text-gray-400 cursor-pointer hover:border-purple-500 hover:text-purple-300 transition">
            <div id="studentWorkPrompt">Povuci i spusti fajl ovdje ili klikni da odabereš</div>
            <div id="studentWorkFileDetails" class="hidden flex flex-col items-center">
              <div class="text-purple-400 font-medium text-base sm:text-lg mb-1 sm:mb-2" id="studentWorkFileName"></div>
              <div class="text-gray-400 text-xs sm:text-sm" id="studentWorkFileSize"></div>
            </div>
            <input type="file" name="student_work_file" id="studentWorkFileInput" class="hidden" required>
          </div>
          <div class="w-full bg-gray-700 rounded-full h-3 sm:h-4 overflow-hidden hidden" id="studentWorkProgressContainer">
            <div class="bg-purple-600 h-3 sm:h-4 w-0 transition-all flex items-center justify-center text-xs text-white" id="studentWorkProgressBar"></div>
          </div>
          <div id="studentWorkUploadSuccess" class="hidden bg-green-600/20 border border-green-500 text-green-400 p-2 sm:p-3 rounded-lg text-center">
            <div class="flex items-center justify-center gap-2">
              <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
              </svg>
              <span class="text-sm sm:text-base">Rad uspješno predat!</span>
            </div>
          </div>
          <div class="flex justify-center sm:justify-end gap-2">
            <button type="button" id="closeStudentWork" class="bg-gray-600 hover:bg-gray-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white text-sm sm:text-base">Zatvori</button>
            <button type="submit" class="bg-green-600 hover:bg-green-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white btn-hover text-sm sm:text-base">Predaj</button>
          </div>
        </form>
      </div>
    </div>

    <?php if ($is_admin || !$hide_tests): ?>
    <div class="flex flex-col sm:flex-row justify-between items-center gap-2 sm:gap-0 mt-6">
      <h2 class="text-xl sm:text-2xl font-bold text-white text-center sm:text-left">Testovi</h2>
      <div class="flex gap-3">
        <?php if($is_admin): ?>
        <button id="openTestUpload" class="btn-gradient text-white px-4 py-1 sm:px-5 sm:py-2 rounded-xl btn-hover text-sm sm:text-base border border-purple-500">+ Dodaj test</button>
        <a href="?subject=<?= $selected_subject ?>&toggle_tests=1" class="btn-gradient text-white px-4 py-1 sm:px-5 sm:py-2 rounded-xl btn-hover text-sm sm:text-base border border-purple-500 inline-flex items-center justify-center">
          <?= $hide_tests ? '👁 Prikaži testove' : '🙈 Sakrij testove' ?>
        </a>
        <?php endif; ?>
      </div>
    </div>

    <div class="bg-gray-800 bg-opacity-80 p-3 sm:p-6 rounded-2xl shadow-md">
      <?php if(isset($_SESSION['error_message'])): ?>
        <div class="bg-red-600 text-white p-3 mb-4 rounded-lg">
          <?= $_SESSION['error_message'] ?>
          <?php unset($_SESSION['error_message']); ?>
        </div>
      <?php endif; ?>
      
      <?php if(isset($_SESSION['success_message'])): ?>
        <div class="bg-green-600 text-white p-3 mb-4 rounded-lg">
          <?= $_SESSION['success_message'] ?>
          <?php unset($_SESSION['success_message']); ?>
        </div>
      <?php endif; ?>
      
      <?php if($tests->num_rows > 0): ?>
      <ul class="divide-y divide-gray-600">
        <?php while($test = $tests->fetch_assoc()): ?>
        <li class="flex flex-col sm:flex-row justify-between items-center py-2 px-3 sm:py-3 sm:px-4 rounded-xl bg-gray-900 card-hover transition-all gap-2 sm:gap-0">
          <?php 
          $extension = strtolower(pathinfo($test['filename'], PATHINFO_EXTENSION));
          $name_without_ext = pathinfo($test['filename'], PATHINFO_FILENAME);
          if ($extension === 'html'): ?>
            <a href="<?= $test['filepath'] ?>" target="_blank" class="text-blue-400 hover:text-blue-300 font-medium text-sm sm:text-base flex-1"><?= htmlspecialchars($name_without_ext) ?></a>
            <div class="flex gap-2">
              <?php if($is_admin): ?>
              <a href="download_test_answers.php?test_name=<?= urlencode($name_without_ext) ?>" class="bg-green-600 hover:bg-green-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">📦 Preuzmi odgovore</a>
              <button onclick="showDeleteModal('test', <?= $test['id'] ?>, <?= $selected_subject ?>)" class="bg-red-600 hover:bg-red-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">🗑 Obriši</button>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <span class="text-sm sm:text-base text-center sm:text-left w-full sm:w-auto"><?= htmlspecialchars($test['filename']) ?></span>
            <div class="flex gap-2 sm:gap-3 w-full sm:w-auto justify-center sm:justify-end">
              <a href="<?= $test['filepath'] ?>" target="_blank" class="bg-blue-600 hover:bg-blue-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">📥 Preuzmi</a>
              <?php if($is_admin): ?>
              <button onclick="showDeleteModal('test', <?= $test['id'] ?>, <?= $selected_subject ?>)" class="bg-red-600 hover:bg-red-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">🗑 Obriši</button>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </li>
        <?php endwhile; ?>
      </ul>
      <?php else: ?>
        <p class="text-gray-400">Nema još testova za ovaj predmet.</p>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Sekcija za radove učenika (ispod testova) -->
    <?php if($is_admin && $selected_subject > 0): ?>
    <div class="flex flex-col sm:flex-row justify-between items-center gap-2 sm:gap-0 mt-6">
      <h2 class="text-xl sm:text-2xl font-bold text-white text-center sm:text-left">Radovi učenika</h2>
    </div>

    <div class="bg-gray-800 bg-opacity-80 p-3 sm:p-6 rounded-2xl shadow-md">
      <?php if($student_works instanceof mysqli_result && $student_works->num_rows > 0): ?>
      <ul class="divide-y divide-gray-600">
        <?php while($work = $student_works->fetch_assoc()): ?>
        <li class="flex flex-col sm:flex-row justify-between items-center py-2 px-3 sm:py-3 sm:px-4 rounded-xl bg-gray-900 card-hover transition-all gap-2 sm:gap-0">
          <div class="flex-1 w-full sm:w-auto">
            <span class="text-sm sm:text-base text-center sm:text-left block">
              <?= htmlspecialchars($work['filename']) ?>
            </span>
            <span class="text-gray-400 text-xs block mt-1">
              Učenik: <?= htmlspecialchars($work['username']) ?> | 
              Predano: <?php 
                $dt = new DateTime($work['uploaded_at'], new DateTimeZone('UTC'));
                $dt->setTimezone(new DateTimeZone('Europe/Belgrade'));
                echo $dt->format('d.m.Y H:i');
              ?>
            </span>
          </div>
          <div class="flex gap-2 sm:gap-3 w-full sm:w-auto justify-center sm:justify-end">
            <a href="<?= $work['filepath'] ?>" target="_blank" class="bg-blue-600 hover:bg-blue-500 text-white px-2 sm:px-4 py-1 sm:py-2 rounded-xl btn-hover flex items-center gap-1 text-xs sm:text-base">📥 Preuzmi</a>
          </div>
        </li>
        <?php endwhile; ?>
      </ul>
      <?php else: ?>
        <p class="text-gray-400">Nema predatih radova za ovaj predmet.</p>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>

  </main>
</div>

<!-- Modal Upload -->
<?php if($is_admin && $selected_subject > 0): ?>
<div id="uploadModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="uploadContent" class="bg-gray-800 p-4 sm:p-6 rounded-xl shadow-lg w-full max-w-md mx-4 sm:mx-0 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg sm:text-xl font-semibold mb-3 sm:mb-4 text-center sm:text-left">➕ Dodaj materijal</h2>
    <form id="uploadForm" method="post" enctype="multipart/form-data" class="flex flex-col gap-3 sm:gap-4">
      <input type="hidden" name="upload_file" value="1">
      <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
      
      <div id="dropZone" class="border-2 border-dashed border-gray-600 rounded-lg p-4 sm:p-6 text-center text-gray-400 cursor-pointer hover:border-purple-500 hover:text-purple-300 transition">
        <div id="uploadPrompt">Povuci i spusti fajl ovdje ili klikni da odabereš</div>
        <div id="fileDetails" class="hidden flex flex-col items-center">
          <div class="text-purple-400 font-medium text-base sm:text-lg mb-1 sm:mb-2" id="fileName"></div>
          <div class="text-gray-400 text-xs sm:text-sm" id="fileSize"></div>
        </div>
        <input type="file" name="file" id="fileInput" class="hidden" required>
      </div>

      <div class="w-full bg-gray-700 rounded-full h-3 sm:h-4 overflow-hidden hidden" id="progressContainer">
        <div class="bg-purple-600 h-3 sm:h-4 w-0 transition-all flex items-center justify-center text-xs text-white" id="progressBar"></div>
      </div>
      
      <div id="uploadSuccess" class="hidden bg-green-600/20 border border-green-500 text-green-400 p-2 sm:p-3 rounded-lg text-center">
        <div class="flex items-center justify-center gap-2">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
          </svg>
          <span class="text-sm sm:text-base">Fajl uspješno dodat!</span>
        </div>
      </div>

      <div class="flex justify-center sm:justify-end gap-2">
        <button type="button" id="closeUpload" class="bg-gray-600 hover:bg-gray-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white text-sm sm:text-base">Zatvori</button>
        <button type="submit" class="bg-green-600 hover:bg-green-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white btn-hover text-sm sm:text-base">Upload</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal Upload Testa -->
<?php if($is_admin && $selected_subject > 0): ?>
<div id="testUploadModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="testUploadContent" class="bg-gray-800 p-4 sm:p-6 rounded-xl shadow-lg w-full max-w-md mx-4 sm:mx-0 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg sm:text-xl font-semibold mb-3 sm:mb-4 text-center sm:text-left">➕ Dodaj test</h2>
    <form id="testUploadForm" method="post" enctype="multipart/form-data" class="flex flex-col gap-3 sm:gap-4">
      <input type="hidden" name="upload_test" value="1">
      <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
      
      <div id="testDropZone" class="border-2 border-dashed border-gray-600 rounded-lg p-4 sm:p-6 text-center text-gray-400 cursor-pointer hover:border-purple-500 hover:text-purple-300 transition">
        <div id="testUploadPrompt">Povuci i spusti fajl ovdje ili klikni da odabereš</div>
        <div id="testFileDetails" class="hidden flex flex-col items-center">
          <div class="text-purple-400 font-medium text-base sm:text-lg mb-1 sm:mb-2" id="testFileName"></div>
          <div class="text-gray-400 text-xs sm:text-sm" id="testFileSize"></div>
        </div>
        <input type="file" name="test_file" id="testFileInput" class="hidden" required>
      </div>

      <div class="w-full bg-gray-700 rounded-full h-3 sm:h-4 overflow-hidden hidden" id="testProgressContainer">
        <div class="bg-purple-600 h-3 sm:h-4 w-0 transition-all flex items-center justify-center text-xs text-white" id="testProgressBar"></div>
      </div>
      
      <div id="testUploadSuccess" class="hidden bg-green-600/20 border border-green-500 text-green-400 p-2 sm:p-3 rounded-lg text-center">
        <div class="flex items-center justify-center gap-2">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 sm:h-5 sm:w-5" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
          </svg>
          <span class="text-sm sm:text-base">Test uspješno dodat!</span>
        </div>
      </div>

      <div class="flex justify-center sm:justify-end gap-2">
        <button type="button" id="closeTestUpload" class="bg-gray-600 hover:bg-gray-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white text-sm sm:text-base">Zatvori</button>
        <button type="submit" class="bg-green-600 hover:bg-green-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white btn-hover text-sm sm:text-base">Upload</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal Kreiraj korisnika -->
<?php if($is_admin): ?>
<div id="userModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="userContent" class="bg-gray-800 p-4 sm:p-6 rounded-xl shadow-lg w-full max-w-md mx-4 sm:mx-0 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg sm:text-xl font-semibold mb-3 sm:mb-4 text-center sm:text-left">➕ Kreiraj korisnika</h2>
    <?php if(isset($user_msg)) echo "<p class='mb-2 text-green-400'>$user_msg</p>"; ?>
    <form method="post" class="flex flex-col gap-3 sm:gap-4">
      <input type="hidden" name="new_user" value="1">
      <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
      <input type="text" name="username" placeholder="Korisničko ime" class="bg-gray-700 text-white p-2 rounded border border-gray-600 text-sm sm:text-base" required>
      <input type="password" name="password" placeholder="Lozinka" class="bg-gray-700 text-white p-2 rounded border border-gray-600 text-sm sm:text-base" required>
      <select name="role" class="bg-gray-700 text-white p-2 rounded border border-gray-600 text-sm sm:text-base">
        <option value="student">Učenik</option>
        <option value="admin">Admin</option>
      </select>
      <div>
        <h3 class="font-semibold mb-2 text-sm sm:text-base">Odaberi predmete za učenika:</h3>
        <div class="flex flex-col gap-1 max-h-32 sm:max-h-40 overflow-y-auto p-2 border border-gray-600 rounded bg-gray-700">
        <?php
        $all_subjects = $conn->query("SELECT * FROM subjects ORDER BY name ASC");
        while($sub = $all_subjects->fetch_assoc()):
        ?>
          <label class="flex items-center gap-2 text-sm sm:text-base">
            <input type="checkbox" name="user_subjects[]" value="<?= $sub['id'] ?>" class="accent-purple-500">
            <?= htmlspecialchars($sub['name']) ?>
          </label>
        <?php endwhile; ?>
        </div>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" id="closeUser" class="bg-gray-600 hover:bg-gray-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white text-sm sm:text-base">Zatvori</button>
        <button type="submit" class="bg-purple-600 hover:bg-purple-500 px-3 py-1 sm:px-4 sm:py-2 rounded text-white btn-hover text-sm sm:text-base">Kreiraj korisnika</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal Upravljaj korisnicima -->
<?php if($is_admin): ?>
<div id="manageUsersModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 overflow-y-auto transition-all duration-300">
  <div id="manageUsersContent" class="bg-gray-800 p-6 rounded-xl shadow-lg w-full max-w-3xl transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-xl font-semibold mb-4">👥 Upravljaj korisnicima</h2>
    <div class="flex flex-col gap-3">
      <?php while($user = $users->fetch_assoc()): ?>
      <div class="bg-gray-700 p-3 rounded flex justify-between items-center">
        <span><?= htmlspecialchars($user['username']) ?> (<?= $user['role'] ?>)</span>
        <div class="flex gap-2">
          <button class="bg-blue-600 hover:bg-blue-500 text-white px-3 py-1 rounded btn-edit-user" data-id="<?= $user['id'] ?>" data-username="<?= htmlspecialchars($user['username']) ?>" data-role="<?= $user['role'] ?>">Izmijeni</button>
          <button onclick="showDeleteModal('user', <?= $user['id'] ?>)" class="bg-red-600 hover:bg-red-500 text-white px-3 py-1 rounded">Obriši</button>
        </div>
      </div>
      <?php endwhile; ?>
    </div>
    <div class="flex justify-end mt-4">
      <button type="button" id="closeManageUsers" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded text-white">Zatvori</button>
    </div>
  </div>
</div>

<!-- Modal za potvrdu brisanja -->
<div id="deleteModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="deleteContent" class="bg-gray-800 p-4 sm:p-6 rounded-xl shadow-lg w-full max-w-md mx-4 sm:mx-0 transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-lg sm:text-xl font-semibold mb-3 sm:mb-4 text-center sm:text-left" id="deleteModalTitle">Potvrdi brisanje</h2>
    <p class="text-gray-300 mb-4 sm:mb-6 text-sm sm:text-base text-center sm:text-left" id="deleteModalMessage">Jeste li sigurni da želite obrisati ovaj sadržaj?</p>
    <div class="flex justify-center sm:justify-end gap-3">
      <button type="button" id="cancelDelete" class="bg-gray-600 hover:bg-gray-500 px-3 py-1 sm:px-4 sm:py-2 rounded-xl text-white transition-colors text-sm sm:text-base">Otkaži</button>
      <a href="#" id="confirmDelete" class="bg-red-600 hover:bg-red-500 px-3 py-1 sm:px-4 sm:py-2 rounded-xl text-white transition-colors text-sm sm:text-base">Obriši</a>
    </div>
  </div>
</div>

<!-- Modal Izmijeni korisnika -->
<div id="editUserModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="editUserContent" class="bg-gray-800 p-6 rounded-xl shadow-lg w-full max-w-md transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-xl font-semibold mb-4">✏️ Izmijeni korisnika</h2>
    <form id="editUserForm" method="post" class="flex flex-col gap-4">
      <input type="hidden" name="edit_user_id" id="editUserId">
      <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
      <input type="text" name="edit_username" id="editUsername" placeholder="Korisničko ime" class="bg-gray-700 text-white p-2 rounded border border-gray-600" required>
      <input type="password" name="edit_password" id="editPassword" placeholder="Nova lozinka (ostavi prazno ako se ne mijenja)" class="bg-gray-700 text-white p-2 rounded border border-gray-600">
      <select name="edit_role" id="editRole" class="bg-gray-700 text-white p-2 rounded border border-gray-600">
        <option value="student">Učenik</option>
        <option value="admin">Admin</option>
      </select>
      <div id="editSubjectsDiv" class="hidden">
        <h3 class="font-semibold mb-2">Odaberi predmete za učenika:</h3>
        <div id="editSubjects" class="flex flex-col gap-1 max-h-40 overflow-y-auto p-2 border border-gray-600 rounded bg-gray-700">
          <?php
          $all_subjects2 = $conn->query("SELECT * FROM subjects ORDER BY name ASC");
          while($sub = $all_subjects2->fetch_assoc()):
          ?>
          <label class="flex items-center gap-2">
            <input type="checkbox" name="edit_user_subjects[]" value="<?= $sub['id'] ?>" class="accent-purple-500 edit-subject-checkbox">
            <?= htmlspecialchars($sub['name']) ?>
          </label>
          <?php endwhile; ?>
        </div>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" id="closeEditUser" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded text-white">Zatvori</button>
        <button type="submit" class="bg-purple-600 hover:bg-purple-500 px-4 py-2 rounded text-white btn-hover">Sačuvaj izmjene</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
// Funkcije za prikaz i sakrivanje modala
function showModal(modal, content){
  modal.classList.remove('hidden');
  requestAnimationFrame(()=> {
    modal.classList.remove('bg-black/0');
    modal.classList.add('bg-black/50');
    content.classList.remove('opacity-0','scale-95');
    content.classList.add('opacity-100','scale-100');
  });
}

function hideModal(modal, content){
  modal.classList.remove('bg-black/50');
  modal.classList.add('bg-black/0');
  content.classList.remove('opacity-100','scale-100');
  content.classList.add('opacity-0','scale-95');
  setTimeout(()=> modal.classList.add('hidden'),300);
}

// Toggle radovi
function toggleWorks(element) {
  const worksList = element.nextElementSibling;
  const arrow = element.querySelector('span:first-child');
  
  if (worksList.classList.contains('hidden')) {
    worksList.classList.remove('hidden');
    arrow.style.transform = 'rotate(90deg)';
  } else {
    worksList.classList.add('hidden');
    arrow.style.transform = 'rotate(0deg)';
  }
}

document.addEventListener('DOMContentLoaded', function() {

// Modal za brisanje
const deleteModal = document.getElementById('deleteModal');
const deleteContent = document.getElementById('deleteContent');
const deleteModalTitle = document.getElementById('deleteModalTitle');
const deleteModalMessage = document.getElementById('deleteModalMessage');
const confirmDelete = document.getElementById('confirmDelete');
const cancelDelete = document.getElementById('cancelDelete');

function showDeleteModal(type, id, subjectId = null) {
  let title, message, url;
  
  switch(type) {
    case 'subject':
      title = 'Brisanje predmeta';
      message = 'Jeste li sigurni da želite obrisati ovaj predmet? Ova akcija je nepovratna.';
      url = `?delete_subject=${id}`;
      break;
    case 'file':
      title = 'Brisanje datoteke';
      message = 'Jeste li sigurni da želite obrisati ovu datoteku? Ova akcija je nepovratna.';
      url = `?delete_file=${id}&subject=${subjectId}`;
      break;
    case 'user':
      title = 'Brisanje korisnika';
      message = 'Jeste li sigurni da želite obrisati ovog korisnika? Ova akcija je nepovratna.';
      url = `?delete_user=${id}`;
      break;
    case 'test':
      title = 'Brisanje testa';
      message = 'Jeste li sigurni da želite obrisati ovaj test? Ova akcija je nepovratna.';
      url = `?delete_test=${id}&subject=${subjectId}`;
      break;
  }
  
  deleteModalTitle.textContent = title;
  deleteModalMessage.textContent = message;
  confirmDelete.href = url;
  
  showModal(deleteModal, deleteContent);
}

if(cancelDelete && deleteModal && deleteContent) {
  cancelDelete.addEventListener('click', () => hideModal(deleteModal, deleteContent));
  deleteModal.addEventListener('click', (e) => {
    if(e.target === deleteModal) hideModal(deleteModal, deleteContent);
  });
}

// Student Work Upload Modal
const openStudentWorkModalBtn = document.getElementById('openStudentWorkModal');
const studentWorkModal = document.getElementById('studentWorkModal');
const studentWorkContent = document.getElementById('studentWorkContent');
const closeStudentWork = document.getElementById('closeStudentWork');
const studentWorkForm = document.getElementById('studentWorkForm');
const studentWorkFileInput = document.getElementById('studentWorkFileInput');
const studentWorkDropZone = document.getElementById('studentWorkDropZone');
const studentWorkPrompt = document.getElementById('studentWorkPrompt');
const studentWorkFileDetails = document.getElementById('studentWorkFileDetails');
const studentWorkFileName = document.getElementById('studentWorkFileName');
const studentWorkFileSize = document.getElementById('studentWorkFileSize');
const studentWorkProgressContainer = document.getElementById('studentWorkProgressContainer');
const studentWorkProgressBar = document.getElementById('studentWorkProgressBar');
const studentWorkUploadSuccess = document.getElementById('studentWorkUploadSuccess');

// Debug
console.log('Student work modal btn:', openStudentWorkModalBtn);
console.log('Student work modal:', studentWorkModal);
console.log('Student work content:', studentWorkContent);

// Setup Student Work Modal Event Listeners
if(openStudentWorkModalBtn && studentWorkModal && studentWorkContent) {
  console.log('Setting up student work modal listeners');
  openStudentWorkModalBtn.addEventListener('click', function() {
    console.log('Button clicked!');
    showModal(studentWorkModal, studentWorkContent);
  });
} else {
  console.log('Missing elements - btn:' + !!openStudentWorkModalBtn + ' modal:' + !!studentWorkModal + ' content:' + !!studentWorkContent);
}

if(closeStudentWork && studentWorkModal && studentWorkContent) {
  closeStudentWork.addEventListener('click', function() {
    hideModal(studentWorkModal, studentWorkContent);
  });
}
studentWorkModal?.addEventListener('click',(e)=>{if(e.target===studentWorkModal) hideModal(studentWorkModal,studentWorkContent);});

// Drag and drop za student work
if(studentWorkDropZone) {
  studentWorkDropZone.addEventListener('dragover',(e)=>{e.preventDefault(); studentWorkDropZone.classList.add('border-purple-500','text-purple-300');});
  studentWorkDropZone.addEventListener('dragleave',()=>{studentWorkDropZone.classList.remove('border-purple-500','text-purple-300');});
  studentWorkDropZone.addEventListener('drop',(e)=>{e.preventDefault(); studentWorkDropZone.classList.remove('border-purple-500','text-purple-300'); if(e.dataTransfer.files.length) studentWorkFileInput.files = e.dataTransfer.files; updateStudentWorkFileDetails();});
  studentWorkDropZone.addEventListener('click',()=>studentWorkFileInput.click());
}

if(studentWorkFileInput) studentWorkFileInput.addEventListener('change',updateStudentWorkFileDetails);

function updateStudentWorkFileDetails() {
  if(!studentWorkFileInput.files.length) return;
  const file = studentWorkFileInput.files[0];
  studentWorkPrompt.classList.add('hidden');
  studentWorkFileDetails.classList.remove('hidden');
  studentWorkFileName.textContent = file.name;
  const units = ['B','KB','MB','GB'];
  let size = file.size;
  let unitIndex = 0;
  while(size >= 1024 && unitIndex < units.length - 1) {
    size /= 1024;
    unitIndex++;
  }
  studentWorkFileSize.textContent = `${size.toFixed(2)} ${units[unitIndex]}`;
}

// Ajax Upload za radove učenika
studentWorkForm?.addEventListener('submit',(e)=>{
  e.preventDefault();
  const file = studentWorkFileInput.files[0];
  if(!file) return;
  studentWorkUploadSuccess.classList.add('hidden');
  const formData = new FormData();
  formData.append('upload_student_work','1');
  formData.append('student_work_file',file);
  formData.append('csrf_token', '<?= $csrf_token ?>');
  const xhr = new XMLHttpRequest();
  xhr.open('POST','index.php?subject=<?= $selected_subject ?>',true);
  xhr.upload.addEventListener('progress',(e)=>{
    if(e.lengthComputable){
      studentWorkProgressContainer.classList.remove('hidden');
      const percent = (e.loaded / e.total) * 100;
      studentWorkProgressBar.style.width = percent+'%';
      studentWorkProgressBar.textContent = Math.round(percent) + '%';
    }
  });
  xhr.onload = function(){
    if(xhr.status===200) {
      const response = xhr.responseText.trim();
      if(response === 'success') {
        studentWorkUploadSuccess.classList.remove('hidden');
        studentWorkFileInput.value = '';
        setTimeout(() => {
          studentWorkProgressBar.style.width = '0%';
          studentWorkProgressBar.textContent = '';
          setTimeout(() => {
            location.reload();
          }, 500);
        }, 1500);
      } else {
        alert('Greška: ' + response);
      }
    } else {
      alert('Greška pri uploadu! Status: ' + xhr.status);
    }
  }
  xhr.send(formData);
});

<?php if($is_admin): ?>
// Upload modal
const openUpload = document.getElementById('openUpload');
const uploadModal = document.getElementById('uploadModal');
const uploadContent = document.getElementById('uploadContent');
const closeUpload = document.getElementById('closeUpload');
if(openUpload) openUpload.addEventListener('click',()=>showModal(uploadModal, uploadContent));
if(closeUpload) closeUpload.addEventListener('click',()=>hideModal(uploadModal, uploadContent));
uploadModal?.addEventListener('click',(e)=>{if(e.target===uploadModal) hideModal(uploadModal,uploadContent);});

// Test upload modal
const openTestUpload = document.getElementById('openTestUpload');
const testUploadModal = document.getElementById('testUploadModal');
const testUploadContent = document.getElementById('testUploadContent');
const closeTestUpload = document.getElementById('closeTestUpload');
if(openTestUpload) openTestUpload.addEventListener('click',()=>showModal(testUploadModal, testUploadContent));
if(closeTestUpload) closeTestUpload.addEventListener('click',()=>hideModal(testUploadModal, testUploadContent));
testUploadModal?.addEventListener('click',(e)=>{if(e.target===testUploadModal) hideModal(testUploadModal,testUploadContent);});

// Drag & Drop
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');
const uploadPrompt = document.getElementById('uploadPrompt');
const fileDetails = document.getElementById('fileDetails');
const fileName = document.getElementById('fileName');
const fileSize = document.getElementById('fileSize');
const uploadSuccess = document.getElementById('uploadSuccess');

dropZone?.addEventListener('click',()=>fileInput.click());
dropZone?.addEventListener('dragover',(e)=>{ e.preventDefault(); dropZone.classList.add('border-purple-500','text-purple-300'); });
dropZone?.addEventListener('dragleave',(e)=>{ dropZone.classList.remove('border-purple-500','text-purple-300'); });
dropZone?.addEventListener('drop',(e)=>{ 
  e.preventDefault(); 
  dropZone.classList.remove('border-purple-500','text-purple-300'); 
  if(e.dataTransfer.files.length>0) {
    fileInput.files=e.dataTransfer.files;
    showFileDetails(e.dataTransfer.files[0]);
  }
});

// Prikazivanje detalja o fajlu
fileInput?.addEventListener('change', function() {
  if(this.files.length > 0) {
    showFileDetails(this.files[0]);
  }
});

function showFileDetails(file) {
  uploadPrompt.classList.add('hidden');
  fileDetails.classList.remove('hidden');
  fileName.textContent = file.name;
  
  // Formatiranje veličine fajla
  let size = file.size;
  const units = ['B', 'KB', 'MB', 'GB'];
  let unitIndex = 0;
  
  while(size >= 1024 && unitIndex < units.length - 1) {
    size /= 1024;
    unitIndex++;
  }
  
  fileSize.textContent = `${size.toFixed(2)} ${units[unitIndex]}`;
}

// Drag & Drop za testove
const testDropZone = document.getElementById('testDropZone');
const testFileInput = document.getElementById('testFileInput');
const testUploadPrompt = document.getElementById('testUploadPrompt');
const testFileDetails = document.getElementById('testFileDetails');
const testFileName = document.getElementById('testFileName');
const testFileSize = document.getElementById('testFileSize');
const testUploadSuccess = document.getElementById('testUploadSuccess');

testDropZone?.addEventListener('click',()=>testFileInput.click());
testDropZone?.addEventListener('dragover',(e)=>{ e.preventDefault(); testDropZone.classList.add('border-purple-500','text-purple-300'); });
testDropZone?.addEventListener('dragleave',(e)=>{ testDropZone.classList.remove('border-purple-500','text-purple-300'); });
testDropZone?.addEventListener('drop',(e)=>{ 
  e.preventDefault(); 
  testDropZone.classList.remove('border-purple-500','text-purple-300'); 
  if(e.dataTransfer.files.length>0) {
    testFileInput.files=e.dataTransfer.files;
    showTestFileDetails(e.dataTransfer.files[0]);
  }
});

// Prikazivanje detalja o test fajlu
testFileInput?.addEventListener('change', function() {
  if(this.files.length > 0) {
    showTestFileDetails(this.files[0]);
  }
});

function showTestFileDetails(file) {
  testUploadPrompt.classList.add('hidden');
  testFileDetails.classList.remove('hidden');
  testFileName.textContent = file.name;
  
  // Formatiranje veličine fajla
  let size = file.size;
  const units = ['B', 'KB', 'MB', 'GB'];
  let unitIndex = 0;
  
  while(size >= 1024 && unitIndex < units.length - 1) {
    size /= 1024;
    unitIndex++;
  }
  
  testFileSize.textContent = `${size.toFixed(2)} ${units[unitIndex]}`;
}

// Ajax Upload
const uploadForm = document.getElementById('uploadForm');
const progressContainer = document.getElementById('progressContainer');
const progressBar = document.getElementById('progressBar');
uploadForm?.addEventListener('submit',(e)=>{
  e.preventDefault();
  const file = fileInput.files[0];
  if(!file) return;
  
  // Sakrij poruku o uspjehu ako je prikazana
  uploadSuccess.classList.add('hidden');
  
  const formData = new FormData();
  formData.append('upload_file','1');
  formData.append('file',file);
  formData.append('csrf_token', '<?= $csrf_token ?>');
  
  const xhr = new XMLHttpRequest();
  xhr.open('POST','index.php?subject=<?= $selected_subject ?>',true);
  
  xhr.upload.addEventListener('progress',(e)=>{
    if(e.lengthComputable){
      progressContainer.classList.remove('hidden');
      const percent = (e.loaded / e.total) * 100;
      progressBar.style.width = percent+'%';
      progressBar.textContent = Math.round(percent) + '%';
    }
  });
  
  xhr.onload = function(){
    if(xhr.status===200) {
      // Prikaži poruku o uspjehu
      uploadSuccess.classList.remove('hidden');
      
      // Resetuj progress bar nakon 1.5 sekunde
      setTimeout(() => {
        progressBar.style.width = '0%';
        progressBar.textContent = '';
        
        // Reload stranice nakon 2 sekunde
        setTimeout(() => {
          location.reload();
        }, 500);
      }, 1500);
    } else {
      alert('Greška pri uploadu!');
    }
  }
  
  xhr.send(formData);
});

// Ajax Upload za testove
const testUploadForm = document.getElementById('testUploadForm');
const testProgressContainer = document.getElementById('testProgressContainer');
const testProgressBar = document.getElementById('testProgressBar');
testUploadForm?.addEventListener('submit',(e)=>{
  e.preventDefault();
  const file = testFileInput.files[0];
  if(!file) return;
  
  // Sakrij poruku o uspjehu ako je prikazana
  testUploadSuccess.classList.add('hidden');
  
  const formData = new FormData();
  formData.append('upload_test','1');
  formData.append('test_file',file);
  formData.append('csrf_token', '<?= $csrf_token ?>');
  
  const xhr = new XMLHttpRequest();
  xhr.open('POST','index.php?subject=<?= $selected_subject ?>',true);
  
  xhr.upload.addEventListener('progress',(e)=>{
    if(e.lengthComputable){
      testProgressContainer.classList.remove('hidden');
      const percent = (e.loaded / e.total) * 100;
      testProgressBar.style.width = percent+'%';
      testProgressBar.textContent = Math.round(percent) + '%';
    }
  });
  
  xhr.onload = function(){
    if(xhr.status===200) {
      // Prikaži poruku o uspjehu
      testUploadSuccess.classList.remove('hidden');
      
      // Resetuj progress bar nakon 1.5 sekunde
      setTimeout(() => {
        testProgressBar.style.width = '0%';
        testProgressBar.textContent = '';
        
        // Reload stranice nakon 2 sekunde
        setTimeout(() => {
          location.reload();
        }, 500);
      }, 1500);
    } else {
      alert('Greška pri uploadu testa!');
    }
  }
  
  xhr.send(formData);
});

// Kreiraj korisnika modal
const openUser = document.getElementById('openUserModal');
const userModal = document.getElementById('userModal');
const userContent = document.getElementById('userContent');
const closeUser = document.getElementById('closeUser');
if(openUser) openUser.addEventListener('click',()=>showModal(userModal,userContent));
if(closeUser) closeUser.addEventListener('click',()=>hideModal(userModal,userContent));
userModal?.addEventListener('click',(e)=>{if(e.target===userModal) hideModal(userModal,userContent);});

// Upravljaj korisnicima modal
const openManageUsers = document.getElementById('openManageUsers');
const manageUsersModal = document.getElementById('manageUsersModal');
const manageUsersContent = document.getElementById('manageUsersContent');
const closeManageUsers = document.getElementById('closeManageUsers');
if(openManageUsers) openManageUsers.addEventListener('click',()=>showModal(manageUsersModal,manageUsersContent));
if(closeManageUsers) closeManageUsers.addEventListener('click',()=>hideModal(manageUsersModal,manageUsersContent));
manageUsersModal?.addEventListener('click',(e)=>{if(e.target===manageUsersModal) hideModal(manageUsersModal,manageUsersContent);});

// Izmijeni korisnika modal
const editUserModal = document.getElementById('editUserModal');
const editUserContent = document.getElementById('editUserContent');
const closeEditUser = document.getElementById('closeEditUser');
const editUserForm = document.getElementById('editUserForm');
const editSubjectsDiv = document.getElementById('editSubjectsDiv');
const editSubjectsCheckboxes = document.querySelectorAll('.edit-subject-checkbox');

document.querySelectorAll('.btn-edit-user').forEach(btn=>{
  btn.addEventListener('click',()=>{
    const id = btn.dataset.id;
    const username = btn.dataset.username;
    const role = btn.dataset.role;
    document.getElementById('editUserId').value = id;
    document.getElementById('editUsername').value = username;
    document.getElementById('editRole').value = role;
    if(role==='student') editSubjectsDiv.classList.remove('hidden');
    else editSubjectsDiv.classList.add('hidden');
    editSubjectsCheckboxes.forEach(chk=>chk.checked=false);
    showModal(editUserModal,editUserContent);
  });
});
if(closeEditUser) closeEditUser.addEventListener('click',()=>hideModal(editUserModal,editUserContent));
editUserModal?.addEventListener('click',(e)=>{if(e.target===editUserModal) hideModal(editUserModal,editUserContent);});

// AJAX update korisnika
editUserForm?.addEventListener('submit', async (e)=>{
  e.preventDefault();
  const formData = new FormData(editUserForm);
  const response = await fetch('update_user.php', {
    method: 'POST',
    body: formData
  });
  const result = await response.text();
  if(result==='success') location.reload();
  else alert(result);
});
<?php endif; ?>
}); // End DOMContentLoaded
</script>

</body>
</html>