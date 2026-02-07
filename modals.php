<?php if($is_admin): ?>

<!-- Modal Upload -->
<?php if($selected_subject > 0): ?>
<div id="uploadModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="uploadContent" class="bg-gray-800 p-6 rounded-xl shadow-lg w-full max-w-md transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-xl font-semibold mb-4">➕ Dodaj materijal</h2>
    <form id="uploadForm" method="post" enctype="multipart/form-data" class="flex flex-col gap-4">
      <input type="hidden" name="upload_file" value="1">
      
      <div id="dropZone" class="border-2 border-dashed border-gray-600 rounded-lg p-6 text-center text-gray-400 cursor-pointer hover:border-purple-500 hover:text-purple-300 transition">
        Povuci i spusti fajl ovdje ili klikni da odabereš
        <input type="file" name="file" id="fileInput" class="hidden" required>
      </div>

      <div class="w-full bg-gray-700 rounded h-2 overflow-hidden hidden" id="progressContainer">
        <div class="bg-purple-600 h-2 w-0 transition-all" id="progressBar"></div>
      </div>

      <div class="flex justify-end gap-2">
        <button type="button" id="closeUpload" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded text-white">Zatvori</button>
        <button type="submit" class="bg-green-600 hover:bg-green-500 px-4 py-2 rounded text-white btn-hover">Upload</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal Kreiraj korisnika -->
<div id="userModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="userContent" class="bg-gray-800 p-6 rounded-xl shadow-lg w-full max-w-md transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-xl font-semibold mb-4">➕ Kreiraj korisnika</h2>
    <?php if(isset($user_msg)) echo "<p class='mb-2 text-green-400'>$user_msg</p>"; ?>
    <form method="post" class="flex flex-col gap-4">
      <input type="hidden" name="new_user" value="1">
      <input type="text" name="username" placeholder="Korisničko ime" class="bg-gray-700 text-white p-2 rounded border border-gray-600" required>
      <input type="password" name="password" placeholder="Lozinka" class="bg-gray-700 text-white p-2 rounded border border-gray-600" required>
      <select name="role" class="bg-gray-700 text-white p-2 rounded border border-gray-600">
        <option value="student">Učenik</option>
        <option value="admin">Admin</option>
      </select>
      <div>
        <h3 class="font-semibold mb-2">Odaberi predmete za učenika:</h3>
        <div class="flex flex-col gap-1 max-h-40 overflow-y-auto p-2 border border-gray-600 rounded bg-gray-700">
        <?php
        $all_subjects = $conn->query("SELECT * FROM subjects ORDER BY name ASC");
        while($sub = $all_subjects->fetch_assoc()):
        ?>
          <label class="flex items-center gap-2">
            <input type="checkbox" name="user_subjects[]" value="<?= $sub['id'] ?>" class="accent-purple-500">
            <?= htmlspecialchars($sub['name']) ?>
          </label>
        <?php endwhile; ?>
        </div>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" id="closeUser" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded text-white">Zatvori</button>
        <button type="submit" class="bg-purple-600 hover:bg-purple-500 px-4 py-2 rounded text-white btn-hover">Kreiraj korisnika</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Upravljaj korisnicima -->
<div id="manageUsersModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 overflow-auto transition-all duration-300 p-4">
  <div id="manageUsersContent" class="bg-gray-800 p-6 rounded-xl shadow-lg w-full max-w-3xl transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-xl font-semibold mb-4">🛠 Upravljaj korisnicima</h2>
    <table class="w-full text-left border-collapse">
      <thead>
        <tr class="border-b border-gray-600">
          <th class="p-2">ID</th>
          <th class="p-2">Username</th>
          <th class="p-2">Role</th>
          <th class="p-2">Akcije</th>
        </tr>
      </thead>
      <tbody>
      <?php while($user = $users->fetch_assoc()): ?>
        <tr class="border-b border-gray-700 hover:bg-gray-700 transition">
          <td class="p-2"><?= $user['id'] ?></td>
          <td class="p-2"><?= htmlspecialchars($user['username']) ?></td>
          <td class="p-2"><?= $user['role']==='student'?'Učenik':'Admin' ?></td>
          <td class="p-2 flex gap-2">
            <button class="bg-yellow-600 hover:bg-yellow-500 text-white px-3 py-1 rounded editUserBtn btn-hover" 
              data-id="<?= $user['id'] ?>" 
              data-username="<?= htmlspecialchars($user['username']) ?>" 
              data-role="<?= $user['role'] ?>">Izmijeni</button>
            <a href="?delete_user=<?= $user['id'] ?>" onclick="return confirm('Obrisati korisnika?')" class="bg-red-600 hover:bg-red-500 text-white px-3 py-1 rounded btn-hover">Obriši</a>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
    <div class="flex justify-end mt-4">
      <button id="closeManageUsers" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded text-white">Zatvori</button>
    </div>
  </div>
</div>

<!-- Modal Izmijeni korisnika -->
<div id="editUserModal" class="hidden fixed inset-0 flex justify-center items-center z-50 bg-black/0 transition-all duration-300">
  <div id="editUserContent" class="bg-gray-800 p-6 rounded-xl shadow-lg w-full max-w-md transform scale-95 opacity-0 transition-all duration-300">
    <h2 class="text-xl font-semibold mb-4">✏️ Izmijeni korisnika</h2>
    <form method="post" class="flex flex-col gap-4">
      <input type="hidden" name="edit_user" value="1">
      <input type="hidden" name="user_id" id="edit_user_id">
      <input type="text" name="username" id="edit_username" placeholder="Korisničko ime" class="bg-gray-700 text-white p-2 rounded border border-gray-600" required>
      <input type="password" name="password" placeholder="Nova lozinka (ostavi prazno ako ne mijenjaš)" class="bg-gray-700 text-white p-2 rounded border border-gray-600">
      <select name="role" id="edit_role" class="bg-gray-700 text-white p-2 rounded border border-gray-600">
        <option value="student">Učenik</option>
        <option value="admin">Admin</option>
      </select>
      <div id="edit_subjects_container" class="flex flex-col gap-1 max-h-40 overflow-y-auto p-2 border border-gray-600 rounded bg-gray-700">
        <h3 class="font-semibold mb-2">Predmeti učenika:</h3>
        <?php
        $all_subjects = $conn->query("SELECT * FROM subjects ORDER BY name ASC");
        while($sub = $all_subjects->fetch_assoc()):
        ?>
          <label class="flex items-center gap-2">
            <input type="checkbox" name="user_subjects[]" value="<?= $sub['id'] ?>" class="edit_subject_checkbox accent-purple-500">
            <?= htmlspecialchars($sub['name']) ?>
          </label>
        <?php endwhile; ?>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" id="closeEditUser" class="bg-gray-600 hover:bg-gray-500 px-4 py-2 rounded text-white">Zatvori</button>
        <button type="submit" class="bg-purple-600 hover:bg-purple-500 px-4 py-2 rounded text-white btn-hover">Sačuvaj promjene</button>
      </div>
    </form>
  </div>
</div>

<?php endif; ?>
