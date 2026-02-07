<?php include 'config.php'; ?>
<!DOCTYPE html>
<html lang="sr">
<head>
  <meta charset="UTF-8">
  <title>Upload materijala</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 text-gray-800">
  <div class="max-w-lg mx-auto py-10">
    <h2 class="text-2xl font-semibold mb-6 text-center">📤 Dodaj materijal</h2>

    <form method="post" enctype="multipart/form-data" class="bg-white shadow p-6 rounded-xl space-y-4">
      <label class="block">
        <span class="text-gray-700">Predmet:</span>
        <select name="subject_id" class="mt-1 block w-full border-gray-300 rounded-lg shadow-sm">
          <?php
          $res = $conn->query("SELECT * FROM subjects");
          while($row = $res->fetch_assoc()) {
              echo "<option value='".$row['id']."'>".$row['name']."</option>";
          }
          ?>
        </select>
      </label>

      <label class="block">
        <span class="text-gray-700">Fajl:</span>
        <input type="file" name="file" required class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm">
      </label>

      <button type="submit" name="upload" class="w-full bg-blue-600 text-white py-2 rounded-lg shadow hover:bg-blue-700 transition">
        Upload
      </button>
    </form>

    <?php
    if (isset($_POST['upload'])) {
        $subject_id = $_POST['subject_id'];
        $file = $_FILES['file']['name'];
        $tmp = $_FILES['file']['tmp_name'];
        $path = "uploads/" . basename($file);

        // Dozvoljene ekstenzije
        $allowed = ['pdf','doc','docx','ppt','pptx','txt','jpg','jpeg','png'];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowed)) {
            echo "<p class='mt-4 text-red-600 text-center font-semibold'>❌ Ovaj tip fajla nije dozvoljen.</p>";
        } elseif ($_FILES['file']['size'] > 10*1024*1024) {
            echo "<p class='mt-4 text-red-600 text-center font-semibold'>❌ Fajl je veći od 10 MB.</p>";
        } elseif (move_uploaded_file($tmp, $path)) {
            $stmt = $conn->prepare("INSERT INTO files (subject_id, filename, filepath) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $subject_id, $file, $path);
            $stmt->execute();
            echo "<p class='mt-4 text-green-600 text-center font-semibold'>✅ Fajl uspješno uploadovan!</p>";
        } else {
            echo "<p class='mt-4 text-red-600 text-center font-semibold'>❌ Greška pri uploadu.</p>";
        }
    }
    ?>

    <div class="mt-6 text-center">
      <a href="index.php" class="text-blue-600 hover:underline">⬅ Nazad</a>
    </div>
  </div>
</body>
</html>
