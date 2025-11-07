<?php
// Configuration
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

// Configuration de la base de données
define('DB_HOST', 'localhost');
define('DB_NAME', 'mzzfam');
define('DB_USER', 'root');
define('DB_PASS', '');

// Dossiers de stockage
define('UPLOAD_DIR', 'uploads/');
define('FILMS_DIR', UPLOAD_DIR . 'films/');
define('MEDIA_DIR', UPLOAD_DIR . 'media/');
define('PROJECTS_DIR', UPLOAD_DIR . 'projects/');

// Créer les dossiers s'ils n'existent pas
if (!file_exists(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0777, true);
if (!file_exists(FILMS_DIR)) mkdir(FILMS_DIR, 0777, true);
if (!file_exists(MEDIA_DIR)) mkdir(MEDIA_DIR, 0777, true);
if (!file_exists(PROJECTS_DIR)) mkdir(PROJECTS_DIR, 0777, true);

// Connexion à la base de données
function getDB() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        return $pdo;
    } catch(PDOException $e) {
        die(json_encode(['error' => 'Connexion échouée: ' . $e->getMessage()]));
    }
}

// Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Router simple
$action = $_GET['action'] ?? '';

switch($action) {
    case 'getFilms':
        getFilms();
        break;
    
    case 'addFilm':
        addFilm();
        break;
    
    case 'deleteFilm':
        deleteFilm();
        break;
    
    case 'getMedia':
        getMedia();
        break;
    
    case 'upload':
        uploadFiles();
        break;
    
    case 'getProjects':
        getProjects();
        break;
    
    case 'addProject':
        addProject();
        break;
    
    case 'updateProject':
        updateProject();
        break;
    
    case 'deleteProject':
        deleteProject();
        break;
    
    case 'getStats':
        getStats();
        break;
    
    case 'login':
        adminLogin();
        break;
    
    case 'getLogs':
        getLogs();
        break;
    
    case 'install':
        installDatabase();
        break;
    
    case 'changePassword':
        changePassword();
        break;
    
    default:
        echo json_encode(['error' => 'Action invalide']);
}

// === FILMS ===
function getFilms() {
    $db = getDB();
    $category = $_GET['category'] ?? 'all';
    
    $sql = "SELECT * FROM films";
    if ($category !== 'all') {
        $sql .= " WHERE category = :category";
    }
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $db->prepare($sql);
    if ($category !== 'all') {
        $stmt->bindParam(':category', $category);
    }
    $stmt->execute();
    
    echo json_encode(['films' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

function addFilm() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    $db = getDB();
    $data = json_decode(file_get_contents('php://input'), true);
    
    $sql = "INSERT INTO films (title, category, year, duration, image_url, file_path) 
            VALUES (:title, :category, :year, :duration, :image_url, :file_path)";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([
        ':title' => $data['title'],
        ':category' => $data['category'],
        ':year' => $data['year'],
        ':duration' => $data['duration'],
        ':image_url' => $data['image_url'],
        ':file_path' => $data['file_path']
    ]);
    
    logActivity('Film ajouté: ' . $data['title']);
    
    echo json_encode(['success' => true, 'id' => $db->lastInsertId()]);
}

function deleteFilm() {
    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    $db = getDB();
    $id = $_GET['id'] ?? 0;
    
    // Récupérer le film avant de le supprimer
    $stmt = $db->prepare("SELECT * FROM films WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $film = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($film) {
        // Supprimer le fichier physique
        if (file_exists($film['file_path'])) {
            unlink($film['file_path']);
        }
        
        // Supprimer de la base de données
        $stmt = $db->prepare("DELETE FROM films WHERE id = :id");
        $stmt->execute([':id' => $id]);
        
        logActivity('Film supprimé: ' . $film['title']);
        
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['error' => 'Film non trouvé']);
    }
}

// === MEDIA ===
function getMedia() {
    $db = getDB();
    $album = $_GET['album'] ?? 'all';
    
    $sql = "SELECT * FROM media";
    if ($album !== 'all') {
        $sql .= " WHERE album = :album";
    }
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $db->prepare($sql);
    if ($album !== 'all') {
        $stmt->bindParam(':album', $album);
    }
    $stmt->execute();
    
    echo json_encode(['media' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

function uploadFiles() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    if (!isset($_FILES['files'])) {
        echo json_encode(['error' => 'Aucun fichier']);
        return;
    }
    
    $db = getDB();
    $uploaded = [];
    $album = $_POST['album'] ?? 'general';
    
    foreach ($_FILES['files']['tmp_name'] as $key => $tmp_name) {
        $file_name = $_FILES['files']['name'][$key];
        $file_size = $_FILES['files']['size'][$key];
        $file_tmp = $_FILES['files']['tmp_name'][$key];
        $file_type = $_FILES['files']['type'][$key];
        
        // Vérifier le type de fichier
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'video/mp4', 'video/avi'];
        if (!in_array($file_type, $allowed)) {
            continue;
        }
        
        // Nom de fichier d'origine nettoyé et remplacement si existant
        $base = pathinfo($file_name, PATHINFO_FILENAME);
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $safe_base = preg_replace('/[^a-zA-Z0-9-_\.]/', '_', $base);
        if ($safe_base === '' ) { $safe_base = 'file'; }
        $new_name = $safe_base . ($ext ? ('.' . $ext) : '');
        $destination = MEDIA_DIR . $new_name;
        if (file_exists($destination)) {
            @unlink($destination);
        }
        
        if (move_uploaded_file($file_tmp, $destination)) {
            // Enregistrer dans la base de données
            // Si le nom existe déjà en base pour cet album, on met à jour, sinon on insère
            $check = $db->prepare("SELECT id FROM media WHERE name = :name AND album = :album LIMIT 1");
            $check->execute([':name' => $new_name, ':album' => $album]);
            $row = $check->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $upd = $db->prepare("UPDATE media SET type = :type, file_path = :file_path, file_size = :file_size, created_at = CURRENT_TIMESTAMP WHERE id = :id");
                $upd->execute([
                    ':type' => $file_type,
                    ':file_path' => $destination,
                    ':file_size' => $file_size,
                    ':id' => $row['id']
                ]);
            } else {
                $sql = "INSERT INTO media (name, type, album, file_path, file_size) 
                        VALUES (:name, :type, :album, :file_path, :file_size)";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    ':name' => $new_name,
                    ':type' => $file_type,
                    ':album' => $album,
                    ':file_path' => $destination,
                    ':file_size' => $file_size
                ]);
            }
            
            $uploaded[] = $new_name;
            logActivity('Fichier uploadé: ' . $file_name);
        }
    }
    
    echo json_encode(['success' => true, 'uploaded' => $uploaded]);
}

// === PROJECTS ===
function getProjects() {
    $db = getDB();
    $stmt = $db->query("SELECT * FROM projects ORDER BY created_at DESC");
    echo json_encode(['projects' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

function addProject() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    $db = getDB();
    $data = json_decode(file_get_contents('php://input'), true);
    
    $sql = "INSERT INTO projects (title, description, status, technologies) 
            VALUES (:title, :description, :status, :technologies)";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([
        ':title' => $data['title'],
        ':description' => $data['description'],
        ':status' => $data['status'] ?? 'active',
        ':technologies' => json_encode($data['technologies'])
    ]);
    
    logActivity('Projet créé: ' . $data['title']);
    
    echo json_encode(['success' => true, 'id' => $db->lastInsertId()]);
}

function updateProject() {
    if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    $db = getDB();
    $data = json_decode(file_get_contents('php://input'), true);
    
    $sql = "UPDATE projects 
            SET title = :title, description = :description, 
                status = :status, technologies = :technologies 
            WHERE id = :id";
    
    $stmt = $db->prepare($sql);
    $stmt->execute([
        ':id' => $data['id'],
        ':title' => $data['title'],
        ':description' => $data['description'],
        ':status' => $data['status'],
        ':technologies' => json_encode($data['technologies'])
    ]);
    
    logActivity('Projet mis à jour: ' . $data['title']);
    
    echo json_encode(['success' => true]);
}

function deleteProject() {
    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    $db = getDB();
    $id = $_GET['id'] ?? 0;
    
    $stmt = $db->prepare("DELETE FROM projects WHERE id = :id");
    $stmt->execute([':id' => $id]);
    
    logActivity('Projet supprimé ID: ' . $id);
    
    echo json_encode(['success' => true]);
}

// === ADMIN ===
function getStats() {
    $db = getDB();
    
    $stats = [
        'films' => $db->query("SELECT COUNT(*) FROM films")->fetchColumn(),
        'media' => $db->query("SELECT COUNT(*) FROM media")->fetchColumn(),
        'projects' => $db->query("SELECT COUNT(*) FROM projects")->fetchColumn(),
        'storage' => calculateStorageUsage()
    ];
    
    echo json_encode($stats);
}

function calculateStorageUsage() {
    $size = 0;
    
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_DIR)) as $file) {
        if ($file->isFile()) {
            $size += $file->getSize();
        }
    }
    
    return round($size / 1024 / 1024 / 1024, 2) . ' GB';
}

function adminLogin() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    
    $db = getDB();
    $data = json_decode(file_get_contents('php://input'), true);
    $password = $data['password'] ?? '';
    $username = $data['username'] ?? 'admin';
    
    $stmt = $db->prepare("SELECT id, username, password_hash FROM admins WHERE username = :u LIMIT 1");
    $stmt->execute([':u' => $username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($admin && password_verify($password, $admin['password_hash'])) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username'] = $admin['username'];
        logActivity('Connexion admin réussie');
        echo json_encode(['success' => true]);
    } else {
        logActivity('Tentative de connexion admin échouée');
        echo json_encode(['success' => false, 'error' => 'Mot de passe incorrect']);
    }
}

function getLogs() {
    $db = getDB();
    $stmt = $db->query("SELECT * FROM activity_logs ORDER BY created_at DESC LIMIT 50");
    echo json_encode(['logs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

function logActivity($action) {
    $db = getDB();
    $sql = "INSERT INTO activity_logs (action, ip_address) VALUES (:action, :ip)";
    $stmt = $db->prepare($sql);
    $stmt->execute([
        ':action' => $action,
        ':ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ]);
}

function changePassword() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['error' => 'Méthode non autorisée']);
        return;
    }
    if (empty($_SESSION['admin_logged_in'])) {
        echo json_encode(['success' => false, 'error' => 'Non autorisé']);
        return;
    }
    $db = getDB();
    $data = json_decode(file_get_contents('php://input'), true);
    $old = $data['oldPassword'] ?? '';
    $new = $data['newPassword'] ?? '';
    if (strlen($new) < 6) {
        echo json_encode(['success' => false, 'error' => 'Mot de passe trop court']);
        return;
    }
    $username = $_SESSION['admin_username'] ?? 'admin';
    $stmt = $db->prepare("SELECT id, password_hash FROM admins WHERE username = :u LIMIT 1");
    $stmt->execute([':u' => $username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$admin || !password_verify($old, $admin['password_hash'])) {
        echo json_encode(['success' => false, 'error' => 'Ancien mot de passe incorrect']);
        return;
    }
    $newHash = password_hash($new, PASSWORD_DEFAULT);
    $upd = $db->prepare("UPDATE admins SET password_hash = :h WHERE id = :id");
    $upd->execute([':h' => $newHash, ':id' => $admin['id']]);
    logActivity('Mot de passe admin changé');
    echo json_encode(['success' => true]);
}

// === INSTALLATION ===
// Créer les tables si elles n'existent pas
function installDatabase() {
    $db = getDB();
    
    $tables = [
        "CREATE TABLE IF NOT EXISTS films (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            category VARCHAR(50),
            year INT,
            duration VARCHAR(20),
            image_url TEXT,
            file_path TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS media (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            type VARCHAR(50),
            album VARCHAR(50),
            file_path TEXT,
            file_size BIGINT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS projects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            status VARCHAR(20),
            technologies TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            action TEXT,
            ip_address VARCHAR(45),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        
        "CREATE TABLE IF NOT EXISTS admins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    ];
    
    foreach ($tables as $sql) {
        $db->exec($sql);
    }
    
    $exists = $db->prepare("SELECT COUNT(*) FROM admins WHERE username = 'admin'");
    $exists->execute();
    if ($exists->fetchColumn() == 0) {
        $default = password_hash('change_me', PASSWORD_DEFAULT);
        $ins = $db->prepare("INSERT INTO admins (username, password_hash) VALUES ('admin', :h)");
        $ins->execute([':h' => $default]);
    }
    
    echo "Installation terminée !";
}

// Décommenter la ligne suivante pour installer la base de données
// installDatabase();
?>