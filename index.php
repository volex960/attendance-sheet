<?php
declare(strict_types=1);
// كشف حضور — تخزين JSON بدون قاعدة بيانات
$dir = __DIR__ . '/data';
$file = $dir . '/attendance.json';
$notice = '';
if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
$writable = is_dir($dir) && is_writable($dir);
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function load_db(string $file): array {
    if (!is_file($file)) return ['students' => [], 'records' => []];
    $d = json_decode((string)file_get_contents($file), true);
    if (!is_array($d)) return ['students' => [], 'records' => []];
    return ['students' => $d['students'] ?? [], 'records' => $d['records'] ?? []];
}
function save_db(string $file, array $db): bool {
    return file_put_contents($file, json_encode($db, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false;
}
$db = load_db($file);
$action = (string)($_POST['action'] ?? '');

if ($action !== '' && !$writable) {
    $notice = 'مجلد data مش قابل للكتابة — اعمل chmod 775 على المجلد.';
} elseif ($action === 'add') {
    $lines = preg_split('/\r\n|\r|\n/', (string)($_POST['names'] ?? ''));
    $added = 0;
    foreach ($lines as $line) {
        $n = trim($line);
        if ($n === '') continue;
        $exists = false;
        foreach ($db['students'] as $s) { if ($s['name'] === $n) { $exists = true; break; } }
        if (!$exists) { $db['students'][] = ['id' => 's' . (count($db['students']) + 1) . substr((string)time(), -4), 'name' => $n]; $added++; }
    }
    if ($added) { save_db($file, $db); $notice = 'تمت إضافة ' . $added . ' طالب.'; }
    else { $notice = 'مفيش أسماء جديدة اتضافت.'; }
    $db = load_db($file);
} elseif ($action === 'mark') {
    $date = (string)($_POST['date'] ?? date('Y-m-d'));
    $present = $_POST['present'] ?? [];
    if (!is_array($present)) $present = [];
    $row = [];
    foreach ($db['students'] as $s) {
        $row[$s['id']] = in_array($s['id'], $present, true) ? 'present' : 'absent';
    }
    $db['records'][$date] = $row;
    save_db($file, $db);
    $notice = 'تم تسجيل حضور يوم ' . $date . '.';
} elseif ($action === 'remove') {
    $id = (string)($_POST['id'] ?? '');
    $db['students'] = array_values(array_filter($db['students'], fn($s) => $s['id'] !== $id));
    foreach ($db['records'] as $d => $row) { unset($db['records'][$d][$id]); }
    save_db($file, $db);
    $notice = 'تم حذف الطالب.';
    $db = load_db($file);
}

$date = (string)($_POST['date'] ?? $_GET['date'] ?? date('Y-m-d'));
$month = substr($date, 0, 7);
$summary = [];
foreach ($db['students'] as $s) {
    $p = 0; $a = 0;
    foreach ($db['records'] as $d => $row) {
        if (substr((string)$d, 0, 7) !== $month) continue;
        if (($row[$s['id']] ?? '') === 'present') $p++; elseif (($row[$s['id']] ?? '') === 'absent') $a++;
    }
    $summary[$s['id']] = ['p' => $p, 'a' => $a, 'pct' => ($p + $a) ? (int)round($p * 100 / ($p + $a)) : 0];
}
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance-' . $month . '.csv"');
    echo "\xEF\xBB\xBF";
    echo "الطالب,حضور,غياب,النسبة\n";
    foreach ($db['students'] as $s) {
        $r = $summary[$s['id']];
        echo '"' . str_replace('"', '""', $s['name']) . '",' . $r['p'] . ',' . $r['a'] . ',' . $r['pct'] . "%\n";
    }
    exit;
}
$todayRow = $db['records'][$date] ?? [];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>كشف حضور — VIZORA</title>
<style>
:root{--bg:#f5f6fa;--card:#fff;--ink:#1a2130;--muted:#606b7d;--accent:#2b4a8b;--line:#e3e7ef;--bad:#b0402a}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:"Segoe UI",Tahoma,Arial,sans-serif;line-height:1.7}
.wrap{max-width:920px;margin:0 auto;padding:24px 16px 60px}
h1{font-size:1.45rem;margin:0 0 4px}
.sub{color:var(--muted);margin:0 0 18px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:18px;margin-bottom:16px}
label{display:block;font-size:.86rem;color:var(--muted);margin-bottom:4px}
input,textarea,button{font:inherit}
input,textarea{width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:9px;background:#fff}
textarea{min-height:90px;resize:vertical}
button{cursor:pointer;border:0;border-radius:9px;padding:10px 15px;background:var(--accent);color:#fff;font-weight:600}
button.mini{padding:4px 9px;font-size:.82rem;background:#eef1f8;color:var(--accent)}
button.danger{background:#fbeae6;color:var(--bad)}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
table{width:100%;border-collapse:collapse}
th,td{text-align:right;padding:8px 6px;border-bottom:1px solid var(--line);font-size:.93rem}
th{color:var(--muted);font-size:.82rem}
.notice{background:#eef1f8;border:1px solid var(--line);border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:.92rem}
.pct{font-weight:700}
.pct.low{color:var(--bad)}
.empty{color:var(--muted)}
a.btn{display:inline-block;text-decoration:none;background:#eef1f8;color:var(--accent);border-radius:9px;padding:9px 14px;font-size:.9rem;font-weight:600}
.chk{display:flex;align-items:center;gap:6px;font-size:.9rem}
.chk input{width:auto}
@media(max-width:700px){.grid2{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <h1>كشف حضور</h1>
  <p class="sub">سجّل حضور الطلاب يوم بيوم، وشوف نسبة الحضور الشهرية لكل طالب، ونزّل كشف CSV.</p>

  <?php if ($notice !== ''): ?><div class="notice"><?= h($notice) ?></div><?php endif; ?>
  <?php if (!$writable): ?><div class="notice">تنبيه: مجلد data مش قابل للكتابة، فمش هيتم حفظ أي بيانات.</div><?php endif; ?>

  <div class="grid2">
    <div class="card">
      <form method="post">
        <input type="hidden" name="action" value="add">
        <label for="names">أسماء الطلاب (اسم في كل سطر)</label>
        <textarea id="names" name="names" placeholder="أحمد محمد&#10;سارة علي&#10;محمود حسن"></textarea>
        <div style="margin-top:10px"><button type="submit">إضافة الأسماء</button></div>
      </form>
    </div>
    <div class="card">
      <form method="post">
        <input type="hidden" name="action" value="mark">
        <label for="date">تاريخ اليوم الدراسي</label>
        <input id="date" name="date" type="date" value="<?= h($date) ?>">
        <div style="margin-top:10px"><button type="submit">تسجيل الحضور</button></div>
        <p class="empty" style="font-size:.85rem">حدد الطلاب الحاضرين تحت، والباقي يتسجل غياب.</p>
      </form>
    </div>
  </div>

  <div class="card">
    <?php if (!$db['students']): ?>
      <p class="empty">مفيش طلاب. ضيف الأسماء الأول.</p>
    <?php else: ?>
      <form method="post">
        <input type="hidden" name="action" value="mark">
        <input type="hidden" name="date" value="<?= h($date) ?>">
        <table>
          <thead><tr><th>الطالب</th><th>حاضر في <?= h($date) ?></th><th>حضور الشهر</th><th>غياب</th><th>النسبة</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($db['students'] as $s): $r = $summary[$s['id']]; $isP = ($todayRow[$s['id']] ?? '') === 'present'; ?>
            <tr>
              <td><?= h($s['name']) ?></td>
              <td><label class="chk"><input type="checkbox" name="present[]" value="<?= h($s['id']) ?>" <?= $isP ? 'checked' : '' ?>> حاضر</label></td>
              <td><?= $r['p'] ?></td>
              <td><?= $r['a'] ?></td>
              <td class="pct<?= $r['pct'] < 75 ? ' low' : '' ?>"><?= $r['pct'] ?>%</td>
              <td>
                <button class="mini danger" type="submit" form="rm-<?= h($s['id']) ?>">حذف</button>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <div style="margin-top:12px"><button type="submit">حفظ حضور <?= h($date) ?></button></div>
      </form>
      <?php foreach ($db['students'] as $s): ?>
        <form id="rm-<?= h($s['id']) ?>" method="post" style="display:none">
          <input type="hidden" name="action" value="remove">
          <input type="hidden" name="id" value="<?= h($s['id']) ?>">
        </form>
      <?php endforeach; ?>
      <p style="margin-top:14px"><a class="btn" href="?date=<?= h($date) ?>&amp;export=csv">تنزيل كشف الشهر CSV</a></p>
    <?php endif; ?>
  </div>
  <div data-slot="bottom" hidden></div>
</div>
</body>
</html>
