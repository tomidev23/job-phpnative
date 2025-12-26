<?php
session_start();
require_once __DIR__ . '/../../../includes/config/koneksi.php';

function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// Proteksi login & role admin
if (!isset($_SESSION['user'])) {
  header("Location: ../../auth/login/login.html?error=not_logged_in");
  exit;
}
if ($_SESSION['user']['role'] !== 'admin') {
  header("Location: ../../auth/login/login.html?error=forbidden");
  exit;
}

$adminId   = (int)($_SESSION['user']['id'] ?? 0);
$adminName = $_SESSION['user']['name'] ?? 'Administrator';

// ------- Dashboard stats (faktual dari DB) -------
$totalEvent = 0;
$totalMahasiswa = 0;
$totalAdmin = 0;

$r1 = mysqli_query($conn, "SELECT COUNT(*) AS n FROM events");
if ($r1) $totalEvent = (int)mysqli_fetch_assoc($r1)['n'];

$r2 = mysqli_query($conn, "SELECT COUNT(*) AS n FROM users WHERE role='mahasiswa'");
if ($r2) $totalMahasiswa = (int)mysqli_fetch_assoc($r2)['n'];

$r3 = mysqli_query($conn, "SELECT COUNT(*) AS n FROM users WHERE role='admin'");
if ($r3) $totalAdmin = (int)mysqli_fetch_assoc($r3)['n'];

// ------- Categories for form -------
$categories = [];
$qCat = mysqli_query($conn, "SELECT id, name FROM event_categories ORDER BY name ASC");
if ($qCat) while ($row = mysqli_fetch_assoc($qCat)) $categories[] = $row;

// ------- Filter event list (keyword + month optional) -------
$keyword = isset($_GET['q']) ? trim($_GET['q']) : '';

$where = [];
$params = [];
$types = '';

if ($keyword !== '') {
  $where[] = "(e.title LIKE ? OR e.description LIKE ? OR e.location LIKE ?)";
  $kw = "%{$keyword}%";
  $params[] = $kw; $params[] = $kw; $params[] = $kw;
  $types .= 'sss';
}

$sqlList = "
  SELECT
    e.id, e.title, e.location, e.event_date, e.event_time, e.image_path,
    c.name AS category_name
  FROM events e
  JOIN event_categories c ON c.id = e.category_id
";
if ($where) $sqlList .= " WHERE " . implode(" AND ", $where);
$sqlList .= " ORDER BY e.event_date DESC, e.event_time DESC, e.id DESC LIMIT 50";

$events = [];
$stmt = mysqli_prepare($conn, $sqlList);
if ($stmt) {
  if ($params) mysqli_stmt_bind_param($stmt, $types, ...$params);
  mysqli_stmt_execute($stmt);
  $res = mysqli_stmt_get_result($stmt);
  if ($res) while ($row = mysqli_fetch_assoc($res)) $events[] = $row;
}

// ------- Contacts -------
$contacts = [];
$qContacts = mysqli_query($conn, "SELECT id, name, phone FROM admin_contacts ORDER BY id ASC");
if ($qContacts) while ($row = mysqli_fetch_assoc($qContacts)) $contacts[] = $row;

// ------- Calendar month -------
$monthParam = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) $monthParam = date('Y-m');
$monthStart = $monthParam . '-01';
$monthEnd   = date('Y-m-t', strtotime($monthStart));

$calDates = [];
$calSql = "SELECT DISTINCT event_date FROM events WHERE event_date BETWEEN ? AND ?";
$calStmt = mysqli_prepare($conn, $calSql);
if ($calStmt) {
  mysqli_stmt_bind_param($calStmt, 'ss', $monthStart, $monthEnd);
  mysqli_stmt_execute($calStmt);
  $calRes = mysqli_stmt_get_result($calStmt);
  if ($calRes) while ($r = mysqli_fetch_assoc($calRes)) $calDates[$r['event_date']] = true;
}

$firstDayOfMonth = date('w', strtotime($monthStart)); // 0=Sun
$daysInMonth = (int)date('t', strtotime($monthStart));
$prevMonth = date('Y-m', strtotime($monthStart . ' -1 month'));
$nextMonth = date('Y-m', strtotime($monthStart . ' +1 month'));

function monthLabel($ym) {
  $ts = strtotime($ym . "-01");
  $bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
  return $bulan[(int)date('n',$ts)-1] . " " . date('Y',$ts);
}

// ------- Edit event (load) -------
$edit = null;
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
if ($editId > 0) {
  $eSql = "SELECT * FROM events WHERE id=? LIMIT 1";
  $eStmt = mysqli_prepare($conn, $eSql);
  if ($eStmt) {
    mysqli_stmt_bind_param($eStmt, 'i', $editId);
    mysqli_stmt_execute($eStmt);
    $eRes = mysqli_stmt_get_result($eStmt);
    if ($eRes && mysqli_num_rows($eRes) === 1) $edit = mysqli_fetch_assoc($eRes);
  }
}

$flash = isset($_GET['sukses']) ? $_GET['sukses'] : (isset($_GET['error']) ? $_GET['error'] : '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Informasi Event Kampus - Polibatam (Admin)</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="../../assets/css/dashboard_admin.css">
</head>
<body>

<!-- Toast sederhana -->
<div id="toast" class="position-fixed top-0 end-0 m-3 px-3 py-2 rounded shadow text-white d-none" style="z-index:9999;"></div>

<div class="container-fluid">
  <div class="row">

    <!-- Sidebar -->
    <div class="col-md-2 sidebar">
      <img src="../../assets/img/poltek.png" alt="Logo Polibatam">
      <a class="active" data-target="dashboard">Dashboard</a>
      <a data-target="kelola-event">Kelola Data Event</a>
      <a data-target="jadwal">Jadwal Event</a>
      <a data-target="kontak">Kontak Admin</a>
      <a class="text-danger mt-3" href="#" data-bs-toggle="modal" data-bs-target="#logoutModal">Logout</a>
    </div>

    <!-- Main Content -->
    <div class="col-md-10 p-0">

      <!-- Header -->
      <div class="header">
        Informasi Event Kampus
        <div class="top-icons">
          <span class="ms-2"><i class="bi bi-person"></i> <?= e($adminName) ?></span>
        </div>
      </div>

      <!-- DASHBOARD -->
      <div id="dashboard" class="p-4 section-content">
        <h6>Dashboard</h6>
        <div class="row g-4 mt-3">
          <div class="col-md-4">
            <div class="card-custom" style="background-color:#E74C3C;">
              <i class="bi bi-calendar-event"></i>
              <h6>Total Event</h6>
              <h3><?= (int)$totalEvent ?></h3>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card-custom" style="background-color:#27AE60;">
              <i class="bi bi-people"></i>
              <h6>Total Mahasiswa</h6>
              <h3><?= (int)$totalMahasiswa ?></h3>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card-custom" style="background-color:#F1C40F; color:black;">
              <i class="bi bi-person-check"></i>
              <h6>Total Admin</h6>
              <h3><?= (int)$totalAdmin ?></h3>
            </div>
          </div>
        </div>
      </div>

      <!-- KELOLA EVENT -->
      <div id="kelola-event" class="p-4 form-section mt-4 section-content" style="display:none;">
        <div class="d-flex align-items-center justify-content-between">
          <h6 class="mb-0"><?= $edit ? 'Edit Event' : 'Kelola Data Event (Tambah)' ?></h6>

          <form class="d-flex gap-2" method="GET" action="dashboard.php">
            <input type="text" class="form-control" name="q" value="<?= e($keyword) ?>" placeholder="Cari event...">
            <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
            <a class="btn btn-outline-secondary" href="dashboard.php?show=kelola-event">Reset</a>
          </form>
        </div>

        <!-- FORM ADD/EDIT -->
        <form class="row mt-3" method="POST" action="/includes/procces/event_save.php" enctype="multipart/form-data">
          <input type="hidden" name="event_id" value="<?= $edit ? (int)$edit['id'] : 0 ?>">

          <div class="col-md-6">
            <label class="form-label text-dark">Kategori:</label>
            <select class="form-control" name="category_id" required>
              <option value="" disabled <?= $edit ? '' : 'selected' ?>>Pilih kategori</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= ($edit && (int)$edit['category_id']===(int)$c['id']) ? 'selected' : '' ?>>
                  <?= e($c['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label text-dark">Judul:</label>
            <input type="text" class="form-control" name="title" required
                   value="<?= $edit ? e($edit['title']) : '' ?>" placeholder="Masukkan judul event">
          </div>

          <div class="col-md-6 mt-3">
            <label class="form-label text-dark">Deskripsi:</label>
            <input type="text" class="form-control" name="description" required
                   value="<?= $edit ? e($edit['description']) : '' ?>" placeholder="Masukkan deskripsi event">
          </div>

          <div class="col-md-6 mt-3">
            <label class="form-label text-dark">Tanggal:</label>
            <input type="date" class="form-control" name="event_date" required
                   value="<?= $edit ? e($edit['event_date']) : '' ?>">
          </div>

          <div class="col-md-6 mt-3">
            <label class="form-label text-dark">Lokasi:</label>
            <input type="text" class="form-control" name="location" required
                   value="<?= $edit ? e($edit['location']) : '' ?>" placeholder="Masukkan lokasi">
          </div>

          <div class="col-md-6 mt-3">
            <label class="form-label text-dark">Waktu:</label>
            <input type="time" class="form-control" name="event_time"
                   value="<?= $edit && $edit['event_time'] ? e(substr($edit['event_time'],0,5)) : '' ?>">
          </div>

          <div class="col-md-6 mt-4">
            <label class="form-label text-dark">Gambar Event:</label>
            <input type="file" class="form-control" name="image" accept="image/*">
            <?php if ($edit && $edit['image_path']): ?>
              <div class="text-muted small mt-1">Gambar saat ini: <?= e($edit['image_path']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6 mt-4 text-end d-flex justify-content-end gap-2">
            <?php if ($edit): ?>
              <a class="btn btn-outline-secondary" href="dashboard.php?show=kelola-event">Batal</a>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><?= $edit ? 'Update' : 'Submit' ?></button>
          </div>
        </form>

        <!-- LIST EVENT -->
        <div class="mt-4">
          <h6>Daftar Event</h6>
          <div class="table-responsive">
            <table class="table table-striped align-middle">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Judul</th>
                  <th>Kategori</th>
                  <th>Tanggal</th>
                  <th>Waktu</th>
                  <th>Lokasi</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$events): ?>
                  <tr><td colspan="7" class="text-muted">Belum ada event.</td></tr>
                <?php else: ?>
                  <?php foreach ($events as $i => $ev): ?>
                    <tr>
                      <td><?= $i+1 ?></td>
                      <td><?= e($ev['title']) ?></td>
                      <td><?= e($ev['category_name']) ?></td>
                      <td><?= e(date('d M Y', strtotime($ev['event_date']))) ?></td>
                      <td><?= $ev['event_time'] ? e(date('H:i', strtotime($ev['event_time']))) : '-' ?></td>
                      <td><?= e($ev['location']) ?></td>
                      <td class="d-flex gap-2">
                        <a class="btn btn-sm btn-outline-primary" href="dashboard.php?show=kelola-event&edit=<?= (int)$ev['id'] ?>">Edit</a>
                        <form method="POST" action="/includes/procces/event_delete.php" onsubmit="return confirm('Hapus event ini?');">
                          <input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                          <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- JADWAL EVENT -->
      <div id="jadwal" class="p-4 section-content" style="display:none;">
        <h6>Jadwal Event</h6>
        <div class="calendar mt-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <a class="btn btn-light" href="dashboard.php?show=jadwal&month=<?= e($prevMonth) ?>"><i class="bi bi-chevron-left"></i></a>
            <h5 class="mb-0"><?= e(strtoupper(monthLabel($monthParam))) ?></h5>
            <a class="btn btn-light" href="dashboard.php?show=jadwal&month=<?= e($nextMonth) ?>"><i class="bi bi-chevron-right"></i></a>
          </div>

          <table id="kalender">
            <thead>
              <tr>
                <th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $day = 1;
              for ($row=0; $row<6; $row++) {
                echo "<tr>";
                for ($col=0; $col<7; $col++) {
                  if ($row === 0 && $col < $firstDayOfMonth) { echo "<td></td>"; continue; }
                  if ($day > $daysInMonth) { echo "<td></td>"; continue; }

                  $fullDate = $monthParam . '-' . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
                  $isEventDay = isset($calDates[$fullDate]);
                  $cls = $isEventDay ? 'event-day' : '';

                  echo "<td class='{$cls}'>";
                  echo e($day);
                  if ($isEventDay) echo "<br><small>Event</small>";
                  echo "</td>";

                  $day++;
                }
                echo "</tr>";
                if ($day > $daysInMonth) break;
              }
              ?>
            </tbody>
          </table>

          <div class="text-muted small mt-2">
            Tanggal yang berisi event akan ditandai “Event”.
          </div>
        </div>
      </div>

      <!-- KONTAK ADMIN -->
      <div id="kontak" class="p-4 section-content" style="display:none;">
        <h6>Kontak Admin</h6>

        <form class="mt-3" method="POST" action="/includes/procces/contacts_save.php">
          <div class="row g-3">
            <?php if (!$contacts): ?>
              <div class="col-12">
                <div class="alert alert-secondary mb-0">Kontak belum tersedia.</div>
              </div>
            <?php else: ?>
              <?php foreach ($contacts as $c): ?>
                <div class="col-md-6">
                  <div class="border rounded p-3 bg-white">
                    <input type="hidden" name="contact_id[]" value="<?= (int)$c['id'] ?>">
                    <label class="form-label">Nama</label>
                    <input class="form-control" name="contact_name[]" value="<?= e($c['name']) ?>" required>
                    <label class="form-label mt-2">No. HP</label>
                    <input class="form-control" name="contact_phone[]" value="<?= e($c['phone']) ?>" required>
                  </div>
                </div>
              <?php endforeach; ?>
              <div class="col-12 text-end">
                <button class="btn btn-primary" type="submit">Save</button>
              </div>
            <?php endif; ?>
          </div>
        </form>
      </div>

    </div>
  </div>
</div>

<!-- Modal Logout -->
<div class="modal fade" id="logoutModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body">
        <h5 class="mb-3">Yakin mau keluar?</h5>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tidak</button>
        <a href="/includes/procces/logout.php" class="btn btn-danger">Ya</a>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
  // Sidebar section switch (tanpa file JS terpisah)
  const links = document.querySelectorAll('.sidebar a[data-target]');
  const sections = document.querySelectorAll('.section-content');

  function showSection(id) {
    sections.forEach(s => s.style.display = (s.id === id ? 'block' : 'none'));
    links.forEach(a => a.classList.toggle('active', a.getAttribute('data-target') === id));
  }

  // buka section berdasarkan query ?show=
  const params = new URLSearchParams(window.location.search);
  const show = params.get('show') || 'dashboard';
  showSection(show);

  links.forEach(a => a.addEventListener('click', () => showSection(a.getAttribute('data-target'))));

  // Toast (flash)
  const flash = <?= json_encode($flash) ?>;
  if (flash) {
    const toast = document.getElementById('toast');
    let msg = '';
    let cls = 'bg-success';
    if (flash.startsWith('error')) { cls='bg-danger'; }

    const map = {
      'event_added': 'Event berhasil ditambahkan.',
      'event_updated': 'Event berhasil diupdate.',
      'event_deleted': 'Event berhasil dihapus.',
      'contacts_saved': 'Kontak admin berhasil disimpan.',
      'upload_failed': 'Upload gambar gagal.',
      'db_error': 'Terjadi kesalahan database.'
    };
    msg = map[flash] || flash;

    toast.classList.remove('d-none');
    toast.classList.add(cls);
    toast.textContent = msg;
    setTimeout(() => toast.classList.add('d-none'), 3000);
  }
</script>

</body>
</html>
