<?php
session_start();
require_once 'config.php';
//only logged users can open this page
if(!isset($_SESSION['user_id'])){
    header("Location:login.php");
    exit();
}
$userId=$_SESSION['user_id'];

if($_SERVER['REQUEST_METHOD'] =='POST'){
    if(isset($_POST['drop'])){
        $content = mb_substr(trim($_POST['content']),0,2000);
        if($content === ''){
            $_SESSION['flash']= 'please write or past something first';
        }else{
            $stmt= $conn->prepare("INSERT INTO drops (user_id,content) VALUES (?, ?)");
            $stmt->bind_param("is" ,$userId, $content);
            $stmt->execute();
            $dropId=$conn->insert_id;
            $stmt->close();
            $firstLine= strtok($content, "\n");
            $title= mb_substr(trim($firstLine),0,100);
            // FIXED: the ")" at the end was missing
            $stmt=$conn->prepare("INSERT INTO pending_actions (user_id, drop_id, type, title) VALUES (?, ?, 'task', ?)");
            // FIXED: 3 values need 3 variables ($dropId was missing)
            $stmt->bind_param("iis",$userId, $dropId, $title);
            $stmt->execute();
            $stmt->close();

            $_SESSION['flash']='Dropped! check the proposal below and approve it';

        }
    }
    //aprove
    if(isset($_POST['approve'])){
        $id=(int) $_POST['id'];
        $title=mb_substr(trim($_POST['title']), 0,255);
        $dueDate=trim($_POST['due_date']);
        //date look
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/' ,$dueDate)){
            $dueDate=null;
        }
        if($title === ''){
            $_SESSION['flash']='no title for this task';
        }else{
            //mark it approved
            // FIXED: "satus" was a typo, it is "status"
            $stmt=$conn->prepare("UPDATE pending_actions SET status = 'approved' WHERE id = ? AND user_id= ? AND status='pending'");
            $stmt->bind_param("ii" ,$id,$userId);
            $stmt->execute();
            $changed=$stmt->affected_rows;
            $stmt->close();
            //task created officialy after the approval
            if($changed === 1){
                $stmt=$conn->prepare("INSERT INTO tasks (user_id, title, due_date) VALUES (?, ?, ?)");
                $stmt->bind_param("iss",$userId,$title, $dueDate);
                $stmt->execute();$stmt->close();
                $_SESSION['flash']='Approved.the task was added';
            }
        }
    }
    //dismiss
    // FIXED: $_POST instead of $_REQUEST
    if(isset($_POST['dismiss'])){
        $id=(int) $_POST['id'];
        $stmt=$conn->prepare("UPDATE pending_actions SET status='dismissed' WHERE id = ? AND user_id=? AND status= 'pending'");
        $stmt->bind_param("ii" ,$id,$userId);
        $stmt->execute();$stmt->close();
        $_SESSION['flash'] ='Dismissed.Nothing was saved';
    }
    //mark task (after being approved)as done
    if(isset($_POST['done'])){
        $id=(int) $_POST['id'];
        $stmt=$conn->prepare("UPDATE tasks SET done= 1 WHERE id =? AND user_id=?");
        $stmt->bind_param("ii" ,$id,$userId);
        $stmt->execute();
        $stmt->close();
    }
    //refresh
    header("Location:home.php");
    exit();
}
//data to show
//messages
$flash=$_SESSION['flash']?? '';
unset($_SESSION['flash']);
//waiting for approval
$stmt = $conn->prepare("SELECT id, title, due_date FROM pending_actions WHERE user_id = ? AND status = 'pending' ORDER BY created_at DESC");
$stmt->bind_param("i",$userId);
$stmt->execute();
$pending = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
// Approved tasks
$stmt = $conn->prepare("SELECT id, title, due_date, done FROM tasks WHERE user_id = ? ORDER BY done ASC, created_at DESC");
$stmt->bind_param("i", $userId);
$stmt->execute();
$tasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width,initial-scale=1.0">
        <title>DROP - Home</title>
        <link rel="stylesheet" href="home.css">
    </head>
    <body>
        <div class="wrap">
            <!--top bar-->
            <div class="topbar">
                <h1>DROP</h1>
                <div>
                    Hi,<?= htmlspecialchars($_SESSION['name'])?>
                    <!-- logout -->
                     <a href="logout.php">Logout</a>
                </div>
            </div>
            <p class="promise">DROP never acts without your permission</p>
            <?php if ($flash !== ''): ?>
                <div class="flash"><?=htmlspecialchars($flash); ?> </div>
                <?php endif ;?>
                <!--box-box-->
                <div class="box">
                    <h2>DROP something here</h2>
                    <form action="home.php" method="post">
                        <textarea name="content" maxlength="2000" placeholder="paste a link,a note,a deadline,an invoice..."></textarea>
                        <button type="submit" name="drop" class="dbtn">DROP it</button>
                    </form>
                </div>
                <!--approval-->
                <h3 class="title">
                    waiting for your approval
                    do you want me to save it?
                    <span class="count"><?= count($pending); ?></span>
                </h3>
                <?php if(count($pending) === 0): ?>
                    <p class="empty">Nothing waiting.DROP something above.</p>
                    <?php endif ; ?>
                <?php foreach($pending as $p): ?>
                    <form class="card-proposal" action="home.php" method="post">
                        <input type="hidden" name="id" value="<?= (int) $p['id']; ?>">
                        <label>Task</label>
                        <input type="text" name="title" value="<?= htmlspecialchars($p['title']); ?>" required>
                        <label>Date(optional)</label>
                        <input type="date" name="due_date" value="<?= htmlspecialchars($p['due_date'] ?? ''); ?>">
                        <div class="proposal-buttons">
                            <button type="submit" name="approve" class="btn-approve">Approve</button>
                            <button type="submit" name="dismiss" class="btn-dismiss" formnovalidate>Dismiss</button>
                        </div>
                    </form>
                <?php endforeach ; ?>
                <!--yessss to task-->
                <h3 class="title">
                    My tasks
                    <span class="count"><?= count($tasks); ?></span>
                </h3>
                <?php if(count($tasks) === 0): ?>
                    <p class="empty">No tasks yet.Approved proposals show up here.</p>
                <?php endif ; ?>
                <?php foreach ($tasks as $t): ?>
                    <div class="card-task <?= $t['done'] ? 'done' : ''; ?>">
                        <div>
                            <div class="task-title">
                                <?= htmlspecialchars($t['title']); ?>
                            </div>
                            <div class="task-date">
                                <?= $t['due_date'] ? htmlspecialchars($t['due_date']) : 'No date'; ?>
                            </div>
                        </div>
                        <!-- the done button -->
                        <?php if (!$t['done']): ?>
                            <form action="home.php" method="post">
                                <input type="hidden" name="id" value="<?= (int) $t['id']; ?>">
                                <button type="submit" name="done" class="btn-small">Done</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
        </div>
    </body>
</html>