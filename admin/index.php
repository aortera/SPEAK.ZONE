<?php
declare(strict_types=1);

session_start();

require_once '../db.php';

if (!isset($_SESSION['admin_authenticated']) || $_SESSION['admin_authenticated'] != true) {
    header('Location: verify.php');
    exit;
}

if (!isset($_SESSION['admin_csrf']))
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));

$stmt = $conn->prepare("SELECT role FROM admin_accounts WHERE id = ? AND username = ? AND enabled = TRUE LIMIT 1");
$stmt->execute([$_SESSION['admin_id'], $_SESSION['user']]);
$role = $stmt->fetchColumn();

if ($role == false) {
    unset(
        $_SESSION['admin_authenticated'],
        $_SESSION['admin_id'],
        $_SESSION['admin_role'],
        $_SESSION['admin_login_time'],
        $_SESSION['admin_csrf']
    );

    header('Location: ../index.php');
    exit;
}

$super_admin = ($role == 'super_admin');

$manageMessage = '';

if ($super_admin && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['manage_action'])) {
    if (!hash_equals($_SESSION['admin_csrf'], $_POST['csrf'] ?? '')) {
        exit('잘못된 요청입니다.');
    }

    $username = trim($_POST['username'] ?? '');
    $action = $_POST['manage_action'];

    if ($username == '')
        $manageMessage = '올바른 사용자명을 입력하세요.';

    elseif ($username == 'aortera')
        $manageMessage = '';

    elseif ($action == 'appoint') {
        $stmt = $conn->prepare("SELECT 1 FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);

        if (!$stmt->fetchColumn())
            $manageMessage = '존재하지 않는 사용자입니다.';

        else {
            $stmt = $conn->prepare("SELECT id, role, enabled FROM admin_accounts WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing && $existing['role'] == 'super_admin')
                $manageMessage = '최고관리자는 변경할 수 없습니다.';

            elseif ($existing && $existing['enabled'])
                $manageMessage = '이미 임명된 관리자입니다.';

            elseif ($existing) {
                $stmt = $conn->prepare("UPDATE admin_accounts SET enabled = TRUE WHERE id = ?");
                $stmt->execute([$existing['id']]);
            }

            else {
                $stmt = $conn->prepare("INSERT INTO admin_accounts (username, role, enabled) VALUES (?, 'admin', TRUE)");
                $stmt->execute([$username]);
            }
        }
    }
    
    elseif ($action == 'revoke') {
        $stmt = $conn->prepare("UPDATE admin_accounts SET enabled = FALSE WHERE username = ? AND role = 'admin'");
        $stmt->execute([$username]);

        if ($stmt->rowCount() > 0)
            $manageMessage = '';

        else
            $manageMessage = '해당 관리자를 찾을 수 없습니다.';  
    }

    elseif ($action == 'delete') {
        $stmt = $conn->prepare("DELETE FROM admin_accounts WHERE username = ? AND role = 'admin' AND enabled = FALSE");
        $stmt->execute([$username]);

        if ($stmt->rowCount() == 0)
            $manageMessage = '삭제할 수 없는 관리자입니다.';
    }
}

$admins = [];

if ($super_admin) {
    $admins = $conn->query("
        SELECT username, role, enabled
        FROM admin_accounts
        ORDER BY
            CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END,
            username ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$stmt = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM visitors WHERE (last_visit_at AT TIME ZONE 'Asia/Seoul')::date = (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Seoul')::date) AS today_visitors,
        (SELECT COUNT(*) FROM visitors) AS total_visitors,
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM posts) AS total_posts,
        (SELECT COUNT(*) FROM comments) AS total_comments,
        (SELECT COALESCE(SUM(views), 0) FROM posts) AS total_views
");

$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$todayVisitors = (int) $stats['today_visitors'];
$totalVisitors = (int) $stats['total_visitors'];
$totalUsers = (int) $stats['total_users'];
$totalPosts = (int) $stats['total_posts'];
$totalComments = (int) $stats['total_comments'];
$totalViews = (int) $stats['total_views'];

$recentUsers = $conn->query("
    SELECT username, created_at
    FROM users
    ORDER BY created_at DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$recentPosts = $conn->query("
    SELECT id, username, title, created_at, category
    FROM posts
    ORDER BY created_at DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$recentComments = $conn->query("
    SELECT id, username, content, likes, hates, created_at
    FROM comments
    ORDER BY created_at DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPEAK.ZONE - 관리자 페이지</title>
    <link rel="stylesheet" href="main.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css">
</head>
<body>
    <a href="index.php" class="logo">SPEAK.ZONE</a>
    <div>
        <h1>환영합니다, <?php echo ($super_admin ? "최고 관리자" : "관리자")?> <a href="#" title="내 계정"><?php echo htmlspecialchars($_SESSION['user']) ?></a>님!</h1>
        <form action="logout.php" method="POST">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
            <button type="submit" title="로그아웃"><i class="ph ph-sign-out"></i></button>
        </form>
        <button title="메인 페이지로" onclick="location.href = '../index.php'"><i class="ph ph-house"></i></button>
        <button title="다른 기기에서 OTP 등록" onclick="location.href = 'device_setup.php'"><i class="ph ph-lock-key"></i></button>
        
    </div>
    <h3>공지사항을 작성하고, 유저들과 게시물을 검토하고 로그를 확인하세요.</h3>
    <div class="stats">
        <div>
            <h4>오늘 방문자</h4>
            <p><?= number_format($todayVisitors) ?></p>
        </div>
        <div>
            <h4>누적 방문자</h4>
            <p><?= number_format($totalVisitors) ?></p>
        </div>
        <div>
            <h4>전체 가입자</h4>
            <p><?= number_format($totalUsers) ?></p>
        </div>
        <div>
            <h4>전체 게시물</h4>
            <p><?= number_format($totalPosts) ?></p>
        </div>
        <div>
            <h4>전체 댓글 수</h4>
            <p><?= number_format($totalComments) ?></p>
        </div>
        <div>
            <h4>전체 조회수</h4>
            <p><?= number_format($totalViews) ?></p>
        </div>
    </div>
    <div class="recents">
        <div>
            <h4>최근 신규 가입자</h4>
            <div class="wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>사용자명</th>
                            <th>가입일</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentUsers as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['username']) ?></td>
                                <td><?= htmlspecialchars($user['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div>
            <h4>최근 게시물</h4>
            <div class="wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>제목</th>
                            <th>작성자</th>
                            <th>카테고리</th>
                            <th>작성일</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPosts as $post): ?>
                            <tr>
                                <td><?= htmlspecialchars($post['title']) ?></td>
                                <td><?= htmlspecialchars($post['username']) ?></td>
                                <td><?= htmlspecialchars($post['category']) ?></td>
                                <td><?= htmlspecialchars($post['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div>
            <h4>최근 댓글</h4>
            <div class="wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>댓글 내용</th>
                            <th>작성자</th>
                            <th>좋아요 수</th>
                            <th>싫어요 수</th>
                            <th>작성일</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentComments as $comment): ?>
                            <tr>
                                <td><div class="content"><?= htmlspecialchars($comment['content']) ?></div></td>
                                <td><?= htmlspecialchars($comment['username']) ?></td>
                                <td><?= htmlspecialchars((string) $comment['likes']) ?></td>
                                <td><?= htmlspecialchars((string) $comment['hates']) ?></td>
                                <td><?= date('Y-m-d H:i', strtotime($comment['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php if ($super_admin): ?>
        <hr>

        <div class="admin_management">
            <h4>관리자 임명</h4>
            <form method="POST">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                <input type="hidden" name="manage_action" value="appoint">
                <input type="text" name="username" placeholder="사용자명" required>
                <button type="submit">임명</button>
            </form>

            <?php if ($manageMessage != ''): ?>
                <p><?= htmlspecialchars($manageMessage) ?></p>
            <?php endif; ?>


            <h4>등록된 관리자</h4>
            <div class="wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>사용자명</th>
                            <th>권한</th>
                            <th>상태</th>
                            <th>관리</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins as $admin): ?>
                            <tr>
                                <td><?= htmlspecialchars($admin['username']) ?></td>
                                <td><?= $admin['role'] == 'super_admin' ? '최고관리자' : '관리자' ?></td>
                                <td><?= $admin['enabled'] ? '활성화' : '비활성화' ?></td>
                                <td>
                                    <?php if ($admin['role'] == 'admin'): ?>
                                        <?php if ($admin['enabled']): ?>
                                            <form method="POST">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                                                <input type="hidden" name="manage_action" value="revoke">
                                                <input type="hidden" name="username" value="<?= htmlspecialchars($admin['username']) ?>">
                                                <button type="submit">해임</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                                                <input type="hidden" name="manage_action" value="appoint">
                                                <input type="hidden" name="username" value="<?= htmlspecialchars($admin['username']) ?>">
                                                <button type="submit">재임명</button>
                                            </form>
                                            <form method="POST" onsubmit="return confirm('관리자 기록을 삭제하시겠습니까?');">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['admin_csrf']) ?>">
                                                <input type="hidden" name="manage_action" value="delete">
                                                <input type="hidden" name="username" value="<?= htmlspecialchars($admin['username']) ?>">
                                                <button type="submit">삭제</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
