<?php
require 'db.php';

/* ---------------------------
   GAME SETTINGS
---------------------------- */
const XP_EASY   = 10;
const XP_NORMAL = 25;
const XP_HARD   = 50;

function xpForDifficulty($d) {
  return match($d) {
    'Easy' => XP_EASY,
    'Normal' => XP_NORMAL,
    'Hard' => XP_HARD,
    default => XP_NORMAL,
  };
}

function levelFromXP($xp) {
  // level 1 start at 0 xp; each level needs 100 xp flat (sederhana)
  $level = intdiv(max(0, (int)$xp), 100) + 1;
  $curr  = (int)$xp % 100;
  return [$level, $curr];
}

/* ---------------------------
   CREATE TABLES (idempotent)
   Biar aman saat pertama run
---------------------------- */
$pdo->exec("
CREATE TABLE IF NOT EXISTS users_profile (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nickname VARCHAR(100) NOT NULL,
  total_xp INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS quests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  difficulty ENUM('Easy','Normal','Hard') NOT NULL DEFAULT 'Normal',
  category VARCHAR(60) DEFAULT NULL,
  due_date DATE DEFAULT NULL,
  notes TEXT,
  done TINYINT(1) NOT NULL DEFAULT 0,
  earned_xp INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

/* ---------------------------
   ENSURE SINGLE PROFILE ROW
---------------------------- */
$profile = $pdo->query("SELECT * FROM users_profile LIMIT 1")->fetch();
if (!$profile) {
  $stmt = $pdo->prepare("INSERT INTO users_profile (nickname,total_xp) VALUES (?,?)");
  $stmt->execute(['Rookie', 0]);
  $profile = $pdo->query("SELECT * FROM users_profile LIMIT 1")->fetch();
}

/* ---------------------------
   HANDLE ACTIONS
---------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Add quest
  if (isset($_POST['action']) && $_POST['action'] === 'add') {
    $title = trim($_POST['title'] ?? '');
    $difficulty = $_POST['difficulty'] ?? 'Normal';
    $category = trim($_POST['category'] ?? '');
    $due_date = trim($_POST['due_date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if ($title !== '') {
      $stmt = $pdo->prepare("INSERT INTO quests (title,difficulty,category,due_date,notes) VALUES (?,?,?,?,?)");
      $stmt->execute([$title, $difficulty, $category ?: null, $due_date ?: null, $notes ?: null]);
    }
    header("Location: index.php");
    exit;
  }

  // Toggle done
  if (isset($_POST['action']) && $_POST['action'] === 'toggle' && isset($_POST['id'])) {
    $id = (int)$_POST['id'];

    $q = $pdo->prepare("SELECT id, done, difficulty, earned_xp FROM quests WHERE id=?");
    $q->execute([$id]);
    if ($row = $q->fetch()) {
      if ((int)$row['done'] === 0) {
        // Mark done -> award XP
        $xp = xpForDifficulty($row['difficulty']);
        $pdo->prepare("UPDATE quests SET done=1, earned_xp=? WHERE id=?")->execute([$xp, $id]);
        $pdo->prepare("UPDATE users_profile SET total_xp = total_xp + ? WHERE id=?")->execute([$xp, $profile['id']]);
      } else {
        // Uncheck -> revoke XP previously earned
        $xp = (int)$row['earned_xp'];
        $pdo->prepare("UPDATE quests SET done=0, earned_xp=0 WHERE id=?")->execute([$id]);
        $pdo->prepare("UPDATE users_profile SET total_xp = GREATEST(0, total_xp - ?) WHERE id=?")->execute([$xp, $profile['id']]);
      }
    }
    header("Location: index.php");
    exit;
  }

  // Delete
  if (isset($_POST['action']) && $_POST['action'] === 'delete' && isset($_POST['id'])) {
    $id = (int)$_POST['id'];
    // if deleting completed quest, roll back xp
    $q = $pdo->prepare("SELECT done, earned_xp FROM quests WHERE id=?");
    $q->execute([$id]);
    if ($row = $q->fetch()) {
      if ((int)$row['done'] === 1 && (int)$row['earned_xp'] > 0) {
        $pdo->prepare("UPDATE users_profile SET total_xp = GREATEST(0, total_xp - ?) WHERE id=?")
            ->execute([(int)$row['earned_xp'], $profile['id']]);
      }
    }
    $pdo->prepare("DELETE FROM quests WHERE id=?")->execute([$id]);
    header("Location: index.php");
    exit;
  }

  // Update nickname
  if (isset($_POST['action']) && $_POST['action'] === 'rename') {
    $nick = trim($_POST['nickname'] ?? '');
    if ($nick !== '') {
      $pdo->prepare("UPDATE users_profile SET nickname=? WHERE id=?")->execute([$nick, $profile['id']]);
    }
    header("Location: index.php");
    exit;
  }
}

/* ---------------------------
   FILTERS & FETCH
---------------------------- */
$where = [];
$params = [];

if (!empty($_GET['status']) && in_array($_GET['status'], ['open','done'])) {
  if ($_GET['status'] === 'open') { $where[] = "done=0"; }
  if ($_GET['status'] === 'done') { $where[] = "done=1"; }
}
if (!empty($_GET['difficulty']) && in_array($_GET['difficulty'], ['Easy','Normal','Hard'])) {
  $where[] = "difficulty = ?";
  $params[] = $_GET['difficulty'];
}
if (!empty($_GET['q'])) {
  $where[] = "(title LIKE ? OR category LIKE ? OR notes LIKE ?)";
  $s = '%'.$_GET['q'].'%';
  array_push($params, $s, $s, $s);
}

$sql = "SELECT * FROM quests";
if ($where) $sql .= " WHERE ".implode(" AND ", $where);
$sql .= " ORDER BY done ASC, due_date IS NULL ASC, due_date ASC, created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$quests = $stmt->fetchAll();

$profile = $pdo->query("SELECT * FROM users_profile LIMIT 1")->fetch();
[$level, $xpInLevel] = levelFromXP($profile['total_xp']);
$progress = ($xpInLevel / 100) * 100;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>🎮 Quest Log — Game To-Do</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    /* ---- THEME: dark + neon ---- */
    :root{
      --bg: #0c0f14;
      --panel: #141923;
      --panel-2:#1a2130;
      --text: #e7ecf3;
      --muted:#9fb0c6;
      --accent: #7c4dff;   /* neon purple */
      --accent-2:#00e5ff;  /* neon cyan */
      --danger:#ff5370;
      --ok:#00d47e;
      --gold:#ffcf59;
      --border:#263042;
      --chip:#212a39;
    }
    *{box-sizing:border-box}
    body{
      margin:0; padding:24px;
      background: radial-gradient(1200px 600px at 20% -10%, rgba(124,77,255,.15), transparent 60%),
                  radial-gradient(900px 500px at 100% 0%, rgba(0,229,255,.10), transparent 50%),
                  var(--bg);
      color:var(--text);
      font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Inter, Arial, "Noto Sans", "Helvetica Neue", "Apple Color Emoji", "Segoe UI Emoji";
    }
    .container{max-width:1100px;margin:0 auto}
    .header{
      display:flex;gap:16px;align-items:center;justify-content:space-between;margin-bottom:20px
    }
    .brand{
      display:flex;align-items:center;gap:12px
    }
    .logo{
      width:42px;height:42px;border-radius:12px;background:
        linear-gradient(135deg,var(--accent),var(--accent-2));
      box-shadow:0 8px 30px rgba(124,77,255,.35), inset 0 0 22px rgba(255,255,255,.2);
    }
    .title{font-size:22px;font-weight:800;letter-spacing:.3px}
    .panel{
      background:linear-gradient(180deg,var(--panel),var(--panel-2));
      border:1px solid var(--border);border-radius:16px;padding:18px;
      box-shadow:0 10px 30px rgba(0,0,0,.4);
    }
    .grid{display:grid;grid-template-columns:1.4fr .8fr;gap:16px}
    @media (max-width:900px){.grid{grid-template-columns:1fr}}
    .row{display:flex;gap:10px;flex-wrap:wrap}
    input,select,textarea{
      background:#0e1420;border:1px solid #1f2a3b;color:var(--text);
      padding:10px 12px;border-radius:12px;outline:none;min-width:0
    }
    input:focus,select:focus,textarea:focus{border-color:var(--accent)}
    button{
      background:linear-gradient(135deg,var(--accent),var(--accent-2));
      color:#0b0e13;border:none;padding:10px 14px;border-radius:12px;font-weight:800;cursor:pointer
    }
    button.secondary{
      background:#1b2434;color:var(--text);border:1px solid var(--border)
    }
    .chips{display:flex;gap:8px;flex-wrap:wrap}
    .chip{
      background:var(--chip);border:1px solid var(--border);padding:6px 10px;border-radius:999px;
      font-size:12px;color:var(--muted)
    }
    .progress{
      height:12px;background:#0e1420;border:1px solid #1e2a3b;border-radius:999px;overflow:hidden
    }
    .progress>div{
      height:100%;background:linear-gradient(90deg,var(--accent),var(--accent-2));
      width:0;transition:width .5s ease
    }
    table{width:100%;border-collapse:separate;border-spacing:0 10px}
    th{color:var(--muted);font-weight:600;text-align:left;padding:0 8px 6px}
    .q{
      display:grid;grid-template-columns: 28px 1.3fr .8fr .7fr .9fr .7fr 130px;gap:12px;
      align-items:center;background:var(--panel);border:1px solid var(--border);padding:12px;border-radius:12px
    }
    .q.done{opacity:.6}
    .q .title{font-weight:700}
    .badge{padding:6px 10px;border-radius:999px;border:1px solid var(--border);background:var(--chip);font-size:12px}
    .badge.hard{border-color:#53203a;background:#2a1520;color:#ff7da1}
    .badge.normal{border-color:#2a374b;background:#182233;color:#7ec8ff}
    .badge.easy{border-color:#214635;background:#12261d;color:#77f1b3}
    .act{display:flex;gap:8px}
    .linkLike{background:transparent;border:1px solid var(--border);color:var(--text);padding:7px 10px;border-radius:10px;cursor:pointer}
    .danger{border-color:#55202a;color:#ff8ea1}
    .ok{border-color:#1f3c32;color:#84f8bd}
    .muted{color:var(--muted)}
    a{text-decoration:none;color:inherit}
    .searchRow{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px}
    small{color:var(--muted)}
  </style>
</head>
<body>
<div class="container">

  <div class="header">
    <div class="brand">
      <div class="logo"></div>
      <div>
        <div class="title">Quest Log</div>
        <small class="muted">To-Do unik bertema game — selesaikan quest, raih XP & naik level 🎯</small>
      </div>
    </div>

    <form class="panel" method="post" style="display:flex;gap:10px;align-items:center">
      <input type="hidden" name="action" value="rename">
      <span class="muted">Nickname:</span>
      <input type="text" name="nickname" value="<?= htmlspecialchars($profile['nickname']) ?>" placeholder="Nickname">
      <button type="submit" class="secondary">Save</button>
    </form>
  </div>

  <!-- PROFILE / LEVEL CARD -->
  <div class="panel" style="margin-bottom:16px">
    <div class="row" style="justify-content:space-between;align-items:center">
      <div>
        <div style="font-weight:800;font-size:18px"><?= htmlspecialchars($profile['nickname']) ?> — Level <?= $level ?></div>
        <div class="chips" style="margin-top:6px">
          <div class="chip">Total XP: <b style="margin-left:6px;color:var(--gold)"><?= (int)$profile['total_xp'] ?></b></div>
          <div class="chip">Target: 100 XP / level</div>
        </div>
      </div>
      <div style="min-width:260px">
        <div class="progress"><div style="width: <?= number_format($progress,2,'.','') ?>%"></div></div>
        <small class="muted">Progress Level: <?= (int)$xpInLevel ?> / 100</small>
      </div>
    </div>
  </div>

  <div class="grid">
    <!-- ADD QUEST -->
    <div class="panel">
      <div style="font-weight:800;margin-bottom:10px">Tambah Quest Baru</div>
      <form method="post">
        <input type="hidden" name="action" value="add">
        <div class="row">
          <input name="title" placeholder="Judul quest (cth: Kalahkan boss laporan praktikum)" required style="flex:1">
        </div>
        <div class="row">
          <select name="difficulty">
            <option>Normal</option>
            <option>Easy</option>
            <option>Hard</option>
          </select>
          <input name="category" placeholder="Kategori (cth: Kampus, Dev, Rumah)">
          <input type="date" name="due_date" placeholder="Jatuh tempo">
        </div>
        <div class="row">
          <textarea name="notes" rows="3" placeholder="Catatan singkat, strategi, checklist…"
            style="width:100%"></textarea>
        </div>
        <div class="row" style="justify-content:flex-end">
          <button type="submit">+ Add Quest</button>
        </div>
        <div class="chips" style="margin-top:10px">
          <div class="chip">XP Easy: <?= XP_EASY ?></div>
          <div class="chip">XP Normal: <?= XP_NORMAL ?></div>
          <div class="chip">XP Hard: <?= XP_HARD ?></div>
        </div>
      </form>
    </div>

    <!-- FILTERS / SEARCH -->
    <div class="panel">
      <div style="font-weight:800;margin-bottom:10px">Filter & Pencarian</div>
      <form class="searchRow" method="get">
        <select name="status">
          <option value="">Semua status</option>
          <option value="open"  <?= (($_GET['status'] ?? '')==='open')  ? 'selected':'' ?>>Belum selesai</option>
          <option value="done"  <?= (($_GET['status'] ?? '')==='done')  ? 'selected':'' ?>>Selesai</option>
        </select>
        <select name="difficulty">
          <option value="">Semua tingkat</option>
          <option <?= (($_GET['difficulty'] ?? '')==='Easy')?'selected':'' ?>>Easy</option>
          <option <?= (($_GET['difficulty'] ?? '')==='Normal')?'selected':'' ?>>Normal</option>
          <option <?= (($_GET['difficulty'] ?? '')==='Hard')?'selected':'' ?>>Hard</option>
        </select>
        <input name="q" placeholder="Cari judul/kategori/catatan…" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>" style="flex:1">
        <button type="submit" class="secondary">Terapkan</button>
        <a href="index.php"><button type="button" class="secondary">Reset</button></a>
      </form>
    </div>
  </div>

  <!-- QUEST LIST -->
  <div class="panel" style="margin-top:16px">
    <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:8px">
      <div style="font-weight:800">Daftar Quest</div>
      <small class="muted">Klik “Complete” untuk klaim/rollback XP</small>
    </div>

    <?php if (!$quests): ?>
      <div class="q"><div></div><div class="muted">Belum ada quest. Tambahkan di panel kiri ya.</div></div>
    <?php else: ?>
      <div style="display:grid;gap:10px">
        <div class="row muted" style="gap:12px;padding:0 6px">
          <div style="width:28px">#</div>
          <div style="flex:1">Quest</div>
          <div style="width:120px">Difficulty</div>
          <div style="width:120px">Kategori</div>
          <div style="width:150px">Due</div>
          <div style="width:100px">XP</div>
          <div style="width:130px">Aksi</div>
        </div>
        <?php foreach ($quests as $i => $q): ?>
          <div class="q <?= $q['done'] ? 'done':'' ?>">
            <div class="muted"><?= $i+1 ?></div>
            <div class="title"><?= htmlspecialchars($q['title']) ?></div>

            <div>
              <?php
                $badgeClass = $q['difficulty']==='Hard'?'hard':($q['difficulty']==='Easy'?'easy':'normal');
              ?>
              <span class="badge <?= $badgeClass ?>"><?= $q['difficulty'] ?></span>
            </div>

            <div class="muted"><?= $q['category'] ? htmlspecialchars($q['category']) : '—' ?></div>

            <div class="muted">
              <?= $q['due_date'] ? htmlspecialchars(date('d M Y', strtotime($q['due_date']))) : '—' ?>
            </div>

            <div class="muted">
              <?php if ($q['done']): ?>
                +<?= (int)$q['earned_xp'] ?> XP
              <?php else: ?>
                +<?= xpForDifficulty($q['difficulty']) ?> XP
              <?php endif; ?>
            </div>

            <div class="act">
              <form method="post" onsubmit="return confirmToggle()" style="display:inline">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= $q['id'] ?>">
                <button class="linkLike ok"><?= $q['done'] ? 'Undo' : 'Complete' ?></button>
              </form>
              <form method="post" onsubmit="return confirm('Hapus quest ini?')" style="display:inline">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $q['id'] ?>">
                <button class="linkLike danger">Delete</button>
              </form>
            </div>

            <?php if (!empty($q['notes'])): ?>
              <div style="grid-column: 1 / -1; margin-top:4px" class="muted">
                <small>Notes: <?= nl2br(htmlspecialchars($q['notes'])) ?></small>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  </div>

  <div style="margin:18px 0" class="chips">
    <div class="chip">Tip: tandai quest Hard untuk XP lebih tinggi</div>
    <div class="chip">Progress bar isi ulang setiap level (100 XP)</div>
  </div>

</div>

<script>
  function confirmToggle(){
    return true; // set ke confirm('Yakin toggle status quest?') kalau mau
  }
</script>
</body>
</html>
