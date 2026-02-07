<?php
session_start();
require 'config.php';
$msg="";

if($_SERVER['REQUEST_METHOD']==='POST'){
    $username=trim($_POST['username']);
    $password=trim($_POST['password']);

    $stmt=$conn->prepare("SELECT * FROM users WHERE username=?");
    $stmt->bind_param("s",$username);
    $stmt->execute();
    $res=$stmt->get_result();

    if($res->num_rows>0){
        $user=$res->fetch_assoc();
        if(password_verify($password,$user['password'])){
            $_SESSION['user_id']=$user['id'];
            $_SESSION['username']=$user['username'];
            $_SESSION['role']=$user['role'];
            header("Location: index.php");
            exit;
        }else $msg="Pogrešna lozinka!";
    }else $msg="Korisnik ne postoji!";
}
?>
<!DOCTYPE html>
<html lang="bs">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>📚 Školski materijali - Prijava</title>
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
  }
}
</style>
</head>
<body class="gradient-bg text-gray-100 flex items-center justify-center min-h-screen p-4">
<div class="bg-gray-800/90 p-8 rounded-lg shadow-lg w-96 max-w-full animate-fadeIn backdrop-blur-sm border border-gray-700/50">
<h1 class="text-3xl font-bold mb-6 text-center flex items-center justify-center gap-2">
  <span class="text-4xl">📚</span> 
  <span class="bg-clip-text text-transparent bg-gradient-to-r from-purple-400 to-pink-500">Školski materijali</span>
</h1>
<?php if($msg) echo "<p class='text-red-400 mb-4 text-center bg-red-900/20 py-2 px-3 rounded-md border border-red-800/30'>$msg</p>"; ?>
<form method="post" class="flex flex-col gap-5">
  <div class="space-y-2">
    <label for="username" class="text-gray-300 text-sm ml-1">Korisničko ime</label>
    <input type="text" id="username" name="username" placeholder="Unesite korisničko ime" required 
      class="bg-gray-700/80 text-white p-3 rounded-md border border-gray-600/50 w-full focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-transparent">
  </div>
  <div class="space-y-2">
    <label for="password" class="text-gray-300 text-sm ml-1">Lozinka</label>
    <input type="password" id="password" name="password" placeholder="Unesite lozinku" required 
      class="bg-gray-700/80 text-white p-3 rounded-md border border-gray-600/50 w-full focus:outline-none focus:ring-2 focus:ring-purple-500/50 focus:border-transparent">
  </div>
  <button type="submit" class="btn-gradient btn-hover mt-2 px-6 py-3 rounded-md text-white font-medium text-lg">
    Prijavi se
  </button>
</form>
<div class="mt-6 text-center text-gray-400 text-sm">
  © 2025 Školski materijali
</div>
</div>
</body>
</html>
