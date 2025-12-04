<?php
require_once 'config.php';

// Search handling
$search = trim($_GET['search'] ?? '');

// Pagination (simple)
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 5;
$offset = ($page - 1) * $perPage;

// Build query with optional search
try {
    if ($search !== '') {
        $stmt = $pdo->prepare("
            SELECT p.id, p.title, p.content, p.created_at, p.user_id, p.category, u.username
            FROM posts p
            LEFT JOIN users u ON p.user_id = u.id
            WHERE p.title LIKE :s OR p.content LIKE :s OR p.category LIKE :s
            ORDER BY p.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $like = '%' . $search . '%';
        // bindValue needed for LIMIT/OFFSET integers
        $stmt->bindValue(':s', $like, PDO::PARAM_STR);
        $stmt->bindValue(':limit', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $posts = $stmt->fetchAll();

        // Count total for pagination
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE title LIKE :s OR content LIKE :s OR category LIKE :s");
        $countStmt->execute(['s' => $like]);
        $total = (int)$countStmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare("
            SELECT p.id, p.title, p.content, p.created_at, p.user_id, p.category, u.username
            FROM posts p
            LEFT JOIN users u ON p.user_id = u.id
            ORDER BY p.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $posts = $stmt->fetchAll();

        $countStmt = $pdo->query("SELECT COUNT(*) FROM posts");
        $total = (int)$countStmt->fetchColumn();
    }

    $totalPages = max(1, (int)ceil($total / $perPage));
} catch (Exception $e) {
    error_log('Index fetch error: ' . $e->getMessage());
    $posts = [];
    $total = 0;
    $totalPages = 1;
}

?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>All Posts</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>

<!-- NAVIGATION BAR -->
<nav style="background:#0b5c8a;color:#fff;padding:12px;margin-bottom:20px;">
  <div style="max-width:1000px;margin:0 auto;display:flex;align-items:center;gap:14px;">
    <a href="index.php" style="color:#fff;margin-right:15px;text-decoration:none;font-weight:bold;">Home</a>
    <a href="create.php" style="color:#fff;margin-right:15px;text-decoration:none;">Post</a>
    <a href="search.php" style="color:#fff;margin-right:15px;text-decoration:none;">Search</a>

    <div style="margin-left:auto;display:flex;align-items:center;gap:10px;">
      <?php if (isset($_SESSION['user'])): ?>
          <span style="background:#fff;color:#0b5c8a;padding:6px 9px;border-radius:6px;font-weight:600;">
              <?= escape($_SESSION['user']['username']) ?> (<?= escape($_SESSION['user']['role'] ?? 'user') ?>)
          </span>
          <a href="create.php" style="color:#fff;margin-left:12px;text-decoration:none;">+ Add New Post</a>
          <a href="logout.php" style="color:#fff;margin-left:12px;text-decoration:none;">Logout</a>
      <?php else: ?>
          <a href="login.php" style="color:#fff;margin-right:12px;text-decoration:none;">Login</a>
          <a href="register.php" style="color:#fff;text-decoration:none;">Register</a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<div class="container">
  <div class="topbar">
    <div class="welcome">
      <?php if (isset($_SESSION['user'])): ?>
          Welcome, <?= escape($_SESSION['user']['username']) ?> 👋
          <div style="font-size:12px;color:#666;margin-top:6px;">You have <?= (int)$total ?> post<?= $total===1 ? '' : 's' ?>.</div>
      <?php else: ?>
          <div style="font-size:18px;color:var(--brand);">Welcome to the Blog</div>
      <?php endif; ?>
    </div>

    <div class="actions" style="display:flex;align-items:center;">
      <!-- you can add quick actions here -->
    </div>
  </div>

  <div class="search-bar">
    <form method="GET" style="width:100%;display:flex;gap:8px;">
      <input type="text" name="search" placeholder="Search posts..." value="<?= escape($search) ?>">
      <button type="submit">Search</button>
    </form>
  </div>

  <h3>All Posts:</h3>

  <div class="posts">
    <?php if (empty($posts)): ?>
      <p>No posts yet.</p>
    <?php else: ?>
      <?php foreach ($posts as $post): ?>
        <div class="post-card">
          <h3><?= escape($post['title']) ?></h3>
          <div class="post-meta">
            Posted on <?= escape($post['created_at']) ?> by <?= escape($post['username'] ?? 'Unknown') ?>
            <?php if (!empty($post['category'])): ?> | Category: <?= escape($post['category']) ?> <?php endif; ?>
          </div>
          <p><?= nl2br(escape(substr($post['content'], 0, 400))) ?></p>
          <div class="post-actions">
            <a href="view.php?id=<?= (int)$post['id'] ?>">Read</a>
            <?php if (isset($_SESSION['user']) && ((int)$_SESSION['user']['id'] === (int)$post['user_id'] || ($_SESSION['user']['role'] ?? '') === 'admin')): ?>
              | <a href="edit.php?id=<?= (int)$post['id'] ?>">Edit</a>
              | <form method="POST" action="delete.php" style="display:inline" onsubmit="return confirm('Delete this post?');">
                    <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
                    <button type="submit" style="background:none;border:none;color:var(--brand);cursor:pointer;padding:0;margin:0;">Delete</button>
                </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="pagination">
    <?php if ($page > 1): ?>
      <a class="page" href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>">&laquo; Prev</a>
    <?php else: ?>
      <span class="page" style="opacity:0.5">&laquo; Prev</span>
    <?php endif; ?>

    <span class="page active"><?= $page ?></span>

    <?php if ($page < $totalPages): ?>
      <a class="page" href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>">Next &raquo;</a>
    <?php else: ?>
      <span class="page" style="opacity:0.5">Next &raquo;</span>
    <?php endif; ?>
  </div>

</div>
</body>
</html>
