<?php
require_once __DIR__ . '/../includes/koneksi.php';
require_once __DIR__ . '/../includes/auth.php';
requireRole('koordinator');

$urgencies = ['Tinggi', 'Menengah', 'Rendah'];
$currentUser = currentUser();
$tabId = authTabId();
$message = '';
if (isset($_GET['assigned'])) {
    $message = 'Laporan berhasil dikonfirmasi dan ditugaskan kepada teknisi.';
} elseif (isset($_GET['rejected'])) {
    $message = 'Laporan berhasil ditolak.';
}
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verifyCsrfToken();
    $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    $urgency = $_POST['urgency'] ?? '';
    $action = $_POST['action'] ?? '';
    $technicianId = filter_var($_POST['technician_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$reportId) {
        $error = 'Laporan tidak valid.';
    } elseif ($action === 'reject') {
        $statement = $pdo->prepare(
            "UPDATE reports
             SET status = 'Ditolak', urgency = NULL, confirmed_at = NULL,
                 technician_id = NULL, completed_at = NULL
             WHERE id = :id AND status = 'Menunggu Konfirmasi'
               AND confirmed_at IS NULL AND urgency IS NULL"
        );
        $statement->execute(['id' => $reportId]);
        if ($statement->rowCount() === 1) {
            header('Location: ' . tabUrl('dasbor.php?rejected=1'));
            exit;
        }
        $error = 'Laporan sudah diproses atau statusnya telah berubah.';
    } elseif ($action === 'assign') {
        if (!in_array($urgency, $urgencies, true) || !$technicianId) {
            $error = 'Pilih tingkat urgensi dan teknisi yang akan ditugaskan.';
        } else {
            $technicianStatement = $pdo->prepare(
                "SELECT id FROM users WHERE id = :id AND role = 'teknisi'"
            );
            $technicianStatement->execute(['id' => $technicianId]);
            if ($technicianStatement->fetchColumn() === false) {
                $error = 'Teknisi yang dipilih tidak valid.';
            } else {
                $statement = $pdo->prepare(
                    "UPDATE reports
                     SET urgency = :urgency, status = 'Diterima',
                         confirmed_at = CURRENT_TIMESTAMP, technician_id = :technician_id
                     WHERE id = :id AND status = 'Menunggu Konfirmasi'
                       AND confirmed_at IS NULL AND urgency IS NULL"
                );
                $statement->execute([
                    'urgency' => $urgency,
                    'technician_id' => $technicianId,
                    'id' => $reportId,
                ]);
                if ($statement->rowCount() === 1) {
                    header('Location: ' . tabUrl('dasbor.php?assigned=1'));
                    exit;
                }
                $error = 'Laporan sudah diproses atau statusnya telah berubah.';
            }
        }
    } else {
        $error = 'Aksi laporan tidak valid.';
    }
}

$technicians = $pdo->query(
    "SELECT id, name FROM users WHERE role = 'teknisi' ORDER BY name"
)->fetchAll(PDO::FETCH_ASSOC);

// Mengambil laporan yang masih menunggu konfirmasi koordinator.
$reports = $pdo->query(
    "SELECT r.id, r.ticket, r.title, r.location, r.description, r.reported_at, r.evidence_mime,
            reporter.name AS reporter_name
     FROM reports r
     JOIN users reporter ON reporter.id = r.reporter_id
     WHERE r.status = 'Menunggu Konfirmasi'
       AND r.confirmed_at IS NULL AND r.urgency IS NULL
     ORDER BY r.reported_at ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$historyReports = $pdo->query(
    "SELECT r.id, r.ticket, r.title, r.reported_at, r.completed_at,
            r.urgency, r.status, r.evidence_mime,
            technician.name AS technician_name
     FROM reports r
     LEFT JOIN users technician ON technician.id = r.technician_id
     WHERE r.status IN ('Ditolak', 'Diterima', 'Dijadwalkan', 'Selesai')
     ORDER BY r.reported_at DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$statusClasses = [
    'Diterima' => 'status-diterima',
    'Dijadwalkan' => 'status-dijadwalkan',
    'Selesai' => 'status-selesai',
    'Ditolak' => 'status-ditolak',
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Koordinator / Dasbor - Servitory</title>
    <link rel="stylesheet" href="../assets/css/teknisi.css">
    <link rel="stylesheet" href="../assets/css/koordinator.css?v=2">
    <link rel="stylesheet" href="../assets/css/app-polish.css?v=7">
</head>

<body class="coordinator-dashboard">
    <?php
    $headerUserName = (string) $currentUser['name'];
    $headerRoleLabel = 'Koordinator';
    include __DIR__ . '/../includes/header.php';
    ?>

    <main class="main-container" data-live-updates>
        <section class="section-block">
            <div class="section-header-top dashboard-hero coordinator-hero">
                <div>
                    <span class="eyebrow">PORTAL KOORDINATOR</span>
                    <h1>Verifikasi laporan masuk</h1>
                </div>
                <span class="info-text"><?= count($reports) ?> laporan menunggu konfirmasi</span>
            </div>

            <?php if ($message !== ''): ?>
                <p class="form-message form-message-success" role="status"><?= h($message) ?></p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="form-message form-message-error" role="alert"><?= h($error) ?></p>
            <?php endif; ?>

            <div class="reports-grid">
                <?php if ($reports === []): ?>
                    <p class="empty-state">Tidak ada laporan yang menunggu konfirmasi.</p>
                <?php else: ?>
                    <?php foreach ($reports as $report): ?>
                        <article class="report-card">
                            <div class="card-top-row">
                                <span class="ticket-id"><?= h($report['ticket']) ?></span>
                                <span class="badge status-menunggu-konfirmasi">Menunggu Konfirmasi</span>
                            </div>
                            <h2 class="report-title"><?= h($report['title']) ?></h2>
                            <p class="report-detail"><strong>Pelapor:</strong> <?= h($report['reporter_name']) ?></p>
                            <p class="report-detail"><strong>Lokasi:</strong> <?= h($report['location']) ?></p>
                            <p class="report-detail"><strong>Tanggal:</strong>
                                <?= h(date('d M Y', strtotime($report['reported_at']))) ?>
                            </p>
                            <details class="report-description">
                                <summary>Lihat deskripsi</summary>
                                <p><?= nl2br(h($report['description'])) ?></p>
                            </details>
                            <?php if ($report['evidence_mime'] !== null): ?>
                                <p class="report-detail"><strong>Bukti:</strong> <a class="evidence-link"
                                        href="<?= h(tabUrl('../Bukti.php?id=' . (int) $report['id'])) ?>" target="_blank"
                                        rel="noopener">Lihat foto</a></p>
                            <?php endif; ?>
                            <form class="confirmation-form" method="post" action="dasbor.php">
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="tab" value="<?= h($tabId) ?>">
                                <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                                <div class="assignment-fields">
                                    <div class="assignment-field">
                                        <label for="urgency-<?= (int) $report['id'] ?>">Tingkat urgensi</label>
                                        <select id="urgency-<?= (int) $report['id'] ?>" name="urgency">
                                            <option value="">Pilih urgensi</option>
                                            <?php foreach ($urgencies as $urgency): ?>
                                                <option value="<?= h($urgency) ?>"><?= h($urgency) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="assignment-field">
                                        <label for="technician-search-<?= (int) $report['id'] ?>">Cari teknisi</label>
                                        <select
                                            id="technician-search-<?= (int) $report['id'] ?>"
                                            class="technician-search"
                                            name="technician_id"
                                        >
                                            <option value="">Pilih teknisi</option>
                                            <?php foreach ($technicians as $technician): ?>
                                                <option value="<?= (int) $technician['id'] ?>"><?= h($technician['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="confirmation-actions">
                                    <button class="btn-confirm" type="submit" name="action" value="assign">Konfirmasi &amp; tugaskan</button>
                                    <button class="btn-reject" type="submit" name="action" value="reject" data-confirm="Tolak laporan ini?">Tolak</button>
                                </div>
                            </form>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="section-block history-section coordinator-history-section">
            <div class="section-header-top coordinator-history-heading">
                <div>
                    <span class="eyebrow">PEMANTAUAN PENANGANAN</span>
                    <h2>Riwayat laporan masuk</h2>
                    <p class="coordinator-history-description">Pantau urgensi dan perkembangan setiap laporan yang telah
                        dikonfirmasi.</p>
                </div>
                <span class="coordinator-history-count">
                    <strong><?= count($historyReports) ?></strong> laporan terkonfirmasi
                </span>
            </div>

            <div class="table-responsive">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th scope="col">Nomor Tiket</th>
                            <th scope="col">Laporan</th>
                            <th scope="col">Tanggal Masuk</th>
                            <th scope="col">Tanggal Selesai</th>
                            <th scope="col">Bukti</th>
                            <th scope="col">Urgensi</th>
                            <th scope="col">Teknisi</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($historyReports === []): ?>
                            <tr>
                                <td colspan="8">Belum ada riwayat laporan terkonfirmasi.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($historyReports as $report): ?>
                                <tr>
                                    <td><span class="coordinator-history-ticket"><?= h($report['ticket']) ?></span></td>
                                    <td><?= h($report['title']) ?></td>
                                    <td><?= h(date('d M Y', strtotime($report['reported_at']))) ?></td>
                                    <td><?= $report['completed_at'] === null ? '-' : h(date('d M Y, H:i', strtotime($report['completed_at']))) ?>
                                    </td>
                                    <td>
                                        <?php if ($report['evidence_mime'] !== null): ?>
                                            <a class="evidence-link"
                                                href="<?= h(tabUrl('../Bukti.php?id=' . (int) $report['id'])) ?>" target="_blank"
                                                rel="noopener">Lihat foto</a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td><span
                                            class="badge <?= h('urgency-' . strtolower($report['urgency'])) ?>"><?= h($report['urgency']) ?></span>
                                    </td>
                                    <td><?= h($report['technician_name'] ?? '-') ?></td>
                                    <td><span
                                            class="badge <?= h($statusClasses[$report['status']]) ?>"><?= h($report['status']) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
    <?php include __DIR__ . '/../includes/footer.php'; ?>
    <script>
        document.querySelectorAll('.confirmation-form').forEach(function(form) {
            const technicianSearch = form.querySelector('.technician-search');

            form.addEventListener('submit', function(event) {
                const rejectButton = event.submitter;
                if (rejectButton && rejectButton.value === 'reject') {
                    if (!window.confirm(rejectButton.dataset.confirm || 'Tolak laporan ini?')) {
                        event.preventDefault();
                    }
                    return;
                }
                if (form.querySelector('[name="urgency"]').value === '' || technicianSearch.value === '') {
                    event.preventDefault();
                    alert('Pilih tingkat urgensi dan nama teknisi yang tersedia dari daftar pencarian.');
                }
            });
        });
    </script>
    <script src="../assets/js/live-updates.js"></script>
</body>

</html>
