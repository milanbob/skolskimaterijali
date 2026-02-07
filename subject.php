<?php include 'config.php'; ?>
<!DOCTYPE html>
<html lang="sr">
<head>
  <meta charset="UTF-8">
  <title>Materijali</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 text-gray-800">
  <div class="max-w-3xl mx-auto py-10">
    <?php
    $id = intval($_GET['id']);
    $res = $conn->query("SELECT name FROM subjects WHERE id=$id");
    $subject = $res->fetch_assoc();

    echo "<h2 class='text-3xl font-bold mb-6 text-center'>".$subject['name']."</h2>";

    $files = $conn->query("SELECT * FROM files WHERE subject_id=$id ORDER BY uploaded_at DESC");
    if ($files->num_rows > 0) {
        echo "<ul class='space-y-3'>";
        while($row = $files->fetch_assoc()) {
            echo "<li class='bg-white shadow rounded-xl p-4 flex justify-between items-center'>
                    <a href='".$row['filepath']."' download class='text-blue-600 font-medium hover:underline'>
                      ".$row['filename']."
                    </a>
                    <span class='text-gray-500 text-sm'>".$row['uploaded_at']."</span>
                  </li>";
        }
        echo "</ul>";
    } else {
        echo "<p class='text-center text-gray-500'>📭 Nema materijala za ovaj predmet.</p>";
    }
    ?>
    <div class="mt-6 text-center">
      <a href="index.php" class="px-4 py-2 bg-gray-300 rounded-lg shadow hover:bg-gray-400 transition">⬅ Nazad</a>
    </div>
  </div>
</body>
</html>
