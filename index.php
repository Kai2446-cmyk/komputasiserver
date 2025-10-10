<?php
require 'db.php';

/* ===== GAME SETTINGS ===== */
const XP_EASY   = 10;
const XP_NORMAL = 25;
const XP_HARD   = 50;

function xpForDifficulty($d){
  return match($d){
    'Easy'=>XP_EASY,'Normal'=>XP_NORMAL,'Hard'=>XP_HARD,default=>XP_NORMAL,
  };
}
function levelFromXP($xp){
  $level = intdiv(max(0,(int)$xp),100)+1;
  $curr  = (int)$xp % 100;
  return [$level,$curr];
}

/* ===== AUTO CREATE TABLES ===== */
$pdo->exec("
CREATE TABLE IF NOT EXISTS users_profile(
  id INT AUTO_INCREMENT PRIMARY KEY,
  nickname VARCHAR(100) NOT NULL,
  total_xp INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");
$pdo->exec("
CREATE TABLE IF NOT EXISTS quests(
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

/* ===== PROFILE SEED ===== */
$profile = $pdo->query("SELECT * FROM users_profile LIMIT 1")->fetch();
if(!$profile){
  $pdo->prepare("INSERT INTO users_profile(nickname,total_xp) VALUES(?,?)")->execute(['Rookie',0]);
  $profile = $pdo->query("SELECT * FROM users_profile LIMIT 1")->fetch();
}

/* ===== ACTIONS ===== */
if($_SERVER['REQUEST_METHOD']==='POST'){
  $act = $_POST['action'] ?? '';
  if($act==='add'){
    $title = trim($_POST['title']??'');
    if($title!==''){
      $pdo->prepare("INSERT INTO quests(title,difficulty,category,due_date,notes) VALUES(?,?,?,?,?)")
          ->execute([
            $title,
            $_POST['difficulty']??'Normal',
            trim($_POST['category']??'') ?: null,
            trim($_POST['due_date']??'') ?: null,
            trim($_POST['notes']??'') ?: null,
          ]);
    }
    header('Location: index.php'); exit;
  }

  if($act==='toggle' && isset($_POST['id'])){
    $id=(int)$_POST['id'];
    $q=$pdo->prepare("SELECT done,difficulty,earned_xp FROM quests WHERE id=?"); $q->execute([$id]);
    if($row=$q->fetch()){
      if((int)$row['done']===0){
        $xp=xpForDifficulty($row['difficulty']);
        $pdo->prepare("UPDATE quests SET done=1,earned_xp=? WHERE id=?")->execute([$xp,$id]);
        $pdo->prepare("UPDATE users_profile SET total_xp=total_xp+? WHERE id=?")->execute([$xp,$profile['id']]);
      }else{
        $xp=(int)$row['earned_xp'];
        $pdo->prepare("UPDATE quests SET done=0,earned_xp=0 WHERE id=?")->execute([$id]);
        $pdo->prepare("UPDATE users_profile SET total_xp=GREATEST(0,total_xp-?) WHERE id=?")->execute([$xp,$profile['id']]);
      }
    }
    header('Location: index.php'); exit;
  }

  if($act==='delete' && isset($_POST['id'])){
    $id=(int)$_POST['id'];
    $q=$pdo->prepare("SELECT done,earned_xp FROM quests WHERE id=?"); $q->execute([$id]);
    if($row=$q->fetch() && (int)$row['done']===1 && (int)$row['earned_xp']>0){
      $pdo->prepare("UPDATE users_profile SET total_xp=GREATEST(0,total_xp-?) WHERE id=?")
          ->execute([(int)$row['earned_xp'],$profile['id']]);
    }
    $pdo->prepare("DELETE FROM quests WHERE id=?")->execute([$id]);
    header('Location: index.php'); exit;
  }

  if($act==='rename'){
    $nick=trim($_POST['nickname']??'');
    if($nick!==''){ $pdo->prepare("UPDATE users_profile SET nickname=? WHERE id=?")->execute([$nick,$profile['id']]); }
    header('Location: index.php'); exit;
  }
}

/* ===== FILTER & FETCH ===== */
$where=[];$params=[];
if(!empty($_GET['status']) && in_array($_GET['status'],['open','done'])){
  $where[] = $_GET['status']==='open' ? "done=0" : "done=1";
}
if(!empty($_GET['difficulty']) && in_array($_GET['difficulty'],['Easy','Normal','Hard'])){
  $where[]="difficulty=?"; $params[]=$_GET['difficulty'];
}
if(!empty($_GET['q'])){
  $where[]="(title LIKE ? OR category LIKE ? OR notes LIKE ?)";
  $s='%'.$_GET['q'].'%'; array_push($params,$s,$s,$s);
}
$sql="SELECT * FROM quests".($where ? " WHERE ".implode(" AND ",$where) : "");
$sql.=" ORDER BY done ASC, due_date IS NULL ASC, due_date ASC, created_at DESC";
$stmt=$pdo->prepare($sql); $stmt->execute($params); $quests=$stmt->fetchAll();

$profile=$pdo->query("SELECT * FROM users_profile LIMIT 1")->fetch();
[$level,$xpInLevel]=levelFromXP($profile['total_xp']); $progress=($xpInLevel/100)*100;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>🎮 Quest Log — Game To-Do</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
:root{
  --bg:#0c0f14; --panel:#141923; --panel2:#1a2130; --text:#e7ecf3; --muted:#9fb0c6;
  --accent:#7c4dff; --accent2:#00e5ff; --danger:#ff6b81; --ok:#20e3a2; --gold:#ffcf59;
  --border:#263042; --chip:#212a39;
}
*{box-sizing:border-box} body{margin:0;padding:24px;background:
  radial-gradient(1200px 600px at 20% -10%,rgba(124,77,255,.15),transparent 60%),
  radial-gradient(900px 500px at 100% 0%,rgba(0,229,255,.10),transparent 50%),var(--bg);
  color:var(--text); font-family:Inter,ui-sans-serif,system-ui,Segoe UI,Roboto,Arial;}
.container{max-width:1100px;margin:0 auto}
.header{display:flex;gap:16px;align-items:center;justify-content:space-between;margin-bottom:20px}
.brand{display:flex;gap:12px;align-items:center}
.logo{width:42px;height:42px;border-radius:12px;background:linear-gradient(135deg,var(--accent),var(--accent2));
  box-shadow:0 8px 30px rgba(124,77,255,.35),inset 0 0 22px rgba(255,255,255,.2);}
.title{font-size:22px;font-weight:800;letter-spacing:.3px}
.panel{background:linear-gradient(180deg,var(--panel),var(--panel2)); border:1px solid var(--border);
  border-radius:16px;padding:18px; box-shadow:0 10px 30px rgba(0,0,0,.4);}
.grid{display:grid;grid-template-columns:1.4fr .8fr;gap:16px}
@media(max-width:900px){.grid{grid-template-columns:1fr}}
.row{display:flex;gap:10px;flex-wrap:wrap}
input,select,textarea{background:#0e1420;border:1px solid #1f2a3b;color:var(--text);
  padding:10px 12px;border-radius:12px;outline:none;min-width:0}
input:focus,select:focus,textarea:focus{border-color:var(--accent)}
button{cursor:pointer}
.btn{border:1px solid var(--border); background:#1b2434; color:var(--text);
  padding:8px 14px; border-radius:999px; font-weight:700; line-height:1}
.btn-primary{border:none;background:linear-gradient(135deg,var(--accent),var(--accent2)); color:#0b0e13}
.btn-ok{background:#11261d;border:1px solid #1f3c32;color:var(--ok)}
.btn-danger{background:#2a1519;border:1px solid #5c2831;color:var(--danger)}
.btn-sm{padding:7px 12px;font-size:13px}
.chips{display:flex;gap:8px;flex-wrap:wrap}
.chip{background:var(--chip);border:1px solid var(--border);padding:6px 10px;border-radius:999px;font-size:12px;color:var(--muted)}
.progress{height:12px;background:#0e1420;border:1px solid #1e2a3b;border-radius:999px;overflow:hidden}
.progress>div{height:100%;background:linear-gradient(90deg,var(--accent),var(--accent2));width:0;transition:width .5s ease}
.muted{color:var(--muted)} small{color:var(--muted)}
/* ===== Quest list ===== */
.headRow{display:grid;grid-template-columns:40px 1.5fr 120px 130px 130px 90px 1fr; gap:12px; padding:0 6px}
.q{display:grid;grid-template-columns:40px 1.5fr 120px 130px 130px 90px 1fr; gap:12px;
   align-items:center;background:var(--panel); border:1px solid var(--border); padding:12px; border-radius:12px}
.q.done{opacity:.65}
.q .ttl{font-weight:800}
.badge{padding:6px 10px;border-radius:999px;border:1px solid var(--border);background:var(--chip);font-size:12px}
.badge.hard{border-color:#53203a;background:#2a1520;color:#ff7da1}
.badge.normal{border-color:#2a374b;background:#182233;color:#7ec8ff}
.badge.easy{border-color:#214635;background:#12261d;color:#77f1b3}
/* Aksi selalu rata kanan & tidak nabrak */
.act{justify-self:end; display:flex; gap:8px; align-items:center}
.act form{display:inline}
@media(max-width:820px){
  .headRow, .q{grid-template-columns: 32px 1fr 100px 1fr;}
  .q > :nth-child(3), .q > :nth-child(4), .q > :nth-child(5), .q > :nth-child(6){display:none}
  .act{grid-column: 1 / -1; justify-self:stretch; justify-content:flex-end}
}
a{text-decoration:none;color:inherit}
.searchRow{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px}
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
      <button type="submit" class="btn btn-sm">Save</button>
    </form>
  </div>

  <!-- PROFILE -->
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
            <option>Normal</option><option>Easy</option><option>Hard</option>
          </select>
          <input name="category" placeholder="Kategori (cth: Kampus, Dev, Rumah)">
          <input type="date" name="due_date" placeholder="Jatuh tempo">
        </div>
        <div class="row">
          <textarea name="notes" rows="3" placeholder="Catatan singkat, strategi, checklist…" style="width:100%"></textarea>
        </div>
        <div class="row" style="justify-content:flex-end">
          <button type="submit" class="btn btn-primary">+ Add Quest</button>
        </div>
        <div class="chips" style="margin-top:10px">
          <div class="chip">XP Easy: <?= XP_EASY ?></div>
          <div class="chip">XP Normal: <?= XP_NORMAL ?></div>
          <div class="chip">XP Hard: <?= XP_HARD ?></div>
        </div>
      </form>
    </div>

    <!-- FILTERS -->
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
        <button type="submit" class="btn btn-sm">Terapkan</button>
        <button type="button" class="btn btn-sm"
                onclick="location.href='index.php'">Reset</button>
      </form>
    </div>
  </div>

  <!-- LIST -->
  <div class="panel" style="margin-top:16px">
    <div class="row" style="justify-content:space-between;align-items:center;margin-bottom:8px">
      <div style="font-weight:800">Daftar Quest</div>
      <small class="muted">Klik “Complete” untuk klaim/rollback XP</small>
    </div>

    <?php if(!$quests): ?>
      <div class="q"><div></div><div class="muted">Belum ada quest. Tambahkan di panel kiri ya.</div></div>
    <?php else: ?>
      <div class="headRow muted">
        <div>#</div><div>Quest</div><div>Difficulty</div><div>Kategori</div><div>Due</div><div>XP</div><div style="text-align:right">Aksi</div>
      </div>
      <div style="display:grid;gap:10px;margin-top:6px">
      <?php foreach($quests as $i=>$q): ?>
        <?php $badge = $q['difficulty']==='Hard'?'hard':($q['difficulty']==='Easy'?'easy':'normal'); ?>
        <div class="q <?= $q['done']?'done':'' ?>">
          <div class="muted"><?= $i+1 ?></div>
          <div class="ttl"><?= htmlspecialchars($q['title']) ?></div>
          <div><span class="badge <?= $badge ?>"><?= $q['difficulty'] ?></span></div>
          <div class="muted"><?= $q['category'] ? htmlspecialchars($q['category']) : '—' ?></div>
          <div class="muted"><?= $q['due_date'] ? htmlspecialchars(date('d M Y',strtotime($q['due_date']))) : '—' ?></div>
          <div class="muted">
            <?php if($q['done']): ?>+<?= (int)$q['earned_xp'] ?> XP<?php else: ?>+<?= xpForDifficulty($q['difficulty']) ?> XP<?php endif; ?>
          </div>

          <div class="act">
            <form method="post">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= $q['id'] ?>">
              <button class="btn btn-sm btn-ok"><?= $q['done'] ? 'Undo' : 'Complete' ?></button>
            </form>
            <form method="post" onsubmit="return confirm('Hapus quest ini?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= $q['id'] ?>">
              <button class="btn btn-sm btn-danger">Delete</button>
            </form>
          </div>

          <?php if(!empty($q['notes'])): ?>
            <div style="grid-column:1/-1;margin-top:4px" class="muted"><small>Notes: <?= nl2br(htmlspecialchars($q['notes'])) ?></small></div>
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
<script>/* placeholder */</script>
</body>
</html>
