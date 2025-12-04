<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once 'config.php';

// Must be logged in
if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

// Ensure CSRF token exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Only accept POST for deletion
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit('Invalid request method.');
}

$postId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
if ($postId <= 0) {
    exit('Invalid post ID.');
}

// CSRF check
$token = $_POST['csrf_token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'], $token)) {
    exit('Invalid CSRF token.');
}

try {
    // Fetch post to check ownership and (optionally) image filename
    $stmt = $pdo->prepare('SELECT id, user_id, image FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $postId]);
    $post = $stmt->fetch();

    if (!$post) {
        exit('Post not found.');
    }

    $currentUserId = (int)$_SESSION['user']['id'];

    // Access control: owner OR admin can delete
$role = $_SESSION['user']['role'] ?? 'user';

if ($currentUserId !== (int)$post['user_id'] && $role !== 'admin') {
    http_response_code(403);
    exit('Forbidden: only the owner or an admin can delete this post.');
}


    // Perform deletion
    $del = $pdo->prepare('DELETE FROM posts WHERE id = :id AND user_id = :user_id');
    $del->execute(['id' => $postId, 'user_id' => $currentUserId]);

    // If you store images, delete the file from uploads (safe check)
    if (!empty($post['image'])) {
        $imagePath = __DIR__ . '/uploads/' . basename($post['image']);
        if (is_file($imagePath)) {
            // Suppress unlink errors, but log if failure
            if (!@unlink($imagePath)) {
                error_log("Failed to remove image file: $imagePath");
            }
        }
    }

    // rotate CSRF token
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header('Location: index.php');
    exit;

} catch (Exception $e) {
    error_log('Delete error: ' . $e->getMessage());
    exit('Internal error.');
}
