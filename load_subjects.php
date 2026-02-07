<?php
session_start();
$conn = new mysqli("localhost","root","","materijali");
if($conn->connect_error) die("Greška u konekciji");

if(!isset($_GET['user_id'])) exit;
$user_id = intval($_GET['user_id']);

// uzmi sve predmete
$subjects = $conn->query("SELECT * FROM subjects ORDER BY name");

// uzmi predmete koje korisnik već ima (ako je student)
$assigned_subjects = [];
$res = $conn->query("SELECT subject_id FROM user_subjects WHERE user_id=$user_id");
if($res && $res->num_rows > 0){
    $assigned_subjects = array_column($res->fetch_all(MYSQLI_ASSOC), 'subject_id');
}
?>

<div class="flex flex-col gap-2">
  <?php while($sub = $subjects->fetch_assoc()): ?>
    <label class="flex items-center gap-2">
      <input 
        type="checkbox" 
        name="edit_user_subjects[]" 
        value="<?= $sub['id'] ?>" 
        class="accent-purple-500"
        <?= in_array($sub['id'], $assigned_subjects) ? 'checked' : '' ?>
      >
      <?= htmlspecialchars($sub['name']) ?>
    </label>
  <?php endwhile; ?>
</div>
