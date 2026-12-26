<?php
session_start();
require 'db.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM posts WHERE id = ?");
$stmt->execute([$id]);
$post = $stmt->fetch();

if (!$post) {
    http_response_code(404);
    exit('존재하지 않는 게시물입니다.');
}

$currentUser = $_SESSION['user'] ?? '';

$stmt = $conn->prepare("
    SELECT c.*, cr.reaction_type AS my_reaction
    FROM comments c
    LEFT JOIN comment_reactions cr
        ON cr.comment_id = c.id AND cr.username = ?
    WHERE c.post_id = ?
    ORDER BY c.id DESC
");
$stmt->execute([$currentUser, $id]);
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$_SESSION['viewed'] ??= [];
if (!in_array($id, $_SESSION['viewed'], true)) {
    $stmt = $conn->prepare("UPDATE posts SET views = views + 1 WHERE id = ?");
    $stmt->execute([$id]);
    $_SESSION['viewed'][] = $id;
}

$reacted = $_SESSION['reacted'][$id] ?? null;

$stmt = $conn->prepare("SELECT id, title, username, category, created_at FROM posts WHERE id < ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$id]);
$prev = $stmt->fetch();

$stmt = $conn->prepare("SELECT id, title, username, category, created_at FROM posts WHERE id > ? ORDER BY id ASC LIMIT 1");
$stmt->execute([$id]);
$next = $stmt->fetch();

$adminUsernames = $conn->query("SELECT username FROM admin_accounts WHERE enabled = TRUE")->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="SPEAK.ZONE - 온라인 커뮤니티 게시판">
    <meta name="author" content="zephyr">
    <meta property="og:title" content="<?= htmlspecialchars($post['title']) ?>">
    <meta property="og:description" content="온라인 커뮤니티 게시판">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://speak-zone.onrender.com/view.php?id=<?= (int) $post['id'] ?>">
    <title>SPEAK.ZONE - View</title>
    <link rel="stylesheet" href="view.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css">
</head>
<body>
    <a href="index.php" class="logo">SPEAK.ZONE</a>
    <div class="container">
        <div>
            <div>
                <span># <a href="index.php?query=<?= urlencode($post['category']) ?>"><?= htmlspecialchars($post['category']) ?></a></span>
                <h2><?= htmlspecialchars($post['title']) ?></h2>
            </div>
            <div>
                <ul>
                    <?php if (in_array($post['username'], $adminUsernames, true)): ?>
                        <li class="by_admin"><?= htmlspecialchars($post['username']) ?></li>
                    <?php else: ?>
                        <li><?= htmlspecialchars($post['username']) ?></li>
                    <?php endif ?>
                    <li><?= htmlspecialchars($post['created_at']) ?></li>
                </ul>
                <ul>
                    <li><i class="ph ph-eye"></i><?= htmlspecialchars($post['views']) ?></li>
                    <li>
                        <form method="post" action="react_process.php">
                            <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                            <button type="submit" name="type" value="like" class="<?= $reacted == 'like' ? 'on' : ''?>">
                                <i class="ph<?= $reacted == 'like' ? '-fill' : ''?> ph-thumbs-up"></i><?= (int)$post['likes'] ?>
                            </button>
                            <button type="submit" name="type" value="hate" class="<?= $reacted == 'hate' ? 'on' : ''?>">
                                <i class="ph<?= $reacted == 'hate' ? '-fill' : ''?> ph-thumbs-down"></i><?= (int)$post['hates'] ?>
                            </button>
                        </form>
                    </li>    
                </ul>
            </div>
        </div>
        <p><?= htmlspecialchars($post['content']) ?></p>
        <div id="comments">
            <h3>댓글 (<?= count($comments) ?>개)</h3>
            <?php if (isset($_SESSION['user'])): ?>
                <form method="post" action="comment_process.php">
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                    <textarea name="content" maxlength="300" placeholder="댓글을 작성하세요" required></textarea>
                    <button type="submit">등록</button>
                </form>
            <?php else: ?>
                <span><a href="auth.php">로그인</a> 후 댓글 작성이 가능합니다.</span>
            <?php endif; ?>
            <ul>
                <?php if (!empty($comments)): ?>
                    <?php foreach ($comments as $c): ?>
                        <li>
                            <div>
                                <?php if (in_array($c['username'], $adminUsernames, true)): ?>
                                    <span class="by_admin"><?= htmlspecialchars($c['username']) ?></span>
                                <?php else: ?>
                                    <span><?= htmlspecialchars($c['username']) ?></span>
                                <?php endif; ?>

                                <span><?= timeAgo($c['created_at']) ?></span>
                            </div>

                            <p><?= htmlspecialchars($c['content']) ?></p>

                            <div class="reactions">
                                <?php if (isset($_SESSION['user'])): ?>
                                    <form method="post" action="comment_process.php">
                                        <input type="hidden" name="action" value="react">
                                        <input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">

                                        <button type="submit" name="reaction_type" value="like" class="<?= $c['my_reaction'] === 'like' ? 'on' : '' ?>">
                                            <i class="ph<?= $c['my_reaction'] === 'like' ? '-fill' : '' ?> ph-thumbs-up"></i>
                                            <?= (int)$c['likes'] ?>
                                        </button>

                                        <button type="submit" name="reaction_type" value="dislike" class="<?= $c['my_reaction'] === 'dislike' ? 'on' : '' ?>">
                                            <i class="ph<?= $c['my_reaction'] === 'dislike' ? '-fill' : '' ?> ph-thumbs-down"></i>
                                            <?= (int)$c['hates'] ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span>
                                        <i class="ph ph-thumbs-up"></i> <?= (int)$c['likes'] ?>
                                    </span>
                                    <span>
                                        <i class="ph ph-thumbs-down"></i> <?= (int)$c['hates'] ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span style="margin-bottom: 40px;">댓글이 없습니다.</span>
                <?php endif; ?>
            </ul>
        </div>
        <div class="others">
            <div>
                <span>이전 글</span>
                <div>
                    <?php if ($prev):?>
                    <div>
                        <a href="view.php?id=<?= $prev['id'] ?>"><?= htmlspecialchars($prev['title']) ?></a>
                    </div>
                    <div>
                        <?php if($prev['username'] == 'admin'): ?>
                            <span class="by_admin"><?= htmlspecialchars($prev['username']) ?></span>
                        <?php else: ?>
                            <span><?= htmlspecialchars($prev['username']) ?></span>
                        <?php endif; ?>
                        <span><a href="#"><?= htmlspecialchars($prev['category']) ?></a></span>
                        <span><?= mb_substr($prev['created_at'], 0, 10) ?></span>
                    </div>
                    <?php else: ?>
                    <span>-</span>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <span>다음 글</span>
                <div>
                    <?php if ($next):?>
                    <div>
                        <a href="view.php?id=<?= $next['id'] ?>"><?= htmlspecialchars($next['title']) ?></a>
                    </div>
                    <div>
                        <?php if($next['username'] == 'admin'): ?>
                            <span class="by_admin"><?= htmlspecialchars($next['username']) ?></span>
                        <?php else: ?>
                            <span><?= htmlspecialchars($next['username']) ?></span>
                        <?php endif; ?>
                        <span><a href="#"><?= htmlspecialchars($next['category']) ?></a></span>
                        <span><?= mb_substr($next['created_at'], 0, 10) ?></span>
                    </div>
                    <?php else: ?>
                    <span>-</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>