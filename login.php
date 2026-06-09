<?php   
session_start(); // Must be at the top before any output

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "alamag_drug_store";

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    $stmt = $conn->prepare("SELECT * FROM manage_user WHERE username=? AND password=?");
    $stmt->bind_param("ss", $username, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $user_data = $result->fetch_assoc();
        $_SESSION['username'] = $user_data['username'];
        $_SESSION['role'] = $user_data['role'];

        if (strtolower($user_data['role']) === 'administrator') {
            header("Location: admin1.php");
        } else {
            header("Location: user1.php");
        }
        exit();
    } else {
        $error = "Invalid username or password!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Alamag Drugstore Login</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
    /* RESET */
* { margin:0; padding:0; box-sizing:border-box; }

body {
    font-family: Arial, sans-serif;
    height: 100vh;
    display: flex;
    overflow: hidden;
    background: #f3fdff;
}

/* LEFT LOGIN SIDE */
.left-panel {
    width: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 40px;
}

.login-box {
    width: 100%;
    max-width: 400px;
    background: #ffffff;
    padding: 35px;
    border-radius: 20px;
    box-shadow: 0px 0px 15px rgba(0,0,0,0.1);
}

/* RIGHT SIDE FULLSCREEN PICTURE */
.right-panel {
    width: 50%;
    height: 100vh;
    background: #caf0f8;
    position: relative;
    overflow: hidden;
}

.right-panel img {
    width: 100%;
    height: 100%;
    object-fit: cover;   /* FULL SCREEN EFFECT */
    object-position: center;
}

/* HEADINGS */
h2 {
    text-align:center;
    margin-bottom: 20px;
    color:#0077b6;
    font-size: 28px;
    font-weight: bold;
}

/* INPUTS */
input[type="text"], input[type="password"] {
    width: 100%;
    padding: 14px;
    margin: 10px 0;
    border: 2px solid #90e0ef;
    border-radius: 10px;
    font-size: 1rem;
}

/* BUTTON */
button {
    width: 100%;
    padding: 14px;
    background: #00b4d8;
    border: none;
    border-radius: 10px;
    color: white;
    font-size: 1.1rem;
    cursor: pointer;
    margin-top: 10px;
    font-weight: bold;
    letter-spacing: .5px;
}

button:hover { background: #0077b6; }

.error {
    color:red;
    text-align:center;
    margin-bottom:10px;
    font-size: 14px;
}

/* PASSWORD EYE ICON */
.password-container {
    position: relative;
}

.password-container i {
    position:absolute;
    right: 15px;
    top: 50%;
    transform: translateY(-50%);
    cursor:pointer;
    color:#00b4d8;
}

/* RESPONSIVE */
@media (max-width: 900px) {
    body { flex-direction: column; }
    .left-panel, .right-panel { width: 100%; height: 50vh; }
    .right-panel img { height: 100%; object-fit: cover; }
}
</style>
</head>

<body>

    <div class="left-panel">
        <div class="login-box">
            <h2>Login</h2>

            <?php if (!empty($error)) echo "<p class='error'>$error</p>"; ?>

            <form method="POST">

                <input type="text" name="username" placeholder="Username" required>

                <div class="password-container">
                    <input type="password" name="password" id="password-field" placeholder="Password" required>
                    <i class="fas fa-eye" id="toggle-password"></i>
                </div>

                <button type="submit">Login</button>
            </form>
        </div>
    </div>

    <!-- RIGHT SIDE PICTURE -->
    <div class="right-panel">
        <img src="logoalamag1.png" alt="Alamag Drugstore Logo">
    </div>
<script>
document.getElementById("toggle-password").addEventListener("click", function () {
    const field = document.getElementById("password-field");
    const type = field.type === "password" ? "text" : "password";
    field.type = type;
    this.classList.toggle("fa-eye-slash");
});
</script>

</body>
</html>
