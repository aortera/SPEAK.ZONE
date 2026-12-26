<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['user'])) {
    echo "<script>alert('로그인이 필요합니다.'); location.href = 'auth.php';</script>";
    exit;
}

$username = $_SESSION['user'];
$action = $_POST['action'] ?? '';

try {
    if ($action == 'create') {
        $postId = (int)($_POST['post_id'] ?? 0);
        $content = trim((string)($_POST['content'] ?? ''));

        if ($postId < 1 || $content == '' || mb_strlen($content) > 300) {
            echo "<script>alert('잘못된 입력입니다.'); history.back();</script>";
            exit;
        }

        $stmt = $conn->prepare("
            INSERT INTO comments (post_id, username, content, created_at)
            SELECT :post_id, :username, :content, CURRENT_TIMESTAMP
            WHERE EXISTS (SELECT 1 FROM posts WHERE id = :post_id_check)
            RETURNING id
        ");

        $stmt->execute([
            ':post_id' => $postId,
            ':username' => $username,
            ':content' => $content,
            ':post_id_check' => $postId
        ]);

        if (!$stmt->fetchColumn()) {
            echo "<script>alert('게시물을 찾을 수 없습니다.'); history.back();</script>";
            exit;
        }

        header("Location: view.php?id=$postId#comments");
        exit;
    }

    if ($action == 'react') {
        $commentId = (int)($_POST['comment_id'] ?? 0);
        $reactionType = $_POST['reaction_type'] ?? '';

        if ($commentId < 1 || !in_array($reactionType, ['like', 'dislike'], true)) {
            echo "<script>alert('잘못된 접근입니다.'); history.back();</script>";
            exit;
        }

        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT id, post_id FROM comments WHERE id = ? FOR UPDATE");
        $stmt->execute([$commentId]);
        $comment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$comment) {
            $conn->rollBack();
            echo "<script>alert('댓글을 찾을 수 없습니다.'); history.back();</script>";
            exit;
        }

        $stmt = $conn->prepare("SELECT reaction_type FROM comment_reactions WHERE comment_id = ? AND username = ? FOR UPDATE");
        $stmt->execute([$commentId, $username]);
        $existingReaction = $stmt->fetchColumn();

        if ($existingReaction == $reactionType) {
            $stmt = $conn->prepare("DELETE FROM comment_reactions WHERE comment_id = ? AND username = ?");
            $stmt->execute([$commentId, $username]);
        }
        elseif ($existingReaction != false) {
            $stmt = $conn->prepare("UPDATE comment_reactions SET reaction_type = ?, created_at = CURRENT_TIMESTAMP WHERE comment_id = ? AND username = ?");
            $stmt->execute([$reactionType, $commentId, $username]);
        }
        else {
            $stmt = $conn->prepare("INSERT INTO comment_reactions (comment_id, username, reaction_type) VALUES (?, ?, ?)");
            $stmt->execute([$commentId, $username, $reactionType]);
        }

        $conn->commit();

        header("Location: view.php?id=" . (int)$comment['post_id'] . "#comments");
        exit;
    }

    echo "<script>alert('잘못된 요청입니다.'); history.back();</script>";
    exit;

} catch (PDOException $e) {
    if ($conn->inTransaction()) $conn->rollBack();

    error_log($e->getMessage());
    echo "<script>alert('요청을 처리할 수 없습니다.'); history.back();</script>";
    exit;
}